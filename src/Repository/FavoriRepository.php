<?php

namespace App\Repository;

use App\Entity\Favori;
use App\Entity\OffreVoyage;
use App\Entity\Voyageur;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Favori>
 */
class FavoriRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Favori::class);
    }

    /**
     * Favoris d'un voyageur, les plus récents d'abord, avec l'offre et sa destination.
     *
     * @return list<Favori>
     */
    public function findPourVoyageur(Voyageur $voyageur): array
    {
        return $this->createQueryBuilder('f')
            ->addSelect('o', 'd')
            ->innerJoin('f.offreVoyage', 'o')
            ->innerJoin('o.destination', 'd')
            ->andWhere('f.voyageur = :voyageur')
            ->setParameter('voyageur', $voyageur)
            ->orderBy('f.dateAjout', 'DESC')
            ->addOrderBy('f.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Identifiants des offres en favori d'un voyageur, en une seule requête (affichage des cœurs).
     *
     * @return list<int>
     */
    public function findIdsOffresPourVoyageur(Voyageur $voyageur): array
    {
        return array_map('intval', $this->createQueryBuilder('f')
            ->select('IDENTITY(f.offreVoyage)')
            ->andWhere('f.voyageur = :voyageur')
            ->setParameter('voyageur', $voyageur)
            ->getQuery()
            ->getSingleColumnResult());
    }

    /**
     * Supprime le favori s'il existe. Renvoie le nombre de lignes supprimées (0 ou 1).
     */
    public function supprimer(Voyageur $voyageur, OffreVoyage $offre): int
    {
        return $this->createQueryBuilder('f')
            ->delete()
            ->andWhere('f.voyageur = :voyageur')
            ->andWhere('f.offreVoyage = :offre')
            ->setParameter('voyageur', $voyageur)
            ->setParameter('offre', $offre)
            ->getQuery()
            ->execute();
    }
}
