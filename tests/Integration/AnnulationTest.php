<?php

namespace App\Tests\Integration;

use App\Entity\OffreVoyage;
use App\Entity\Paiement;
use App\Entity\Reservation;
use App\Enum\ModePaiement;
use App\Enum\StatutPaiement;
use App\Enum\StatutReservation;
use App\Exception\ActionImpossibleException;
use App\Tests\Functional\ComptesDeTestTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Annulation (RG08) : délai de 3 jours pour le voyageur sur une réservation confirmée,
 * aucun délai pour une réservation en attente, administrateur limité à la date de départ.
 */
final class AnnulationTest extends KernelTestCase
{
    use ComptesDeTestTrait;
    use ReservationDeTestTrait;

    protected function setUp(): void
    {
        self::bootKernel();
    }

    public function testLeDelaiVientDeLaConfiguration(): void
    {
        self::assertSame(3, static::getContainer()->getParameter('app.annulation.delai_jours'));
    }

    public function testAnnulationDUneReservationSurDeuxPuisDesDeux(): void
    {
        $voyageur = $this->creerVoyageur();
        $offreA = $this->offrePubliee(prix: '300.00', places: 10);
        $offreB = $this->offrePubliee(prix: '120.50', places: 10);
        $r1 = $this->reservations()->reserver($offreA, $voyageur, 2);
        $r2 = $this->reservations()->reserver($offreB, $voyageur, 3);
        $paiement = $this->payer($voyageur, [$r1, $r2]);

        $resultat = $this->reservations()->annuler($r1);
        self::assertSame(2, $resultat->placesRendues);
        self::assertSame('600.00', $resultat->montantRembourse);
        self::assertSame(StatutPaiement::PAYE, $resultat->statutPaiement);

        $paiement = $this->relire($paiement);
        self::assertSame(StatutPaiement::PAYE, $paiement->getStatut(), 'Une autre réservation du paiement reste confirmée.');
        self::assertSame('961.50', $paiement->getMontant(), 'Le montant payé ne change pas.');
        self::assertSame('600.00', $paiement->getMontantRembourse());
        self::assertCount(2, $paiement->getReservations(), 'Le lien avec le paiement est gardé.');
        self::assertSame(10, $this->em()->find(OffreVoyage::class, $offreA->getId())->getPlacesDisponibles());
        self::assertSame(7, $this->em()->find(OffreVoyage::class, $offreB->getId())->getPlacesDisponibles());

        $resultat = $this->reservations()->annuler($this->em()->find(Reservation::class, $r2->getId()));
        self::assertSame(StatutPaiement::REMBOURSE, $resultat->statutPaiement);
        self::assertSame('961.50', $resultat->montantRembourseSurLePaiement);

        $paiement = $this->relire($paiement);
        self::assertSame(StatutPaiement::REMBOURSE, $paiement->getStatut());
        self::assertSame('961.50', $paiement->getMontantRembourse());
        self::assertSame(10, $this->em()->find(OffreVoyage::class, $offreB->getId())->getPlacesDisponibles());
    }

    public function testUneSecondeAnnulationNeRendPasLesPlacesDeuxFois(): void
    {
        $voyageur = $this->creerVoyageur();
        $offre = $this->offrePubliee(places: 10);
        $reservation = $this->reservations()->reserver($offre, $voyageur, 4);
        $this->payer($voyageur, [$reservation]);
        $this->reservations()->annuler($reservation);

        try {
            $this->reservations()->annuler($reservation);
            self::fail('Une réservation annulée ne s\'annule pas deux fois.');
        } catch (ActionImpossibleException $e) {
            self::assertSame('Cette réservation est déjà annulée.', $e->getMessage());
        }
        try {
            $this->reservations()->annuler($reservation, parAdministrateur: true);
            self::fail('Même l\'administrateur ne peut pas annuler deux fois.');
        } catch (ActionImpossibleException) {
        }

        self::assertSame(10, $this->relire($offre)->getPlacesDisponibles());
    }

    public function testAnnulationNonPayeeRetireLaReservationDuPaiementEtLeRecalcule(): void
    {
        $voyageur = $this->creerVoyageur();
        $r1 = $this->reservations()->reserver($this->offrePubliee(prix: '80.00'), $voyageur, 1);
        $r2 = $this->reservations()->reserver($this->offrePubliee(prix: '20.00'), $voyageur, 1);
        $paiement = $this->paiements()->creer($voyageur, [$r1->getId(), $r2->getId()], ModePaiement::CARTE);
        $idPaiement = $paiement->getId();

        $this->reservations()->annuler($r1);
        $paiement = $this->relire($paiement);
        self::assertSame('20.00', $paiement->getMontant());
        self::assertCount(1, $paiement->getReservations());
        self::assertNull($this->em()->find(Reservation::class, $r1->getId())->getPaiement());

        $resultat = $this->reservations()->annuler($this->em()->find(Reservation::class, $r2->getId()));
        self::assertTrue($resultat->paiementSupprime);
        $this->em()->clear();
        self::assertNull($this->em()->find(Paiement::class, $idPaiement), 'Le paiement ne couvre plus aucune réservation : il est supprimé.');
    }

