<?php

namespace App\Tests\Integration;

use App\Entity\OffreVoyage;
use App\Entity\Paiement;
use App\Entity\Reservation;
use App\Enum\ModePaiement;
use App\Enum\StatutOffre;
use App\Enum\StatutPaiement;
use App\Enum\StatutReservation;
use App\Exception\ActionImpossibleException;
use App\Tests\Functional\ComptesDeTestTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Réservation et paiement simulé : RG05 à RG08, RG10, RG12.
 */
final class ReservationPaiementTest extends KernelTestCase
{
    use ComptesDeTestTrait;
    use ReservationDeTestTrait;

    protected function setUp(): void
    {
        self::bootKernel();
    }

    public function testCalculDuTotalEnCentimes(): void
    {
        $voyageur = $this->creerVoyageur();
        $offre = $this->offrePubliee(prix: '333.33', places: 10);

        $reservation = $this->reservations()->reserver($offre, $voyageur, 3);

        self::assertSame('999.99', $reservation->getMontantTotal());
        self::assertSame(StatutReservation::EN_ATTENTE, $reservation->getStatut());
        self::assertNull($reservation->getPaiement());
        self::assertSame(10, $this->relire($offre)->getPlacesDisponibles(), 'Les places ne changent qu\'à la confirmation.');
        self::assertSame('0.30', $this->reservations()->reserver($this->offrePubliee(prix: '0.10'), $this->creerVoyageur('b@voyanta.test'), 3)->getMontantTotal());
    }

    public function testReservationRefuseeSiPlacesInsuffisantesOuOffreNonReservable(): void
    {
        $voyageur = $this->creerVoyageur();

        try {
            $this->reservations()->reserver($this->offrePubliee(places: 2), $voyageur, 3);
            self::fail('Trois voyageurs pour deux places doivent être refusés.');
        } catch (ActionImpossibleException $e) {
            self::assertStringContainsString('Il ne reste que 2 places', $e->getMessage());
        }

        $brouillon = $this->offrePubliee()->setStatut(StatutOffre::BROUILLON);
        $this->expectExceptionMessage('n\'est plus réservable');
        $this->reservations()->reserver($brouillon, $voyageur, 1);
    }

    public function testPaiementDeDeuxReservations(): void
    {
        $voyageur = $this->creerVoyageur();
        $offreA = $this->offrePubliee(prix: '100.50', places: 10);
        $offreB = $this->offrePubliee(prix: '200.25', places: 5);
        $r1 = $this->reservations()->reserver($offreA, $voyageur, 2);
        $r2 = $this->reservations()->reserver($offreB, $voyageur, 1);

        $paiement = $this->paiements()->creer($voyageur, [$r1->getId(), $r2->getId()], ModePaiement::PAYPAL);
        self::assertSame(StatutPaiement::EN_ATTENTE, $paiement->getStatut());
        self::assertSame('401.25', $paiement->getMontant());
        self::assertSame($paiement, $r1->getPaiement());
        self::assertSame($paiement, $r2->getPaiement());

        $this->paiements()->confirmer($paiement);

        $paiement = $this->relire($paiement);
        self::assertSame(StatutPaiement::PAYE, $paiement->getStatut());
        self::assertNotNull($paiement->getDatePaiement());
        foreach ($paiement->getReservations() as $reservation) {
            self::assertSame(StatutReservation::CONFIRMEE, $reservation->getStatut());
        }
        self::assertSame(8, $this->em()->find(OffreVoyage::class, $offreA->getId())->getPlacesDisponibles());
        self::assertSame(4, $this->em()->find(OffreVoyage::class, $offreB->getId())->getPlacesDisponibles());
    }

