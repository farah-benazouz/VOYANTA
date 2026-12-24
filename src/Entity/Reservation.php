<?php

namespace App\Entity;

use App\Enum\StatutReservation;
use App\Repository\ReservationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ReservationRepository::class)]
class Reservation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $dateReservation = null;

    #[ORM\Column(enumType: StatutReservation::class)]
    private StatutReservation $statut = StatutReservation::EN_ATTENTE;

    #[ORM\Column]
    #[Assert\NotNull(message: 'Le nombre de voyageurs est obligatoire.')]
    #[Assert\Positive(message: 'Il faut au moins 1 voyageur.')]
    #[Assert\LessThanOrEqual(50, message: 'Maximum 50 voyageurs par réservation.')]
    private ?int $nombreVoyageurs = null;

    // Calculé côté serveur (prix de l'offre x nombreVoyageurs) : jamais saisi dans un formulaire.
    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    #[Assert\PositiveOrZero]
    private ?string $montantTotal = null;

    #[ORM\ManyToOne(inversedBy: 'reservations')]
    #[ORM\JoinColumn(nullable: false)]
    private ?OffreVoyage $offreVoyage = null;

    #[ORM\ManyToOne(inversedBy: 'reservations')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Voyageur $voyageur = null;

    // 0..1 : null tant que la réservation n'est pas payée. Un paiement peut couvrir plusieurs réservations.
    #[ORM\ManyToOne(inversedBy: 'reservations')]
    #[ORM\JoinColumn(nullable: true)]
    private ?Paiement $paiement = null;

    // 0..1 : un seul avis par réservation (RG11).
    #[ORM\OneToOne(mappedBy: 'reservation')]
    private ?Avis $avis = null;

    public function __construct()
    {
        $this->dateReservation = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDateReservation(): ?\DateTimeImmutable
    {
        return $this->dateReservation;
    }

    public function setDateReservation(\DateTimeImmutable $dateReservation): static
    {
        $this->dateReservation = $dateReservation;

        return $this;
    }

    public function getStatut(): StatutReservation
    {
        return $this->statut;
    }

    public function setStatut(StatutReservation $statut): static
    {
        $this->statut = $statut;
        return $this;
    }

    public function getNombreVoyageurs(): ?int
    {
        return $this->nombreVoyageurs;
    }

    public function setNombreVoyageurs(?int $nombreVoyageurs): static
    {
        $this->nombreVoyageurs = $nombreVoyageurs;
        return $this;
    }

    public function getMontantTotal(): ?string
    {
        return $this->montantTotal;
    }

    public function setMontantTotal(string $montantTotal): static
    {
        $this->montantTotal = $montantTotal;
        return $this;
    }

    public function getOffreVoyage(): ?OffreVoyage
    {
        return $this->offreVoyage;
    }

    public function setOffreVoyage(OffreVoyage $offreVoyage): static
    {
        $this->offreVoyage = $offreVoyage;
        return $this;
    }

    public function getVoyageur(): ?Voyageur
    {
        return $this->voyageur;
    }

    public function setVoyageur(Voyageur $voyageur): static
    {
        $this->voyageur = $voyageur;
        return $this;
    }

    public function getPaiement(): ?Paiement
    {
        return $this->paiement;
    }

    public function setPaiement(?Paiement $paiement): static
    {
        $this->paiement = $paiement;
        return $this;
    }

    public function getAvis(): ?Avis
    {
        return $this->avis;
    }

    public function setAvis(Avis $avis): static
    {
        $this->avis = $avis;

        // Maintient le côté propriétaire (Avis) cohérent.
        if ($avis->getReservation() !== $this) {
            $avis->setReservation($this);
        }

        return $this;
    }

    /**
     * Côté inverse uniquement : à appeler quand l'avis est supprimé, pour ne pas garder de référence vers lui.
     */
    public function detacherAvis(): static
    {
        $this->avis = null;

        return $this;
    }
}
