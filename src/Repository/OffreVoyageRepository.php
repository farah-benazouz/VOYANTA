<?php

namespace App\Repository;

use App\Entity\Destination;
use App\Entity\OffreVoyage;
use App\Enum\CategorieDestination;
use App\Enum\StatutOffre;
use App\Offre\TypeOffre;
use App\Recherche\CriteresRechercheOffres;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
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
     * Offres visibles sur l'accueil, triées par date de départ.
     * Recherche facultative sur le titre de l'offre, le nom, la ville ou le pays de la destination.
     *
     * @return list<OffreVoyage>
     */
    public function findPubliees(?string $recherche = null, ?CategorieDestination $categorie = null, int $limite = 9): array
    {
        $qb = $this->requeteVisibles()
            ->orderBy('o.dateDepart', 'ASC')
            ->addOrderBy('o.id', 'ASC')
            ->setMaxResults($limite);

        $recherche = $recherche !== null ? trim($recherche) : '';
        if ($recherche !== '') {
            $qb->andWhere('o.titre LIKE :recherche OR d.nom LIKE :recherche OR d.ville LIKE :recherche OR d.pays LIKE :recherche')
                ->setParameter('recherche', self::motifLike($recherche));
        }

        if ($categorie !== null) {
            $qb->andWhere('d.categorie = :categorie')
                ->setParameter('categorie', $categorie);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Catalogue public filtré et trié (à paginer). La destination est chargée dans la même requête.
     */
    public function requeteCatalogue(CriteresRechercheOffres $criteres): QueryBuilder
    {
        $qb = $this->requeteVisibles();

        $destination = trim((string) $criteres->destination);
        if ($destination !== '') {
            $qb->andWhere('d.nom LIKE :destination OR d.ville LIKE :destination')
                ->setParameter('destination', self::motifLike($destination));
        }

        $pays = trim((string) $criteres->pays);
        if ($pays !== '') {
            $qb->andWhere('d.pays = :pays')->setParameter('pays', $pays);
        }

        if ($criteres->prixMin !== null) {
            $qb->andWhere('o.prix >= :prixMin')->setParameter('prixMin', number_format($criteres->prixMin, 2, '.', ''));
        }
        if ($criteres->prixMax !== null) {
            $qb->andWhere('o.prix <= :prixMax')->setParameter('prixMax', number_format($criteres->prixMax, 2, '.', ''));
        }

        if ($criteres->departDu !== null) {
            $qb->andWhere('o.dateDepart >= :departDu')->setParameter('departDu', $criteres->departDu, Types::DATE_IMMUTABLE);
        }
        if ($criteres->retourAu !== null) {
            $qb->andWhere('o.dateRetour <= :retourAu')->setParameter('retourAu', $criteres->retourAu, Types::DATE_IMMUTABLE);
        }

        $pack = TypeOffre::libelleDuPack($criteres->pack);
        if ($pack !== null) {
            $qb->andWhere('o.type = :pack')->setParameter('pack', $pack);
        }

        match ($criteres->tri) {
            CriteresRechercheOffres::TRI_PRIX_CROISSANT => $qb->orderBy('o.prix', 'ASC'),
            CriteresRechercheOffres::TRI_PRIX_DECROISSANT => $qb->orderBy('o.prix', 'DESC'),
            default => $qb->orderBy('o.dateDepart', 'ASC'),
        };

        // Ordre stable entre les pages pour les offres de même prix ou de même date.
        return $qb->addOrderBy('o.dateDepart', 'ASC')->addOrderBy('o.id', 'ASC');
    }

    /**
     * Nombre d'offres réservables (RG12) pour chacun des types demandés, en une seule requête.
     * Les types sans offre réservable sont absents du résultat.
     *
     * @param list<string> $types libellés enregistrés dans OffreVoyage.type
     *
     * @return array<string, int> libellé => nombre
     */
    public function compterReservablesParType(array $types): array
    {
        if ($types === []) {
            return [];
        }

        $lignes = $this->requeteVisibles()
            ->select('o.type AS type', 'COUNT(o.id) AS nombre')
            ->andWhere('o.type IN (:types)')
            ->setParameter('types', $types)
            ->groupBy('o.type')
            ->getQuery()
            ->getArrayResult();

        $nombres = [];
        foreach ($lignes as $ligne) {
            $nombres[$ligne['type']] = (int) $ligne['nombre'];
        }

        return $nombres;
    }

    /**
     * Une offre visible par le public, sinon null (brouillon, archivée, complète, indisponible ou passée).
     */
    public function findVisible(int $id): ?OffreVoyage
    {
        return $this->requeteVisibles()
            ->andWhere('o.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Offres visibles d'une destination, départs les plus proches d'abord.
     *
     * @return list<OffreVoyage>
     */
    public function findVisiblesPourDestination(Destination $destination, int $limite = 12): array
    {
        return $this->requeteVisibles()
            ->andWhere('o.destination = :destination')
            ->setParameter('destination', $destination)
            ->orderBy('o.dateDepart', 'ASC')
            ->addOrderBy('o.id', 'ASC')
            ->setMaxResults($limite)
            ->getQuery()
            ->getResult();
    }

    /**
     * Offres que le public peut voir et réserver (RG12) : publiées, disponibles,
     * avec au moins une place et un départ à partir de demain. Même règle que OffreVoyage::estReservable().
     */
    private function requeteVisibles(): QueryBuilder
    {
        return $this->createQueryBuilder('o')
            ->addSelect('d')
            ->innerJoin('o.destination', 'd')
            ->andWhere('o.statut = :publiee')
            ->andWhere('o.disponibilite = true')
            ->andWhere('o.placesDisponibles > 0')
            ->andWhere('o.dateDepart > :aujourdhui')
            ->setParameter('publiee', StatutOffre::PUBLIEE)
            ->setParameter('aujourdhui', new \DateTimeImmutable('today'), Types::DATE_IMMUTABLE);
    }

    private static function motifLike(string $texte): string
    {
        return '%'.addcslashes($texte, '%_\\').'%';
    }

    /**
     * Liste d'administration filtrable par statut et par destination, départs les plus récents d'abord.
     */
    public function requetePourAdmin(?StatutOffre $statut, ?int $destinationId): QueryBuilder
    {
        $qb = $this->createQueryBuilder('o')
            ->addSelect('d')
            ->innerJoin('o.destination', 'd')
            ->orderBy('o.dateDepart', 'DESC')
            ->addOrderBy('o.id', 'DESC');

        if ($statut !== null) {
            $qb->andWhere('o.statut = :statut')->setParameter('statut', $statut);
        }
        if ($destinationId !== null) {
            $qb->andWhere('d.id = :destination')->setParameter('destination', $destinationId);
        }

        return $qb;
    }

    public function compterParStatut(StatutOffre $statut): int
    {
        return (int) $this->createQueryBuilder('o')
            ->select('COUNT(o.id)')
            ->andWhere('o.statut = :statut')
            ->setParameter('statut', $statut)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