    public function testSelectionVideOuReservationDUnAutreVoyageurRefusee(): void
    {
        $voyageur = $this->creerVoyageur();
        $autre = $this->creerVoyageur('autre@voyanta.test');
        $reservationDeLAutre = $this->reservations()->reserver($this->offrePubliee(), $autre, 1);

        try {
            $this->paiements()->creer($voyageur, [], ModePaiement::CARTE);
            self::fail('Une sélection vide doit être refusée.');
        } catch (ActionImpossibleException $e) {
            self::assertSame('Sélectionnez au moins une réservation à payer.', $e->getMessage());
        }

        try {
            $this->paiements()->creer($voyageur, [$reservationDeLAutre->getId()], ModePaiement::CARTE);
            self::fail('La réservation d\'un autre voyageur doit être refusée.');
        } catch (ActionImpossibleException $e) {
            self::assertStringContainsString('ne vous appartient pas', $e->getMessage());
        }
        self::assertNull($this->relire($reservationDeLAutre)->getPaiement());
    }

    public function testDeuxReservationsDeLaMemeOffreQuiDepassentLesPlaces(): void
    {
        $voyageur = $this->creerVoyageur();
        $offre = $this->offrePubliee(places: 5, titre: 'Offre limitée');
        $r1 = $this->reservations()->reserver($offre, $voyageur, 3);
        $r2 = $this->reservations()->reserver($offre, $voyageur, 3);
        $paiement = $this->paiements()->creer($voyageur, [$r1->getId(), $r2->getId()], ModePaiement::CARTE);

        try {
            $this->paiements()->confirmer($paiement);
            self::fail('Six voyageurs pour cinq places doivent être refusés.');
        } catch (ActionImpossibleException $e) {
            self::assertStringContainsString(sprintf('Réservation n°%d (« Offre limitée ») : places insuffisantes', $r2->getId()), $e->getMessage());
            self::assertStringContainsString('6 places demandées', $e->getMessage());
            self::assertStringContainsString('5 disponibles', $e->getMessage());
        }

        // Rien n'a été confirmé.
        $paiement = $this->relire($paiement);
        self::assertSame(StatutPaiement::EN_ATTENTE, $paiement->getStatut());
        self::assertNull($paiement->getDatePaiement());
        foreach ($paiement->getReservations() as $reservation) {
            self::assertSame(StatutReservation::EN_ATTENTE, $reservation->getStatut());
        }
        self::assertSame(5, $this->em()->find(OffreVoyage::class, $offre->getId())->getPlacesDisponibles());
    }

    public function testDoublePaiementRefuse(): void
    {
        $voyageur = $this->creerVoyageur();
        $offre = $this->offrePubliee(places: 10);
        $reservation = $this->reservations()->reserver($offre, $voyageur, 4);
        $paiement = $this->payer($voyageur, [$reservation]);

        try {
            $this->paiements()->confirmer($paiement);
            self::fail('Un paiement déjà effectué ne doit pas être confirmé une seconde fois.');
        } catch (ActionImpossibleException $e) {
            self::assertSame('Ce paiement a déjà été effectué.', $e->getMessage());
        }

        try {
            $this->paiements()->creer($voyageur, [$reservation->getId()], ModePaiement::CARTE);
            self::fail('Une réservation payée ne doit pas entrer dans un nouveau paiement.');
        } catch (ActionImpossibleException $e) {
            self::assertStringContainsString('est déjà payée', $e->getMessage());
        }

        self::assertSame(6, $this->relire($offre)->getPlacesDisponibles(), 'Les places ne sont retirées qu\'une fois.');
        $reservation = $this->em()->find(Reservation::class, $reservation->getId());
        self::assertSame($paiement->getId(), $reservation->getPaiement()->getId(), 'La réservation reste sur son paiement d\'origine.');
        self::assertSame(StatutPaiement::PAYE, $reservation->getPaiement()->getStatut());
    }

