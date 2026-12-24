<?php

namespace App\Repository;

use App\Entity\Destination;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Destination>
 */
class DestinationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Destination::class);
    }

    /**
     * Destinations mises en avant : les mieux notées d'abord (sans note en dernier), puis par nom.
     *
     * @return list<Destination>
     */
    public function findMisesEnAvant(int $limite = 8): array
    {
        return $this->createQueryBuilder('d')
            ->addSelect('CASE WHEN d.noteMoyenne IS NULL THEN 1 ELSE 0 END AS HIDDEN sansNote')
            ->orderBy('sansNote', 'ASC')
            ->addOrderBy('d.noteMoyenne', 'DESC')
            ->addOrderBy('d.nom', 'ASC')
            ->setMaxResults($limite)
            ->getQuery()
            ->getResult();
    }
}
