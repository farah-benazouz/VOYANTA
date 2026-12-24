<?php

namespace App\Enum;

enum CategorieDestination: string
{
    case PLAGE = 'PLAGE';
    case MONTAGNE = 'MONTAGNE';
    case VILLE = 'VILLE';
    case CULTURE = 'CULTURE';
    case NATURE = 'NATURE';
    case AVENTURE = 'AVENTURE';

    public function label(): string
    {
        return match ($this) {
            self::PLAGE => 'Plage',
            self::MONTAGNE => 'Montagne',
            self::VILLE => 'Ville',
            self::CULTURE => 'Culture',
            self::NATURE => 'Nature',
            self::AVENTURE => 'Aventure',
        };
    }
}
