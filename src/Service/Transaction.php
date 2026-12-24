<?php

namespace App\Service;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Transaction explicite et verrous pessimistes (SELECT ... FOR UPDATE).
 *
 * Contrairement à EntityManager::wrapInTransaction(), une erreur n'entraîne pas la fermeture
 * de l'EntityManager : les services vérifient toutes les règles avant de modifier une entité,
 * si bien qu'un refus annule la transaction sans laisser d'objet modifié en mémoire.
 */
final class Transaction
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /**
     * @template T
     *
     * @param callable(): T $traitement
     *
     * @return T
     */
    public function executer(callable $traitement): mixed
    {
        $connexion = $this->em->getConnection();
        $connexion->beginTransaction();

        try {
            $resultat = $traitement();
            $this->em->flush();
            $connexion->commit();

            return $resultat;
        } catch (\Throwable $e) {
            $connexion->rollBack();

            throw $e;
        }
    }

    /**
     * Relit l'entité en base en posant un verrou d'écriture jusqu'à la fin de la transaction.
     */
    public function verrouiller(object $entite): void
    {
        $this->em->refresh($entite, LockMode::PESSIMISTIC_WRITE);
    }

    /**
     * Verrouille des entités par id croissant (ordre fixe pour éviter les interblocages).
     *
     * @template E of object
     *
     * @param iterable<E> $entites
     *
     * @return list<E>
     */
    public function verrouillerParIdCroissant(iterable $entites): array
    {
        $parId = [];
        foreach ($entites as $entite) {
            $parId[$entite->getId()] = $entite;
        }
        ksort($parId);

        foreach ($parId as $entite) {
            $this->verrouiller($entite);
        }

        return array_values($parId);
    }
}
