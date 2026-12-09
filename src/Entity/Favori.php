<?php

namespace App\Entity;

use App\Repository\FavoriRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;

/**
 * Un voyageur ne peut mettre une même offre en favori qu'une seule fois.
 */
#[ORM\Entity(repositoryClass: FavoriRepository::class)]
#[ORM\UniqueConstraint(name: 'UNIQ_FAVORI_VOYAGEUR_OFFRE', columns: ['voyageur_id', 'offre_voyage_id'])]
#[UniqueEntity(fields: ['voyageur', 'offreVoyage'], message: 'Cette offre est déjà dans vos favoris.')]
class Favori
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $dateAjout = null;

    #[ORM\ManyToOne(inversedBy: 'favoris')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Voyageur $voyageur = null;

    #[ORM\ManyToOne(inversedBy: 'favoris')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?OffreVoyage $offreVoyage = null;

    public function __construct()
    {
        $this->dateAjout = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDateAjout(): ?\DateTimeImmutable
    {
        return $this->dateAjout;
    }

    public function setDateAjout(\DateTimeImmutable $dateAjout): static
    {
        $this->dateAjout = $dateAjout;
        return $this;
    }

    public function getVoyageur(): ?Voyageur
    {
        return $this->voyageur;
    }

    public function setVoyageur(?Voyageur $voyageur): static
    {
        $this->voyageur = $voyageur;
        return $this;
    }

    public function getOffreVoyage(): ?OffreVoyage
    {
        return $this->offreVoyage;
    }

    public function setOffreVoyage(?OffreVoyage $offreVoyage): static
    {
        $this->offreVoyage = $offreVoyage;
        return $this;
    }
}
