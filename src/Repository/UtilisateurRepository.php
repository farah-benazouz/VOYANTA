<?php

namespace App\Repository;

use App\Entity\Administrateur;
use App\Entity\Reservation;
use App\Entity\Utilisateur;
use App\Entity\Voyageur;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @extends ServiceEntityRepository<Utilisateur>
 */
class UtilisateurRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Utilisateur::class);
    }

    /**
     * Rehache le mot de passe à la connexion quand l'algorithme ou son coût évolue.
     */
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof Utilisateur) {
            throw new UnsupportedUserException(sprintf('Les instances de "%s" ne sont pas prises en charge.', $user::class));
        }

        $user->setMotDePasse($newHashedPassword);
        $this->getEntityManager()->flush();
    }

    /**
     * Nombre de comptes par type (voyageur, administrateur), sans charger les entités.
     *
     * @return array{voyageur: int, administrateur: int}
     */
    public function compterParType(): array
    {
        $compter = fn (string $classe): int => (int) $this->createQueryBuilder('u')
            ->select('COUNT(u.id)')
            ->andWhere('u INSTANCE OF '.$classe)
            ->getQuery()
            ->getSingleScalarResult();

        return [
            'voyageur' => $compter(Voyageur::class),
            'administrateur' => $compter(Administrateur::class),
        ];
    }

    public function compterAdministrateurs(): int
    {
        return $this->compterParType()['administrateur'];
    }

    /**
     * Liste d'administration : recherche sur le nom, le prénom ou l'email, filtre par type.
     * Chaque ligne contient l'utilisateur (indice 0) et son nombre de réservations (nbReservations).
     */
    public function requetePourAdmin(?string $type, ?string $recherche): QueryBuilder
    {
        $qb = $this->createQueryBuilder('u')
            ->addSelect(sprintf('(SELECT COUNT(r.id) FROM %s r WHERE r.voyageur = u) AS nbReservations', Reservation::class))
            ->orderBy('u.nom', 'ASC')
            ->addOrderBy('u.prenom', 'ASC')
            ->addOrderBy('u.id', 'ASC');

        $classe = match ($type) {
            'voyageur' => Voyageur::class,
            'administrateur' => Administrateur::class,
            default => null,
        };
        if ($classe !== null) {
            $qb->andWhere('u INSTANCE OF '.$classe);
        }

        $recherche = trim((string) $recherche);
        if ($recherche !== '') {
            $qb->andWhere('u.nom LIKE :recherche OR u.prenom LIKE :recherche OR u.email LIKE :recherche')
                ->setParameter('recherche', '%'.addcslashes($recherche, '%_\\').'%');
        }

        return $qb;
    }
}
