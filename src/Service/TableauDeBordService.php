<?php

namespace App\Service;

use App\Entity\Reservation;
use App\Enum\StatutOffre;
use App\Enum\StatutReservation;
use App\Repository\DestinationRepository;
use App\Repository\OffreVoyageRepository;
use App\Repository\ReservationRepository;
use App\Repository\UtilisateurRepository;
use Psr\Clock\ClockInterface;

/**
 * Chiffres du tableau de bord d'administration, obtenus par des requêtes d'agrégation
 * (COUNT, SUM, GROUP BY) : aucune entité n'est chargée pour les compter.
 */
final class TableauDeBordService
{
    private const MOIS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];

    public function __construct(
        private readonly UtilisateurRepository $utilisateurs,
        private readonly DestinationRepository $destinations,
        private readonly OffreVoyageRepository $offres,
        private readonly ReservationRepository $reservations,
        private readonly ClockInterface $horloge,
    ) {
    }

    /**
     * @return array{utilisateurs: int, voyageurs: int, administrateurs: int, destinations: int, offres_publiees: int, reservations: int, montant_confirme: string}
     */
    public function indicateurs(): array
    {
        $parType = $this->utilisateurs->compterParType();

        return [
            'utilisateurs' => $parType['voyageur'] + $parType['administrateur'],
            'voyageurs' => $parType['voyageur'],
            'administrateurs' => $parType['administrateur'],
            'destinations' => $this->destinations->compter(),
            'offres_publiees' => $this->offres->compterParStatut(StatutOffre::PUBLIEE),
            'reservations' => $this->reservations->compter(),
            'montant_confirme' => $this->reservations->sommeMontantsConfirmes(),
        ];
    }

    /**
     * Réservations des $nombreMois derniers mois, mois courant compris, y compris les mois à zéro.
     *
     * @return list<array{mois: string, libelle: string, total: int}>
     */
    public function reservationsParMois(int $nombreMois = 12): array
    {
        $debut = $this->horloge->now()->modify('first day of this month')->setTime(0, 0)->modify(sprintf('-%d months', $nombreMois - 1));
        $totaux = $this->reservations->compterParMoisDepuis($debut);

        $resultat = [];
        for ($i = 0; $i < $nombreMois; ++$i) {
            $mois = $debut->modify(sprintf('+%d months', $i));
            $cle = $mois->format('Y-m');
            $resultat[] = [
                'mois' => $cle,
                'libelle' => self::MOIS[(int) $mois->format('n') - 1].' '.$mois->format('Y'),
                'total' => $totaux[$cle] ?? 0,
            ];
        }

        return $resultat;
    }

    /**
     * Tous les statuts, y compris ceux à zéro, dans l'ordre de l'énumération.
     *
     * @return list<array{statut: StatutReservation, total: int}>
     */
    public function reservationsParStatut(): array
    {
        $totaux = $this->reservations->compterParStatut();

        return array_map(
            static fn (StatutReservation $statut): array => ['statut' => $statut, 'total' => $totaux[$statut->value] ?? 0],
            StatutReservation::cases(),
        );
    }

    /**
     * @return list<array{id: int, nom: string, total: int}>
     */
    public function destinationsLesPlusReservees(): array
    {
        return $this->reservations->destinationsLesPlusReservees(5);
    }

    /**
     * @return list<Reservation>
     */
    public function dernieresReservations(): array
    {
        return $this->reservations->findDernieres(5);
    }
}
