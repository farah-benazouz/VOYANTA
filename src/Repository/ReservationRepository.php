<?php

namespace App\Repository;

use App\Entity\Paiement;
use App\Entity\Reservation;
use App\Entity\Voyageur;
use App\Enum\StatutReservation;
use App\Service\Montant;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Reservation>
 */
class ReservationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Reservation::class);
    }

    /**
     * Réservations d'un voyageur, les plus récentes d'abord, avec offre, destination, paiement et avis
     * (l'avis est le côté inverse d'un OneToOne : sans jointure, Doctrine le chargerait réservation par réservation).
     *
     * @return list<Reservation>
     */
    public function findPourVoyageur(Voyageur $voyageur): array
    {
        return $this->requeteAvecRelations()
            ->andWhere('r.voyageur = :voyageur')
            ->setParameter('voyageur', $voyageur)
            ->orderBy('r.dateReservation', 'DESC')
            ->addOrderBy('r.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Liste d'administration : filtre par statut et recherche sur le voyageur (nom, prénom, email) ou l'offre.
     */
    public function requetePourAdmin(?StatutReservation $statut, ?string $recherche): QueryBuilder
    {
        $qb = $this->requeteAvecRelations()
            ->addSelect('v')
            ->innerJoin('r.voyageur', 'v')
            ->orderBy('r.dateReservation', 'DESC')
            ->addOrderBy('r.id', 'DESC');

        if ($statut !== null) {
            $qb->andWhere('r.statut = :statut')->setParameter('statut', $statut);
        }

        $recherche = trim((string) $recherche);
        if ($recherche !== '') {
            $qb->andWhere('v.nom LIKE :recherche OR v.prenom LIKE :recherche OR v.email LIKE :recherche OR o.titre LIKE :recherche')
                ->setParameter('recherche', '%'.addcslashes($recherche, '%_\\').'%');
        }

        return $qb;
    }

    /**
     * Réservations demandées par identifiant, par id croissant.
     *
     * @param list<int> $ids
     *
     * @return list<Reservation>
     */
    public function findParIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return $this->createQueryBuilder('r')
            ->addSelect('o', 'p', 'a')
            ->innerJoin('r.offreVoyage', 'o')
            ->leftJoin('r.paiement', 'p')
            ->leftJoin('r.avis', 'a')
            ->andWhere('r.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->orderBy('r.id', 'ASC')
            ->getQuery()
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult();
    }

    /**
     * Réservations rattachées à un paiement, verrouillées (SELECT ... FOR UPDATE) et relues en base, par id croissant.
     *
     * La lecture verrouillante voit le dernier état validé, même si la transaction a déjà lu ces lignes avant
     * d'attendre un verrou. Aucune jointure : l'offre, déjà verrouillée par l'appelant, n'est pas relue ici.
     * À appeler uniquement dans une transaction (Doctrine refuse un verrou pessimiste hors transaction).
     *
     * @return list<Reservation>
     */
    public function findPourPaiement(Paiement $paiement): array
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.paiement = :paiement')
            ->setParameter('paiement', $paiement)
            ->orderBy('r.id', 'ASC')
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult();
    }

    private function requeteAvecRelations(): QueryBuilder
    {
        return $this->createQueryBuilder('r')
            ->addSelect('o', 'd', 'p', 'a')
            ->innerJoin('r.offreVoyage', 'o')
            ->innerJoin('o.destination', 'd')
            ->leftJoin('r.paiement', 'p')
            ->leftJoin('r.avis', 'a');
    }

    public function compter(): int
    {
        return (int) $this->createQueryBuilder('r')->select('COUNT(r.id)')->getQuery()->getSingleScalarResult();
    }

    public function compterPourVoyageur(Voyageur $voyageur): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->andWhere('r.voyageur = :voyageur')
            ->setParameter('voyageur', $voyageur)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Somme des montants des réservations confirmées, en chaîne décimale ("0.00" sans réservation).
     */
    public function sommeMontantsConfirmes(): string
    {
        $somme = $this->createQueryBuilder('r')
            ->select('SUM(r.montantTotal)')
            ->andWhere('r.statut = :confirmee')
            ->setParameter('confirmee', StatutReservation::CONFIRMEE)
            ->getQuery()
            ->getSingleScalarResult();

        return Montant::depuisCentimes($somme !== null ? Montant::enCentimes((string) $somme) : 0);
    }

    /**
     * Nombre de réservations par statut.
     *
     * @return array<string, int> valeur du statut => nombre
     */
    public function compterParStatut(): array
    {
        $lignes = $this->createQueryBuilder('r')
            ->select('r.statut AS statut', 'COUNT(r.id) AS total')
            ->groupBy('r.statut')
            ->getQuery()
            ->getArrayResult();

        $resultat = [];
        foreach ($lignes as $ligne) {
            $statut = $ligne['statut'] instanceof StatutReservation ? $ligne['statut']->value : (string) $ligne['statut'];
            $resultat[$statut] = (int) $ligne['total'];
        }

        return $resultat;
    }

    /**
     * Nombre de réservations par mois ("AAAA-MM") depuis une date.
     *
     * @return array<string, int>
     */
    public function compterParMoisDepuis(\DateTimeImmutable $debut): array
    {
        $lignes = $this->createQueryBuilder('r')
            ->select('SUBSTRING(r.dateReservation, 1, 7) AS mois', 'COUNT(r.id) AS total')
            ->andWhere('r.dateReservation >= :debut')
            ->setParameter('debut', $debut)
            ->groupBy('mois')
            ->getQuery()
            ->getArrayResult();

        $resultat = [];
        foreach ($lignes as $ligne) {
            $resultat[(string) $ligne['mois']] = (int) $ligne['total'];
        }

        return $resultat;
    }

    /**
     * Destinations les plus réservées (réservations non annulées).
     *
     * @return list<array{id: int, nom: string, total: int}>
     */
    public function destinationsLesPlusReservees(int $limite = 5): array
    {
        $lignes = $this->createQueryBuilder('r')
            ->select('d.id AS id', 'd.nom AS nom', 'COUNT(r.id) AS total')
            ->innerJoin('r.offreVoyage', 'o')
            ->innerJoin('o.destination', 'd')
            ->andWhere('r.statut != :annulee')
            ->setParameter('annulee', StatutReservation::ANNULEE)
            ->groupBy('d.id', 'd.nom')
            ->orderBy('total', 'DESC')
            ->addOrderBy('d.nom', 'ASC')
            ->setMaxResults($limite)
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $l): array => ['id' => (int) $l['id'], 'nom' => (string) $l['nom'], 'total' => (int) $l['total']], $lignes);
    }

    /**
     * @return list<Reservation>
     */
    public function findDernieres(int $limite = 5): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('v', 'o', 'a')
            ->innerJoin('r.voyageur', 'v')
            ->innerJoin('r.offreVoyage', 'o')
            ->leftJoin('r.avis', 'a')
            ->orderBy('r.dateReservation', 'DESC')
            ->addOrderBy('r.id', 'DESC')
            ->setMaxResults($limite)
            ->getQuery()
            ->getResult();
    }
}
