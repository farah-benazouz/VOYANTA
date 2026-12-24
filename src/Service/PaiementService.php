<?php

namespace App\Service;

use App\Entity\OffreVoyage;
use App\Entity\Paiement;
use App\Entity\Reservation;
use App\Entity\Voyageur;
use App\Enum\ModePaiement;
use App\Enum\StatutPaiement;
use App\Enum\StatutReservation;
use App\Exception\ActionImpossibleException;
use App\Repository\ReservationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Paiement SIMULÉ d'une ou plusieurs réservations du même voyageur.
 * Aucune donnée bancaire n'est demandée ni stockée : seul le mode de paiement est enregistré.
 */
final class PaiementService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Transaction $transaction,
        private readonly ReservationRepository $reservations,
        private readonly ClockInterface $horloge,
    ) {
    }

    /**
     * Crée un seul paiement EN_ATTENTE pour la sélection.
     * Une réservation rattachée à un paiement EN_ATTENTE ou ECHOUE y est retirée : l'ancien paiement
     * est recalculé, ou supprimé s'il ne couvre plus rien. Un paiement PAYE ou REMBOURSE n'est jamais modifié.
     *
     * @param list<int> $idsReservations
     */
    public function creer(Voyageur $voyageur, array $idsReservations, ?ModePaiement $mode): Paiement
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $idsReservations), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            throw new ActionImpossibleException('Sélectionnez au moins une réservation à payer.');
        }
        if ($mode === null) {
            throw new ActionImpossibleException('Choisissez un mode de paiement.');
        }

        return $this->transaction->executer(function () use ($voyageur, $ids, $mode): Paiement {
            $selection = $this->reservations->findParIds($ids);
            if (\count($selection) !== \count($ids)) {
                throw new ActionImpossibleException('Une des réservations sélectionnées est introuvable.');
            }
            foreach ($selection as $reservation) {
                if ($reservation->getVoyageur()?->getId() !== $voyageur->getId()) {
                    throw new ActionImpossibleException(sprintf('La réservation n°%d ne vous appartient pas.', $reservation->getId()));
                }
                $this->verifierPayable($reservation, verifierAncienPaiement: true);
            }

            // Verrous : anciens paiements par id croissant, puis réservations par id croissant.
            $anciensPaiements = [];
            foreach ($selection as $reservation) {
                if ($reservation->getPaiement() !== null) {
                    $anciensPaiements[$reservation->getPaiement()->getId()] = $reservation->getPaiement();
                }
            }
            $anciensPaiements = $this->transaction->verrouillerParIdCroissant($anciensPaiements);
            $paiementAvant = [];
            foreach ($selection as $reservation) {
                $paiementAvant[$reservation->getId()] = $reservation->getPaiement()?->getId();
            }
            $selection = $this->transaction->verrouillerParIdCroissant($selection);

            // Revérification après verrouillage : l'état a pu changer depuis la première lecture.
            foreach ($anciensPaiements as $ancien) {
                if (!self::estModifiable($ancien)) {
                    throw new ActionImpossibleException(sprintf('Le paiement n°%d est déjà traité : ses réservations ne peuvent pas être déplacées.', $ancien->getId()));
                }
            }
            foreach ($selection as $reservation) {
                if ($reservation->getPaiement()?->getId() !== $paiementAvant[$reservation->getId()]) {
                    throw new ActionImpossibleException('Une réservation a été modifiée entre-temps. Veuillez réessayer.');
                }
                $this->verifierPayable($reservation, verifierAncienPaiement: true);
            }

            // Lectures terminées : les modifications commencent ici.
            $restantesParPaiement = [];
            foreach ($anciensPaiements as $ancien) {
                $restantesParPaiement[$ancien->getId()] = array_values(array_filter(
                    $this->reservations->findPourPaiement($ancien),
                    static fn (Reservation $r): bool => !\in_array($r, $selection, true),
                ));
            }

            $paiement = (new Paiement())->setModePaiement($mode)->setStatut(StatutPaiement::EN_ATTENTE);
            foreach ($selection as $reservation) {
                $reservation->getPaiement()?->removeReservation($reservation);
                $paiement->addReservation($reservation);
            }
            $paiement->setMontant(self::sommeDes($selection));
            $this->em->persist($paiement);

            foreach ($anciensPaiements as $ancien) {
                $restantes = $restantesParPaiement[$ancien->getId()];
                if ($restantes === []) {
                    $this->em->remove($ancien);
                } else {
                    $ancien->setMontant(self::sommeDes($restantes));
                }
            }

            return $paiement;
        });
    }

    /**
     * Simulation d'un paiement réussi, dans une seule transaction.
     * Verrous : le paiement, puis les offres par id croissant. Les places sont revérifiées en additionnant
     * les réservations du paiement qui visent la même offre. Au moindre problème, rien n'est confirmé.
     */
    public function confirmer(Paiement $paiement): void
    {
        $this->transaction->executer(function () use ($paiement): void {
            $this->transaction->verrouiller($paiement);
            $this->verifierSimulable($paiement);

            $reservations = $this->reservations->findPourPaiement($paiement);
            if ($reservations === []) {
                throw new ActionImpossibleException('Ce paiement ne couvre aucune réservation.');
            }
            foreach ($reservations as $reservation) {
                $this->verifierPayable($reservation, verifierAncienPaiement: false);
            }

            /** @var array<int, list<Reservation>> $parOffre */
            $parOffre = [];
            foreach ($reservations as $reservation) {
                $parOffre[$reservation->getOffreVoyage()->getId()][] = $reservation;
            }
            $offres = $this->transaction->verrouillerParIdCroissant(
                array_map(static fn (array $liste): OffreVoyage => $liste[0]->getOffreVoyage(), $parOffre),
            );

            $maintenant = $this->horloge->now();
            foreach ($offres as $offre) {
                $this->verifierPlaces($offre, $parOffre[$offre->getId()], $maintenant);
            }

            // Toutes les vérifications sont passées : confirmation.
            foreach ($offres as $offre) {
                $demandees = array_sum(array_map(static fn (Reservation $r): int => $r->getNombreVoyageurs(), $parOffre[$offre->getId()]));
                $offre->setPlacesDisponibles($offre->getPlacesDisponibles() - $demandees);
            }
            foreach ($reservations as $reservation) {
                $reservation->setStatut(StatutReservation::CONFIRMEE);
            }
            $paiement->setStatut(StatutPaiement::PAYE)->setDatePaiement($maintenant);
        });
    }

    /**
     * Simulation d'un paiement refusé : réservations toujours EN_ATTENTE, nouvelle tentative possible.
     */
    public function echouer(Paiement $paiement): void
    {
        $this->transaction->executer(function () use ($paiement): void {
            $this->transaction->verrouiller($paiement);
            $this->verifierSimulable($paiement);
            $paiement->setStatut(StatutPaiement::ECHOUE);
        });
    }

    public static function estModifiable(Paiement $paiement): bool
    {
        return \in_array($paiement->getStatut(), [StatutPaiement::EN_ATTENTE, StatutPaiement::ECHOUE], true);
    }

    private function verifierSimulable(Paiement $paiement): void
    {
        $message = match ($paiement->getStatut()) {
            StatutPaiement::PAYE => 'Ce paiement a déjà été effectué.',
            StatutPaiement::REMBOURSE => 'Ce paiement a été remboursé.',
            default => null,
        };
        if ($message !== null) {
            throw new ActionImpossibleException($message);
        }
    }

    private function verifierPayable(Reservation $reservation, bool $verifierAncienPaiement): void
    {
        $message = match ($reservation->getStatut()) {
            StatutReservation::ANNULEE => sprintf('La réservation n°%d est annulée : elle ne peut plus être payée.', $reservation->getId()),
            StatutReservation::CONFIRMEE => sprintf('La réservation n°%d est déjà payée.', $reservation->getId()),
            StatutReservation::EN_ATTENTE => null,
        };
        if ($message === null && $verifierAncienPaiement && $reservation->getPaiement() !== null && !self::estModifiable($reservation->getPaiement())) {
            $message = sprintf('La réservation n°%d est rattachée au paiement n°%d, déjà traité.', $reservation->getId(), $reservation->getPaiement()->getId());
        }
        if ($message !== null) {
            throw new ActionImpossibleException($message);
        }
    }

    /**
     * @param list<Reservation> $reservations réservations du paiement qui visent cette offre
     */
    private function verifierPlaces(OffreVoyage $offre, array $reservations, \DateTimeImmutable $maintenant): void
    {
        usort($reservations, static fn (Reservation $a, Reservation $b): int => $a->getId() <=> $b->getId());
        $titre = $offre->getTitre();

        if (!$offre->estReservable($maintenant)) {
            throw new ActionImpossibleException(sprintf(
                'Réservation n°%d : l\'offre « %s » n\'est plus réservable. Annulez cette réservation pour payer les autres.',
                $reservations[0]->getId(),
                $titre,
            ));
        }

        $cumul = 0;
        foreach ($reservations as $reservation) {
            $cumul += $reservation->getNombreVoyageurs();
            if ($cumul > $offre->getPlacesDisponibles()) {
                throw new ActionImpossibleException(sprintf(
                    'Réservation n°%d (« %s ») : places insuffisantes. %d place%s demandée%s pour cette offre dans ce paiement, %d disponible%s. Aucune réservation n\'a été confirmée.',
                    $reservation->getId(),
                    $titre,
                    $total = array_sum(array_map(static fn (Reservation $r): int => $r->getNombreVoyageurs(), $reservations)),
                    $total > 1 ? 's' : '',
                    $total > 1 ? 's' : '',
                    $offre->getPlacesDisponibles(),
                    $offre->getPlacesDisponibles() > 1 ? 's' : '',
                ));
            }
        }
    }

    /**
     * @param iterable<Reservation> $reservations
     */
    private static function sommeDes(iterable $reservations): string
    {
        $montants = [];
        foreach ($reservations as $reservation) {
            $montants[] = $reservation->getMontantTotal();
        }

        return Montant::somme($montants);
    }
}
