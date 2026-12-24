<?php

namespace App\Entity;

use App\Repository\AvisRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Avis laissé sur une réservation admissible (RG11) : confirmée et voyage terminé.
 * Un seul avis par réservation. Le voyageur et l'offre se lisent via la réservation.
 * Visible publiquement seulement après approbation par un administrateur.
 */
#[ORM\Entity(repositoryClass: AvisRepository::class)]
#[UniqueEntity(fields: ['reservation'], message: 'Vous avez déjà donné votre avis sur cette réservation.')]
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

    // OneToOne : la colonne reservation_id est non nulle et unique.
    #[ORM\OneToOne(inversedBy: 'avis')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull(message: 'La réservation est obligatoire.')]
    private ?Reservation $reservation = null;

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

    public function getReservation(): ?Reservation
    {
        return $this->reservation;
    }

    public function setReservation(Reservation $reservation): static
    {
        $this->reservation = $reservation;

        // Maintient le côté inverse (Reservation::$avis) cohérent.
        if ($reservation->getAvis() !== $this) {
            $reservation->setAvis($this);
        }

        return $this;
    }

    public function getVoyageur(): ?Voyageur
    {
        return $this->reservation?->getVoyageur();
    }

    public function getOffreVoyage(): ?OffreVoyage
    {
        return $this->reservation?->getOffreVoyage();
    }
}
