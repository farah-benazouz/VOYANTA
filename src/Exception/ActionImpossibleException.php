<?php

namespace App\Exception;

/**
 * Action refusée par une règle de gestion. Le message est destiné à l'utilisateur (affiché en message flash).
 */
final class ActionImpossibleException extends \DomainException
{
}