    public function testEchecPuisSuccesSurLeMemePaiement(): void
    {
        $voyageur = $this->creerVoyageur();
        $offre = $this->offrePubliee(places: 10);
        $reservation = $this->reservations()->reserver($offre, $voyageur, 2);
        $paiement = $this->paiements()->creer($voyageur, [$reservation->getId()], ModePaiement::VIREMENT);

        $this->paiements()->echouer($paiement);
        $paiement = $this->relire($paiement);
        self::assertSame(StatutPaiement::ECHOUE, $paiement->getStatut());
        self::assertSame(StatutReservation::EN_ATTENTE, $paiement->getReservations()->first()->getStatut());
        self::assertSame(10, $paiement->getReservations()->first()->getOffreVoyage()->getPlacesDisponibles());

        $this->paiements()->confirmer($paiement);
        $paiement = $this->relire($paiement);
        self::assertSame(StatutPaiement::PAYE, $paiement->getStatut());
        self::assertSame(StatutReservation::CONFIRMEE, $paiement->getReservations()->first()->getStatut());
        self::assertSame(8, $paiement->getReservations()->first()->getOffreVoyage()->getPlacesDisponibles());
    }

    public function testReservationDeplaceeDUnPaiementEchoue(): void
    {
        $voyageur = $this->creerVoyageur();
        $r1 = $this->reservations()->reserver($this->offrePubliee(prix: '100.00'), $voyageur, 1);
        $r2 = $this->reservations()->reserver($this->offrePubliee(prix: '250.00'), $voyageur, 1);
        $ancien = $this->paiements()->creer($voyageur, [$r1->getId(), $r2->getId()], ModePaiement::CARTE);
        $this->paiements()->echouer($ancien);
        $idAncien = $ancien->getId();

        $nouveau = $this->paiements()->creer($voyageur, [$r1->getId()], ModePaiement::PAYPAL);

        $ancien = $this->relire($ancien);
        self::assertSame('250.00', $ancien->getMontant(), 'L\'ancien paiement est recalculé.');
        self::assertSame([$r2->getId()], $ancien->getReservations()->map(static fn (Reservation $r): int => $r->getId())->getValues());
        $nouveau = $this->em()->find(Paiement::class, $nouveau->getId());
        self::assertSame('100.00', $nouveau->getMontant());
        self::assertSame(StatutPaiement::EN_ATTENTE, $nouveau->getStatut());

        // Dernière réservation déplacée : l'ancien paiement, vide, est supprimé.
        $this->paiements()->creer($voyageur, [$this->em()->find(Reservation::class, $r2->getId())->getId()], ModePaiement::CARTE);
        $this->em()->clear();
        self::assertNull($this->em()->find(Paiement::class, $idAncien));
    }

    public function testRefusDeDeplacerDepuisUnPaiementPaye(): void
    {
        $voyageur = $this->creerVoyageur();
        $r1 = $this->reservations()->reserver($this->offrePubliee(prix: '100.00'), $voyageur, 1);
        $r2 = $this->reservations()->reserver($this->offrePubliee(prix: '50.00'), $voyageur, 1);
        $paye = $this->payer($voyageur, [$r1]);

        try {
            $this->paiements()->creer($voyageur, [$r1->getId(), $r2->getId()], ModePaiement::CARTE);
            self::fail('Une réservation d\'un paiement payé ne doit pas être déplacée.');
        } catch (ActionImpossibleException $e) {
            self::assertStringContainsString(sprintf('La réservation n°%d est déjà payée', $r1->getId()), $e->getMessage());
        }

        $paye = $this->relire($paye);
        self::assertSame(StatutPaiement::PAYE, $paye->getStatut());
        self::assertSame('100.00', $paye->getMontant());
        self::assertCount(1, $paye->getReservations());
        self::assertNull($this->em()->find(Reservation::class, $r2->getId())->getPaiement(), 'Aucun nouveau paiement n\'a été créé.');
    }

    public function testReservationAnnuleeNePeutPlusEtrePayee(): void
    {
        $voyageur = $this->creerVoyageur();
        $reservation = $this->reservations()->reserver($this->offrePubliee(), $voyageur, 1);
        $this->reservations()->annuler($reservation);

        $this->expectExceptionMessage('est annulée : elle ne peut plus être payée');
        $this->paiements()->creer($voyageur, [$reservation->getId()], ModePaiement::CARTE);
    }
}
