<?php

namespace App\Tests\Functional\Admin;

use App\Entity\Avis;
use App\Entity\Destination;
use App\Entity\Favori;
use App\Entity\OffreVoyage;
use App\Entity\Paiement;
use App\Entity\Reservation;
use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Vide toutes les tables au début d'un test pour travailler sur des données connues.
 * La suppression a lieu dans la transaction du test (DAMA DoctrineTestBundle), annulée à la fin :
 * les données de démonstration de la base de test sont intactes après le test.
 */
trait BaseVideTrait
{
    private function viderLaBase(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        foreach ([Avis::class, Favori::class, Reservation::class, Paiement::class, OffreVoyage::class, Destination::class, Utilisateur::class] as $classe) {
            $em->createQuery(sprintf('DELETE FROM %s e', $classe))->execute();
        }
        $em->clear();
    }
}
