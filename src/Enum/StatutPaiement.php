<?php

namespace App\Enum;

/**
 * Statut d'un paiement simulé.
 */
enum StatutPaiement: string
{
    case EN_ATTENTE = 'EN_ATTENTE';
    case PAYE = 'PAYE';
    case ECHOUE = 'ECHOUE';
    case REMBOURSE = 'REMBOURSE';

    public function label(): string
    {
        return match ($this) {
            self::EN_ATTENTE => 'En attente',
            self::PAYE => 'Payé',
            self::ECHOUE => 'Échoué',
            self::REMBOURSE => 'Remboursé',
        };
    }
}
