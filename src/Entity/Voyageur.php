<?php

namespace App\Entity;

use App\Enum\Role;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Voyageur extends Utilisateur (UML).
 * Stocké dans la table "utilisateur" avec type = 'voyageur'.
 */
#[ORM\Entity]
class Voyageur extends Utilisateur
{
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Assert\Length(max: 2000)]
    private ?string $preferences = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2, nullable: true)]
    #[Assert\PositiveOrZero(message: 'Le budget ne peut pas être négatif.')]
    #[Assert\LessThan(100000000, message: 'Le budget est trop élevé.')]
    private ?string $budgetMax = null;

    public function __construct()
    {
        parent::__construct(self::roleAttendu());
    }

    public static function roleAttendu(): Role
    {
        return Role::VOYAGEUR;
    }

    public function getPreferences(): ?string
    {
        return $this->preferences;
    }

    public function setPreferences(?string $preferences): static
    {
        $this->preferences = $preferences;
        return $this;
    }

    public function getBudgetMax(): ?string
    {
        return $this->budgetMax;
    }

    public function setBudgetMax(?string $budgetMax): static
    {
        $this->budgetMax = $budgetMax;
        return $this;
    }
}
