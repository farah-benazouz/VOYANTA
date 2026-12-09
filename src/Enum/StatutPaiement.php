<?php

namespace App\Enum;

/**
 * Statut d'un paiement simulé.
 */
enum StatutPaiement: string
{
    case EN_ATTENTE = 'EN_ATTENTE';
    case ACCEPTE = 'ACCEPTE';
    case REFUSE = 'REFUSE';
    case REMBOURSE = 'REMBOURSE';

    public function label(): string
    {
        return match ($this) {
            self::EN_ATTENTE => 'En attente',
            self::ACCEPTE => 'Accepté',
            self::REFUSE => 'Refusé',
            self::REMBOURSE => 'Remboursé',
        };
    }
}
