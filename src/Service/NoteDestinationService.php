<?php

namespace App\Service;

use App\Entity\Destination;
use App\Repository\AvisRepository;

/**
 * Note d'une destination = moyenne des avis approuvés de toutes ses offres (décision du diagramme corrigé).
 * Sans avis approuvé, la note vaut null.
 */
final class NoteDestinationService
{
    public function __construct(private readonly AvisRepository $avis)
    {
    }

    /**
     * Recalcule la note à partir de la base. À appeler après un flush, dans la même transaction.
     */
    public function recalculer(Destination $destination): ?float
    {
        $moyenne = $this->avis->moyenneApprouveePourDestination($destination);
        $note = $moyenne !== null ? round($moyenne, 1) : null;
        $destination->setNoteMoyenne($note);

        return $note;
    }
}
