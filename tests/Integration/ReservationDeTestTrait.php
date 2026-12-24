<?php

namespace App\Tests\Integration;

use App\Entity\Destination;
use App\Entity\OffreVoyage;
use App\Entity\Paiement;
use App\Entity\Reservation;
use App\Entity\Voyageur;
use App\Enum\CategorieDestination;
use App\Enum\ModePaiement;
use App\Enum\StatutOffre;
use App\Service\PaiementService;
use App\Service\ReservationService;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Offres, réservations et paiements pour les tests (base voyanta_test, transaction annulée après chaque test).
 */
trait ReservationDeTestTrait
{
    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function reservations(): ReservationService
    {
        return static::getContainer()->get(ReservationService::class);
    }

    private function paiements(): PaiementService
    {
        return static::getContainer()->get(PaiementService::class);
    }

    private function offrePubliee(string $prix = '450.00', int $places = 10, string $depart = '+30 days', string $titre = 'Offre de test'): OffreVoyage
    {
        $destination = (new Destination())
            ->setNom('Destination de test')
            ->setVille('Ville de test')
            ->setPays('Pays de test')
            ->setCategorie(CategorieDestination::cases()[0]);
        $dateDepart = (new \DateTimeImmutable($depart))->setTime(0, 0);
        $offre = (new OffreVoyage())
            ->setTitre($titre)
            ->setType('Séjour')
            ->setDescription('Description de test.')
            ->setPrix($prix)
            ->setDateDepart($dateDepart)
            ->setDateRetour($dateDepart->modify('+5 days'))
            ->setPlacesDisponibles($places)
            ->setDisponibilite(true)
            ->setStatut(StatutOffre::PUBLIEE);
        $destination->addOffre($offre);

        $this->em()->persist($destination);
        $this->em()->persist($offre);
        $this->em()->flush();

        return $offre;
    }

    /**
     * @param list<Reservation> $reservations
     */
    private function payer(Voyageur $voyageur, array $reservations): Paiement
    {
        $paiement = $this->paiements()->creer(
            $voyageur,
            array_map(static fn (Reservation $r): int => $r->getId(), $reservations),
            ModePaiement::CARTE,
        );
        $this->paiements()->confirmer($paiement);

        return $paiement;
    }

    /**
     * Déplace le départ d'une offre (par exemple à J+1) après le paiement, comme si le temps avait passé.
     */
    private function deplacerDepart(OffreVoyage $offre, string $depart): void
    {
        $dateDepart = (new \DateTimeImmutable($depart))->setTime(0, 0);
        $offre->setDateDepart($dateDepart)->setDateRetour($dateDepart->modify('+5 days'));
        $this->em()->flush();
    }

    /**
     * @template T of object
     *
     * @param T $entite
     *
     * @return T|null l'entité relue en base
     */
    private function relire(object $entite): ?object
    {
        $id = $entite->getId();
        $this->em()->clear();

        return $this->em()->find($entite::class, $id);
    }
}
