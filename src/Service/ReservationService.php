<?php

namespace App\Service;

use App\Entity\OffreVoyage;
use App\Entity\Paiement;
use App\Entity\Reservation;
use App\Entity\Voyageur;
use App\Enum\StatutPaiement;
use App\Enum\StatutReservation;
use App\Exception\ActionImpossibleException;
use App\Repository\ReservationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Création et annulation des réservations (RG02 à RG08, RG10, RG12).
 * Utilisé par l'espace voyageur et par l'administration : les règles sont les mêmes,
 * seul le délai d'annulation d'une réservation confirmée diffère (voir peutAnnuler()).
 */
final class ReservationService
{
    /** Plafond par réservation, identique à la contrainte de l'entité. */
    public const VOYAGEURS_MAX = 50;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Transaction $transaction,
        private readonly ReservationRepository $reservations,
        private readonly ClockInterface $horloge,
        #[Autowire('%app.annulation.delai_jours%')]
        private readonly int $delaiAnnulationJours,
    ) {
    }

    /**
     * Crée une réservation EN_ATTENTE, sans paiement. Les places ne changent qu'à la confirmation du paiement.
     */
    public function reserver(OffreVoyage $offre, Voyageur $voyageur, int $nombreVoyageurs): Reservation
    {
        if ($nombreVoyageurs < 1 || $nombreVoyageurs > self::VOYAGEURS_MAX) {
            throw new ActionImpossibleException(sprintf('Le nombre de voyageurs doit être compris entre 1 et %d.', self::VOYAGEURS_MAX));
        }
        if (!$offre->estReservable($this->horloge->now())) {
            throw new ActionImpossibleException('Cette offre n\'est plus réservable.');
        }
        if ($nombreVoyageurs > $offre->getPlacesDisponibles()) {
            throw new ActionImpossibleException(sprintf(
                'Il ne reste que %d place%s pour cette offre.',
                $offre->getPlacesDisponibles(),
                $offre->getPlacesDisponibles() > 1 ? 's' : '',
            ));
        }

        $reservation = (new Reservation())
            ->setNombreVoyageurs($nombreVoyageurs)
            ->setMontantTotal(Montant::multiplier($offre->getPrix(), $nombreVoyageurs))
            ->setStatut(StatutReservation::EN_ATTENTE)
            ->setDateReservation($this->horloge->now());
        $offre->addReservation($reservation);
        $voyageur->addReservation($reservation);

        $this->em->persist($reservation);
        $this->em->flush();

        return $reservation;
    }

    /**
     * Motif du refus d'annulation, ou null si l'annulation est permise.
     */
    public function motifRefusAnnulation(Reservation $reservation, bool $parAdministrateur = false): ?string
    {
        $aujourdhui = $this->horloge->now()->setTime(0, 0);
        $depart = $reservation->getOffreVoyage()->getDateDepart()->setTime(0, 0);

        return match ($reservation->getStatut()) {
            StatutReservation::ANNULEE => 'Cette réservation est déjà annulée.',
            // Une réservation non payée peut être annulée à tout moment.
            StatutReservation::EN_ATTENTE => null,
            StatutReservation::CONFIRMEE => match (true) {
                $parAdministrateur && $aujourdhui >= $depart => 'Le voyage a commencé : une réservation confirmée ne peut plus être annulée.',
                $parAdministrateur => null,
                $aujourdhui > $this->dateLimiteAnnulation($reservation) => sprintf(
                    'Une réservation confirmée ne peut plus être annulée à moins de %d jours du départ (date limite : %s).',
                    $this->delaiAnnulationJours,
                    $this->dateLimiteAnnulation($reservation)->format('d/m/Y'),
                ),
                default => null,
            },
        };
    }

    public function peutAnnuler(Reservation $reservation, bool $parAdministrateur = false): bool
    {
        return $this->motifRefusAnnulation($reservation, $parAdministrateur) === null;
    }

    /**
     * Dernier jour où le voyageur peut annuler une réservation confirmée.
     */
    public function dateLimiteAnnulation(Reservation $reservation): \DateTimeImmutable
    {
        return $reservation->getOffreVoyage()->getDateDepart()->setTime(0, 0)->modify(sprintf('-%d days', $this->delaiAnnulationJours));
    }

    /**
     * Effets prévus d'une annulation, sans rien modifier (page de confirmation).
     */
    public function apercuAnnulation(Reservation $reservation): ResultatAnnulation
    {
        $paiement = $reservation->getPaiement();
        if ($reservation->getStatut() !== StatutReservation::CONFIRMEE) {
            $restantes = $paiement !== null ? \count($paiement->getReservations()) - 1 : 0;

            return new ResultatAnnulation(0, '0.00', $restantes > 0 ? $paiement->getStatut() : null, '0.00', $paiement !== null && $restantes === 0);
        }

        $autreConfirmee = $paiement !== null && $paiement->getReservations()->exists(
            static fn (int $i, Reservation $r): bool => $r !== $reservation && $r->getStatut() === StatutReservation::CONFIRMEE,
        );

        return new ResultatAnnulation(
            $reservation->getNombreVoyageurs(),
            (string) $reservation->getMontantTotal(),
            $paiement === null ? null : ($autreConfirmee ? StatutPaiement::PAYE : StatutPaiement::REMBOURSE),
            Montant::somme([$paiement?->getMontantRembourse() ?? '0.00', $reservation->getMontantTotal()]),
        );
    }

    /**
     * Annule une réservation dans une transaction.
     * Verrous : paiement, puis réservation, puis offre. Les règles sont revérifiées après verrouillage,
     * si bien qu'une seconde annulation simultanée est refusée et ne rend jamais les places deux fois.
     */
    public function annuler(Reservation $reservation, bool $parAdministrateur = false): ResultatAnnulation
    {
        return $this->transaction->executer(function () use ($reservation, $parAdministrateur): ResultatAnnulation {
            $this->em->refresh($reservation);
            $paiement = $reservation->getPaiement();
            if ($paiement !== null) {
                $this->transaction->verrouiller($paiement);
            }
            $this->transaction->verrouiller($reservation);
            if ($reservation->getPaiement() !== $paiement) {
                throw new ActionImpossibleException('La réservation a été modifiée entre-temps. Veuillez réessayer.');
            }

            $motif = $this->motifRefusAnnulation($reservation, $parAdministrateur);
            if ($motif !== null) {
                throw new ActionImpossibleException($motif);
            }

            return $reservation->getStatut() === StatutReservation::CONFIRMEE
                ? $this->annulerConfirmee($reservation, $paiement)
                : $this->annulerEnAttente($reservation, $paiement);
        });
    }

    /**
     * Réservation non payée : retirée de son paiement en attente, qui est recalculé ou supprimé.
     */
    private function annulerEnAttente(Reservation $reservation, ?Paiement $paiement): ResultatAnnulation
    {
        if ($paiement !== null && !\in_array($paiement->getStatut(), [StatutPaiement::EN_ATTENTE, StatutPaiement::ECHOUE], true)) {
            throw new ActionImpossibleException('Cette réservation est rattachée à un paiement déjà traité.');
        }

        if ($paiement === null) {
            $reservation->setStatut(StatutReservation::ANNULEE);

            return new ResultatAnnulation(0, '0.00', null, '0.00');
        }

        // Lecture avant toute modification : la requête relit l'état en base des réservations du paiement.
        $restantes = array_values(array_filter($this->reservations->findPourPaiement($paiement), static fn (Reservation $r): bool => $r !== $reservation));
        $reservation->setStatut(StatutReservation::ANNULEE);
        $paiement->removeReservation($reservation);
        if ($restantes === []) {
            $this->em->remove($paiement);

            return new ResultatAnnulation(0, '0.00', null, '0.00', true);
        }

        $paiement->setMontant(Montant::somme(array_map(static fn (Reservation $r): ?string => $r->getMontantTotal(), $restantes)));

        return new ResultatAnnulation(0, '0.00', $paiement->getStatut(), '0.00');
    }

    /**
     * Réservation confirmée : places rendues (RG08), lien avec le paiement conservé,
     * paiement REMBOURSE quand plus aucune de ses réservations n'est confirmée.
     */
    private function annulerConfirmee(Reservation $reservation, ?Paiement $paiement): ResultatAnnulation
    {
        // Ordre des verrous : réservations du paiement, puis offre.
        $reservationsDuPaiement = $paiement !== null ? $this->reservations->findPourPaiement($paiement) : [];
        $offre = $reservation->getOffreVoyage();
        $this->transaction->verrouiller($offre);
        $autreConfirmee = array_filter(
            $reservationsDuPaiement,
            static fn (Reservation $r): bool => $r !== $reservation && $r->getStatut() === StatutReservation::CONFIRMEE,
        ) !== [];

        $reservation->setStatut(StatutReservation::ANNULEE);
        $offre->setPlacesDisponibles($offre->getPlacesDisponibles() + $reservation->getNombreVoyageurs());

        if ($paiement === null) {
            return new ResultatAnnulation($reservation->getNombreVoyageurs(), (string) $reservation->getMontantTotal(), null, '0.00');
        }

        if (!$autreConfirmee) {
            $paiement->setStatut(StatutPaiement::REMBOURSE);
        }
        $rembourse = Montant::somme(array_map(
            static fn (Reservation $r): ?string => $r->getMontantTotal(),
            array_filter($reservationsDuPaiement, static fn (Reservation $r): bool => $r->getStatut() === StatutReservation::ANNULEE),
        ));

        return new ResultatAnnulation($reservation->getNombreVoyageurs(), (string) $reservation->getMontantTotal(), $paiement->getStatut(), $rembourse);
    }
}