    public function testAnnulationDUneReservationEnAttenteAUnJourDuDepart(): void
    {
        $voyageur = $this->creerVoyageur();
        $offre = $this->offrePubliee(places: 10, depart: '+1 day');
        $reservation = $this->reservations()->reserver($offre, $voyageur, 2);

        $resultat = $this->reservations()->annuler($reservation);

        self::assertSame(0, $resultat->placesRendues);
        self::assertSame(StatutReservation::ANNULEE, $this->relire($reservation)->getStatut());
        self::assertSame(10, $this->em()->find(OffreVoyage::class, $offre->getId())->getPlacesDisponibles());
    }

    public function testRefusPourUneReservationConfirmeeAUnJourDuDepartCoteVoyageur(): void
    {
        [$reservation, $offre] = $this->reservationConfirmee(departFinal: '+1 day');

        try {
            $this->reservations()->annuler($reservation);
            self::fail('À un jour du départ, le voyageur ne peut plus annuler une réservation confirmée.');
        } catch (ActionImpossibleException $e) {
            self::assertStringContainsString('à moins de 3 jours du départ', $e->getMessage());
        }

        self::assertSame(StatutReservation::CONFIRMEE, $this->relire($reservation)->getStatut());
        self::assertSame(8, $this->em()->find(OffreVoyage::class, $offre->getId())->getPlacesDisponibles());
    }

    public function testDelaiDepasseADeuxJoursEtLimiteATroisJours(): void
    {
        [$horsDelai] = $this->reservationConfirmee(departFinal: '+2 days');
        self::assertFalse($this->reservations()->peutAnnuler($horsDelai));

        [$limite] = $this->reservationConfirmee(departFinal: '+3 days', email: 'limite@voyanta.test');
        self::assertTrue($this->reservations()->peutAnnuler($limite), 'Le dernier jour autorisé est départ - 3 jours.');
        $this->reservations()->annuler($limite);
        self::assertSame(StatutReservation::ANNULEE, $this->relire($limite)->getStatut());
    }

    public function testMemeCasAccepteCoteAdministrateur(): void
    {
        [$reservation, $offre, $paiement] = $this->reservationConfirmee(departFinal: '+1 day');

        $apercu = $this->reservations()->apercuAnnulation($reservation);
        self::assertSame(2, $apercu->placesRendues);
        self::assertSame('900.00', $apercu->montantRembourse);
        self::assertSame(StatutPaiement::REMBOURSE, $apercu->statutPaiement);

        $resultat = $this->reservations()->annuler($reservation, parAdministrateur: true);

        self::assertSame(2, $resultat->placesRendues);
        self::assertSame(StatutReservation::ANNULEE, $this->relire($reservation)->getStatut());
        self::assertSame(10, $this->em()->find(OffreVoyage::class, $offre->getId())->getPlacesDisponibles());
        self::assertSame(StatutPaiement::REMBOURSE, $this->em()->find(Paiement::class, $paiement->getId())->getStatut());
    }

    public function testRefusApresLeDepart(): void
    {
        [$commencee] = $this->reservationConfirmee(departFinal: 'today');
        [$passee, $offre] = $this->reservationConfirmee(departFinal: '-1 day', email: 'passe@voyanta.test');

        foreach ([$commencee, $passee] as $reservation) {
            foreach ([false, true] as $parAdministrateur) {
                try {
                    $this->reservations()->annuler($reservation, $parAdministrateur);
                    self::fail('Une réservation confirmée ne s\'annule plus une fois le voyage commencé.');
                } catch (ActionImpossibleException $e) {
                    self::assertNotSame('', $e->getMessage());
                }
            }
        }
        self::assertStringContainsString('Le voyage a commencé', (string) $this->reservations()->motifRefusAnnulation($passee, parAdministrateur: true));
        self::assertSame(8, $this->relire($offre)->getPlacesDisponibles());
    }

    /**
     * Réservation de 2 voyageurs à 450,00 payée sur une offre de 10 places,
     * puis départ déplacé à $departFinal.
     *
     * @return array{Reservation, OffreVoyage, Paiement}
     */
    private function reservationConfirmee(string $departFinal, string $email = 'voyageur.test@voyanta.test'): array
    {
        $voyageur = $this->creerVoyageur($email);
        $offre = $this->offrePubliee(places: 10, depart: '+20 days');
        $reservation = $this->reservations()->reserver($offre, $voyageur, 2);
        $paiement = $this->payer($voyageur, [$reservation]);
        $this->deplacerDepart($offre, $departFinal);

        return [$reservation, $offre, $paiement];
    }
}
