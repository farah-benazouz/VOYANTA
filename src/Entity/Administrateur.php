<?php

namespace App\Entity;

use App\Enum\Role;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Administrateur extends Utilisateur (UML).
 * Stocké dans la table "utilisateur" avec type = 'administrateur'.
 */
#[ORM\Entity]
class Administrateur extends Utilisateur
{
    // nullable en base (obligatoire en SINGLE_TABLE : les lignes "voyageur" n'ont pas de poste),
    // mais obligatoire côté PHP grâce à NotBlank.
    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\NotBlank(message: 'Le poste est obligatoire.')]
    #[Assert\Length(max: 100)]
    private ?string $poste = null;

    public function __construct()
    {
        parent::__construct(self::roleAttendu());
    }

    public static function roleAttendu(): Role
    {
        return Role::ADMINISTRATEUR;
    }

    public function getPoste(): ?string
    {
        return $this->poste;
    }

    public function setPoste(?string $poste): static
    {
        $this->poste = $poste;
        return $this;
    }
}
