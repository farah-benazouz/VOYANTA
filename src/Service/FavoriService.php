<?php

namespace App\Service;

use App\Entity\Favori;
use App\Entity\OffreVoyage;
use App\Entity\Voyageur;
use App\Repository\FavoriRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Favoris d'un voyageur (RG10 : uniquement les siens).
 * Ajout et retrait sont idempotents : un double clic ne crée ni doublon ni erreur.
 */
final class FavoriService implements ResetInterface
{
    /** @var array<int, array<int, true>> id du voyageur => ids des offres en favori (cache de la requête HTTP) */
    private array $idsParVoyageur = [];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ManagerRegistry $doctrine,
        private readonly FavoriRepository $favoris,
        private readonly ClockInterface $horloge,
    ) {
    }

    /**
     * Ajoute l'offre aux favoris. Renvoie false si elle y était déjà.
     *
     * Aucune vérification préalable : la contrainte unique (voyageur, offre) de la base tranche,
     * y compris quand deux requêtes arrivent en même temps (double clic).
     */
    public function ajouter(Voyageur $voyageur, OffreVoyage $offre): bool
    {
        $favori = (new Favori())
            ->setVoyageur($voyageur)
            ->setOffreVoyage($offre)
            ->setDateAjout($this->horloge->now());

        try {
            $this->em->persist($favori);
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            // L'échec d'un flush ferme l'EntityManager : on le réinitialise pour la suite de la requête.
            $this->doctrine->resetManager();

            return false;
        } finally {
            $this->reset();
        }

        return true;
    }

    /**
     * Retire l'offre des favoris. Renvoie false si elle n'y était pas.
     */
    public function retirer(Voyageur $voyageur, OffreVoyage $offre): bool
    {
        $this->reset();

        return $this->favoris->supprimer($voyageur, $offre) > 0;
    }

    /**
     * Ids des offres en favori, chargés une seule fois par requête HTTP quel que soit le nombre de cartes.
     *
     * @return array<int, true>
     */
    public function idsOffres(Voyageur $voyageur): array
    {
        return $this->idsParVoyageur[$voyageur->getId()] ??= array_fill_keys($this->favoris->findIdsOffresPourVoyageur($voyageur), true);
    }

    public function reset(): void
    {
        $this->idsParVoyageur = [];
    }
}
