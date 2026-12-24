<?php

namespace App\Repository;

use App\Entity\Avis;
use App\Entity\Destination;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Avis>
 */
class AvisRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Avis::class);
    }

    /**
     * Avis approuvés des offres d'une destination, les plus récents d'abord, avec réservation,
     * auteur et offre chargés dans la même requête. Un avis exige un voyage terminé : l'offre
     * n'est alors plus publique, d'où l'affichage des avis au niveau de la destination.
     *
     * @return list<Avis>
     */
    public function findApprouvesPourDestination(Destination $destination, int $limite = 20): array
    {
        return $this->createQueryBuilder('a')
            ->addSelect('r', 'v', 'o')
            ->innerJoin('a.reservation', 'r')
            ->innerJoin('r.voyageur', 'v')
            ->innerJoin('r.offreVoyage', 'o')
            ->andWhere('o.destination = :destination')
            ->andWhere('a.approuve = true')
            ->setParameter('destination', $destination)
            ->orderBy('a.createdAt', 'DESC')
            ->addOrderBy('a.id', 'DESC')
            ->setMaxResults($limite)
            ->getQuery()
            ->getResult();
    }

    /**
     * Moyenne des notes des avis APPROUVÉS de toutes les offres d'une destination, null sans avis approuvé.
     */
    public function moyenneApprouveePourDestination(Destination $destination): ?float
    {
        $moyenne = $this->createQueryBuilder('a')
            ->select('AVG(a.note)')
            ->innerJoin('a.reservation', 'r')
            ->innerJoin('r.offreVoyage', 'o')
            ->andWhere('o.destination = :destination')
            ->andWhere('a.approuve = true')
            ->setParameter('destination', $destination)
            ->getQuery()
            ->getSingleScalarResult();

        return $moyenne !== null ? (float) $moyenne : null;
    }

    /**
     * Modération : avis en attente d'abord, puis les plus récents. Filtre facultatif sur l'approbation.
     */
    public function requetePourAdmin(?bool $approuve): QueryBuilder
    {
        $qb = $this->createQueryBuilder('a')
            ->addSelect('r', 'v', 'o', 'd')
            ->innerJoin('a.reservation', 'r')
            ->innerJoin('r.voyageur', 'v')
            ->innerJoin('r.offreVoyage', 'o')
            ->innerJoin('o.destination', 'd')
            ->orderBy('a.approuve', 'ASC')
            ->addOrderBy('a.createdAt', 'DESC')
            ->addOrderBy('a.id', 'DESC');

        if ($approuve !== null) {
            $qb->andWhere('a.approuve = :approuve')->setParameter('approuve', $approuve);
        }

        return $qb;
    }
}
