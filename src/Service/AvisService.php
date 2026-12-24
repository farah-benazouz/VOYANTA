<?php

namespace App\Service;

use App\Entity\Avis;
use App\Entity\Reservation;
use App\Exception\ActionImpossibleException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Clock\ClockInterface;

/**
 * Avis et modération (RG11). L'admissibilité d'une réservation est contrôlée par AvisVoter ;
 * ce service garantit en plus « un seul avis par réservation » grâce à la contrainte unique de la base.
 *
 * Toute création ou modification repasse l'avis à « non approuvé ». La note de la destination
 * est recalculée dans la même transaction à chaque approbation, modification ou suppression.
 */
final class AvisService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ManagerRegistry $doctrine,
        private readonly Transaction $transaction,
        private readonly NoteDestinationService $notes,
        private readonly ClockInterface $horloge,
    ) {
    }

    public function creer(Reservation $reservation, Avis $avis): Avis
    {
        if ($reservation->getAvis() !== null && $reservation->getAvis() !== $avis) {
            throw new ActionImpossibleException('Vous avez déjà donné un avis sur cette réservation.');
        }

        $avis->setApprouve(false)->setCreatedAt($this->horloge->now());
        $avis->setReservation($reservation);

        try {
            $this->em->persist($avis);
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            // Double envoi du formulaire : la colonne reservation_id est unique.
            $this->doctrine->resetManager();

            throw new ActionImpossibleException('Vous avez déjà donné un avis sur cette réservation.');
        }

        return $avis;
    }

    /**
     * Enregistre la note et le commentaire modifiés : l'avis repasse en attente de validation.
     */
    public function modifier(Avis $avis): void
    {
        $this->transaction->executer(function () use ($avis): void {
            $avis->setApprouve(false);
            $this->em->flush();
            $this->notes->recalculer($avis->getOffreVoyage()->getDestination());
        });
    }

    public function approuver(Avis $avis): void
    {
        if ($avis->isApprouve()) {
            throw new ActionImpossibleException('Cet avis est déjà approuvé.');
        }

        $this->transaction->executer(function () use ($avis): void {
            $avis->setApprouve(true);
            $this->em->flush();
            $this->notes->recalculer($avis->getOffreVoyage()->getDestination());
        });
    }

    public function supprimer(Avis $avis): void
    {
        $destination = $avis->getOffreVoyage()->getDestination();

        $this->transaction->executer(function () use ($avis, $destination): void {
            $avis->getReservation()->detacherAvis();
            $this->em->remove($avis);
            $this->em->flush();
            $this->notes->recalculer($destination);
        });
    }
}
