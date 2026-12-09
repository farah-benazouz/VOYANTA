<?php

namespace App\Entity;

use App\Repository\AvisRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Avis d'un voyageur sur une offre.
 * Visible publiquement seulement après approbation par un administrateur.
 * Un seul avis par voyageur et par offre (évite de fausser la note moyenne).
 */
#[ORM\Entity(repositoryClass: AvisRepository::class)]
#[ORM\UniqueConstraint(name: 'UNIQ_AVIS_VOYAGEUR_OFFRE', columns: ['voyageur_id', 'offre_voyage_id'])]
#[UniqueEntity(fields: ['voyageur', 'offreVoyage'], message: 'Vous avez déjà donné votre avis sur cette offre.')]
class Avis
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::SMALLINT)]
    #[Assert\NotNull(message: 'La note est obligatoire.')]
    #[Assert\Range(min: 1, max: 5, notInRangeMessage: 'La note doit être comprise entre {{ min }} et {{ max }}.')]
    private ?int $note = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: 'Le commentaire est obligatoire.')]
    #[Assert\Length(min: 10, max: 2000, minMessage: 'Le commentaire doit contenir au moins {{ limit }} caractères.')]
    private ?string $commentaire = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    // Modération : false tant qu'un administrateur n'a pas validé l'avis.
    #[ORM\Column]
    private bool $approuve = false;

    #[ORM\ManyToOne(inversedBy: 'avis')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Voyageur $voyageur = null;

    #[ORM\ManyToOne(inversedBy: 'avis')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?OffreVoyage $offreVoyage = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNote(): ?int
    {
        return $this->note;
    }

    public function setNote(?int $note): static
    {
        $this->note = $note;
        return $this;
    }

    public function getCommentaire(): ?string
    {
        return $this->commentaire;
    }

    public function setCommentaire(?string $commentaire): static
    {
        $this->commentaire = $commentaire;
        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;
        return $this;
    }

    public function isApprouve(): bool
    {
        return $this->approuve;
    }

    public function setApprouve(bool $approuve): static
    {
        $this->approuve = $approuve;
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
