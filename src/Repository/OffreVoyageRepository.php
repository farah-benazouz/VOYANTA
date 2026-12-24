<?php

namespace App\Repository;

use App\Entity\OffreVoyage;
use App\Enum\CategorieDestination;
use App\Enum\StatutOffre;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<OffreVoyage>
 */
class OffreVoyageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, OffreVoyage::class);
    }

    /**
     * Offres publiées et disponibles dont le départ est à venir (y compris les offres complètes,
     * affichées comme telles), triées par date de départ.
     * Recherche facultative sur le titre de l'offre, le nom, la ville ou le pays de la destination.
     *
     * @return list<OffreVoyage>
     */
    public function findPubliees(?string $recherche = null, ?CategorieDestination $categorie = null, int $limite = 9): array
    {
        $qb = $this->createQueryBuilder('o')
            ->addSelect('d')
            ->innerJoin('o.destination', 'd')
            ->andWhere('o.statut = :publiee')
            ->andWhere('o.disponibilite = true')
            ->andWhere('o.dateDepart > :aujourdhui')
            ->setParameter('publiee', StatutOffre::PUBLIEE)
            ->setParameter('aujourdhui', new \DateTimeImmutable('today'), 'date_immutable')
            ->orderBy('o.dateDepart', 'ASC')
            ->addOrderBy('o.id', 'ASC')
            ->setMaxResults($limite);

        $recherche = $recherche !== null ? trim($recherche) : '';
        if ($recherche !== '') {
            $qb->andWhere('o.titre LIKE :recherche OR d.nom LIKE :recherche OR d.ville LIKE :recherche OR d.pays LIKE :recherche')
                ->setParameter('recherche', '%'.addcslashes($recherche, '%_\\').'%');
        }

        if ($categorie !== null) {
            $qb->andWhere('d.categorie = :categorie')
                ->setParameter('categorie', $categorie);
        }

        return $qb->getQuery()->getResult();
    }
}
