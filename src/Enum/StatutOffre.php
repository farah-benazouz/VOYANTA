<?php

namespace App\Enum;

/**
 * Cycle de vie d'une offre : seule une offre PUBLIEE est visible et réservable (RG12).
 * ARCHIVEE remplace la suppression d'une offre qui a des réservations.
 */
enum StatutOffre: string
{
    case BROUILLON = 'BROUILLON';
    case PUBLIEE = 'PUBLIEE';
    case ARCHIVEE = 'ARCHIVEE';

    public function label(): string
    {
        return match ($this) {
            self::BROUILLON => 'Brouillon',
            self::PUBLIEE => 'Publiée',
            self::ARCHIVEE => 'Archivée',
        };
    }
}
