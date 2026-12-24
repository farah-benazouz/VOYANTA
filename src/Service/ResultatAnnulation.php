<?php

namespace App\Service;

use App\Enum\StatutPaiement;

/**
 * Effets d'une annulation, prévus (page de confirmation) ou réalisés.
 */
final class ResultatAnnulation
{
    public function __construct(
        /** Places rendues à l'offre : le nombre de voyageurs si la réservation était confirmée, sinon 0. */
        public readonly int $placesRendues,
        /** Montant remboursé pour cette réservation ("0.00" si elle n'était pas payée). */
        public readonly string $montantRembourse,
        /** Statut du paiement après l'annulation, null s'il n'y en a pas (ou plus). */
        public readonly ?StatutPaiement $statutPaiement,
        /** Montant remboursé cumulé sur le paiement après l'annulation. */
        public readonly string $montantRembourseSurLePaiement,
        /** Le paiement en attente ne couvrait plus aucune réservation et a été supprimé. */
        public readonly bool $paiementSupprime = false,
    ) {
    }
}
