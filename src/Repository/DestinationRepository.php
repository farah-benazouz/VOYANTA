<?php

namespace App\Repository;

use App\Entity\Destination;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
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

    /**
     * Liste d'administration : recherche facultative sur le nom, la ville ou le pays, triée par nom.
     */
    public function requetePourAdmin(?string $recherche): QueryBuilder
    {
        $qb = $this->createQueryBuilder('d')->orderBy('d.nom', 'ASC')->addOrderBy('d.id', 'ASC');

        $recherche = trim((string) $recherche);
        if ($recherche !== '') {
            $qb->andWhere('d.nom LIKE :recherche OR d.ville LIKE :recherche OR d.pays LIKE :recherche')
                ->setParameter('recherche', '%'.addcslashes($recherche, '%_\\').'%');
        }

        return $qb;
    }

    /**
     * Liste publique des destinations, par nom (à paginer).
     */
    public function requetePublique(): QueryBuilder
    {
        return $this->createQueryBuilder('d')->orderBy('d.nom', 'ASC')->addOrderBy('d.id', 'ASC');
    }

    /**
     * Pays distincts des destinations, par ordre alphabétique (filtre du catalogue).
     *
     * @return list<string>
     */
    public function findPays(): array
    {
        return $this->createQueryBuilder('d')
            ->select('DISTINCT d.pays')
            ->orderBy('d.pays', 'ASC')
            ->getQuery()
            ->getSingleColumnResult();
    }

    /**
     * @return list<Destination>
     */
    public function findToutesParNom(): array
    {
        return $this->findBy([], ['nom' => 'ASC']);
    }

    public function compter(): int
    {
        return (int) $this->createQueryBuilder('d')->select('COUNT(d.id)')->getQuery()->getSingleScalarResult();
    }
}
