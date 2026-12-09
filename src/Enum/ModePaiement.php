<?php

namespace App\Enum;

/**
 * Mode de paiement choisi par le voyageur.
 * Paiement SIMULÉ : aucune donnée bancaire n'est stockée.
 */
enum ModePaiement: string
{
    case CARTE = 'CARTE';
    case PAYPAL = 'PAYPAL';
    case VIREMENT = 'VIREMENT';

    public function label(): string
    {
        return match ($this) {
            self::CARTE => 'Carte bancaire',
            self::PAYPAL => 'PayPal',
            self::VIREMENT => 'Virement bancaire',
        };
    }
}
