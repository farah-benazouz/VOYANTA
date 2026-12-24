<?php

namespace App\Repository;

use App\Entity\Paiement;
use App\Entity\Voyageur;
use App\Enum\StatutPaiement;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Paiement>
 */
class PaiementRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Paiement::class);
    }

    /**
     * Liste d'administration, plus récents d'abord, avec réservations, offres et voyageur
     * (à paginer avec une jointure de collection).
     */
    public function requetePourAdmin(?StatutPaiement $statut): QueryBuilder
    {
        $qb = $this->requeteAvecReservations()
            ->addSelect('v')
            ->innerJoin('r.voyageur', 'v')
            ->orderBy('p.id', 'DESC');

        if ($statut !== null) {
            $qb->andWhere('p.statut = :statut')->setParameter('statut', $statut);
        }

        return $qb;
    }

    /**
     * Paiements d'un voyageur, plus récents d'abord.
     *
     * @return list<Paiement>
     */
    public function findPourVoyageur(Voyageur $voyageur): array
    {
        return $this->requeteAvecReservations()
            ->andWhere('r.voyageur = :voyageur')
            ->setParameter('voyageur', $voyageur)
            ->orderBy('p.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    private function requeteAvecReservations(): QueryBuilder
    {
        return $this->createQueryBuilder('p')
            ->addSelect('r', 'o', 'a')
            ->innerJoin('p.reservations', 'r')
            ->innerJoin('r.offreVoyage', 'o')
            ->leftJoin('r.avis', 'a');
    }
}
