<?php

namespace App\Recherche;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Critères de recherche du catalogue public, lus depuis l'URL (formulaire GET).
 * Un critère nul n'est pas appliqué.
 */
final class CriteresRechercheOffres
{
    public const TRI_PRIX_CROISSANT = 'prix_asc';
    public const TRI_PRIX_DECROISSANT = 'prix_desc';

    /** Nom ou ville de la destination. */
    #[Assert\Length(max: 100, maxMessage: 'La destination ne doit pas dépasser {{ limit }} caractères.')]
    public ?string $destination = null;

    #[Assert\Length(max: 255)]
    public ?string $pays = null;

    #[Assert\PositiveOrZero(message: 'Le prix minimum ne peut pas être négatif.')]
    public ?float $prixMin = null;

    #[Assert\PositiveOrZero(message: 'Le prix maximum ne peut pas être négatif.')]
    #[Assert\GreaterThanOrEqual(propertyPath: 'prixMin', message: 'Le prix maximum doit être supérieur ou égal au prix minimum.')]
    public ?float $prixMax = null;

    /** Départ à partir de cette date. */
    public ?\DateTimeImmutable $departDu = null;

    /** Retour au plus tard à cette date. */
    #[Assert\GreaterThanOrEqual(propertyPath: 'departDu', message: 'La date de retour doit être après la date de départ.')]
    public ?\DateTimeImmutable $retourAu = null;

    /** Clé d'un pack (voir TypeOffre::packs()). Une clé inconnue est ignorée par le formulaire. */
    public ?string $pack = null;

    #[Assert\Choice(choices: [self::TRI_PRIX_CROISSANT, self::TRI_PRIX_DECROISSANT], message: 'Ce tri n\'existe pas.')]
    public ?string $tri = null;

    public function estVide(): bool
    {
        return trim((string) $this->destination) === '' && trim((string) $this->pays) === ''
            && $this->prixMin === null && $this->prixMax === null
            && $this->departDu === null && $this->retourAu === null
            && $this->pack === null;
    }
}
