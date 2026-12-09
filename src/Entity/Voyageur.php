<?php

namespace App\Entity;

use App\Enum\Role;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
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

    /**
     * @var Collection<int, Reservation>
     */
    #[ORM\OneToMany(targetEntity: Reservation::class, mappedBy: 'voyageur')]
    private Collection $reservations;

    /**
     * @var Collection<int, Favori>
     */
    #[ORM\OneToMany(targetEntity: Favori::class, mappedBy: 'voyageur', orphanRemoval: true)]
    private Collection $favoris;

    /**
     * @var Collection<int, Avis>
     */
    #[ORM\OneToMany(targetEntity: Avis::class, mappedBy: 'voyageur', orphanRemoval: true)]
    private Collection $avis;

    public function __construct()
    {
        parent::__construct(self::roleAttendu());
        $this->reservations = new ArrayCollection();
        $this->favoris = new ArrayCollection();
        $this->avis = new ArrayCollection();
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

    /**
     * @return Collection<int, Reservation>
     */
    public function getReservations(): Collection
    {
        return $this->reservations;
    }

    public function addReservation(Reservation $reservation): static
    {
        if (!$this->reservations->contains($reservation)) {
            $this->reservations->add($reservation);
            $reservation->setVoyageur($this);
        }

        return $this;
    }

    public function removeReservation(Reservation $reservation): static
    {
        if ($this->reservations->removeElement($reservation)) {
            if ($reservation->getVoyageur() === $this) {
                $reservation->setVoyageur(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, Favori>
     */
    public function getFavoris(): Collection
    {
        return $this->favoris;
    }

    public function addFavori(Favori $favori): static
    {
        if (!$this->favoris->contains($favori)) {
            $this->favoris->add($favori);
            $favori->setVoyageur($this);
        }

        return $this;
    }

    public function removeFavori(Favori $favori): static
    {
        // orphanRemoval : le favori retiré sera supprimé de la base au prochain flush.
        if ($this->favoris->removeElement($favori)) {
            if ($favori->getVoyageur() === $this) {
                $favori->setVoyageur(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, Avis>
     */
    public function getAvis(): Collection
    {
        return $this->avis;
    }

    public function addAvis(Avis $avis): static
    {
        if (!$this->avis->contains($avis)) {
            $this->avis->add($avis);
            $avis->setVoyageur($this);
        }

        return $this;
    }

    public function removeAvis(Avis $avis): static
    {
        // orphanRemoval : l'avis retiré sera supprimé de la base au prochain flush.
        if ($this->avis->removeElement($avis)) {
            if ($avis->getVoyageur() === $this) {
                $avis->setVoyageur(null);
            }
        }

        return $this;
    }
}
