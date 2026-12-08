<?php

namespace App\Enum;

enum Role: string
{
    case VISITEUR = 'VISITEUR';
    case VOYAGEUR = 'VOYAGEUR';
    case ADMINISTRATEUR = 'ADMINISTRATEUR';
}
