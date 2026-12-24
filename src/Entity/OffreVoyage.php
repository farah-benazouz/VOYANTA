<?php

namespace App\Entity;

use App\Enum\StatutOffre;
use App\Offre\TypeOffre;
use App\Repository\OffreVoyageRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: OffreVoyageRepository::class)]
class OffreVoyage
{
    /** Un départ est « proche » s'il a lieu dans ce nombre de jours ou moins. */
    public const JOURS_DEPART_PROCHE = 14;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Le titre est obligatoire.')]
    #[Assert\Length(max: 255)]
    private ?string $titre = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Le type est obligatoire.')]
    #[Assert\Length(max: 255)]
    private ?string $type = null;

    #[ORM\Column(length: 20, enumType: StatutOffre::class)]
    private StatutOffre $statut = StatutOffre::BROUILLON;

    // Si vide, l'affichage utilise l'image principale de la destination (voir getImageAffichee()).
    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $image = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: 'La description est obligatoire.')]
    #[Assert\Length(max: 5000)]
    private ?string $description = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    #[Assert\NotBlank(message: 'Le prix est obligatoire.')]
    #[Assert\Positive(message: 'Le prix doit être supérieur à 0.')]
    #[Assert\LessThan(100000000, message: 'Le prix est trop élevé.')]
    private ?string $prix = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull(message: 'La date de départ est obligatoire.')]
    private ?\DateTimeImmutable $dateDepart = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull(message: 'La date de retour est obligatoire.')]
    #[Assert\GreaterThan(propertyPath: 'dateDepart', message: 'La date de retour doit être après la date de départ.')]
    private ?\DateTimeImmutable $dateRetour = null;

    #[ORM\Column]
    private ?bool $disponibilite = true;

    #[ORM\Column]
    #[Assert\NotNull(message: 'Le nombre de places est obligatoire.')]
    #[Assert\PositiveOrZero(message: 'Le nombre de places ne peut pas être négatif.')]
    private ?int $placesDisponibles = null;

    #[ORM\ManyToOne(inversedBy: 'offres')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull(message: 'La destination est obligatoire.')]
    private ?Destination $destination = null;

    /**
     * @var Collection<int, Reservation>
     */
    #[ORM\OneToMany(targetEntity: Reservation::class, mappedBy: 'offreVoyage', fetch: 'EXTRA_LAZY')]
    private Collection $reservations;

    /**
     * @var Collection<int, Favori>
     */
    #[ORM\OneToMany(targetEntity: Favori::class, mappedBy: 'offreVoyage', orphanRemoval: true)]
    private Collection $favoris;

    public function __construct()
    {
        $this->reservations = new ArrayCollection();
        $this->favoris = new ArrayCollection();
    }

    public function __toString(): string
    {
        return (string) $this->titre;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitre(): ?string
    {
        return $this->titre;
    }

    public function setTitre(string $titre): static
    {
        $this->titre = $titre;
        return $this;
    }

    public function getType(): ?string
    {
        return $this->type;
    }

    public function setType(string $type): static
    {
        $this->type = $type;
        return $this;
    }

    public function getStatut(): StatutOffre
    {
        return $this->statut;
    }

    public function setStatut(StatutOffre $statut): static
    {
        $this->statut = $statut;
        return $this;
    }

    public function getImage(): ?string
    {
        return $this->image;
    }

    public function setImage(?string $image): static
    {
        $this->image = $image !== null && trim($image) !== '' ? trim($image) : null;
        return $this;
    }

    /**
     * Image à afficher : celle de l'offre, sinon l'image principale de sa destination.
     */
    public function getImageAffichee(): ?string
    {
        return $this->image ?? $this->destination?->getImagePrincipale();
    }

    /**
     * RG12 : réservable seulement si publiée, disponible, avec des places, et départ dans le futur
     * (au plus tôt le lendemain de $maintenant).
     */
    public function estReservable(?\DateTimeImmutable $maintenant = null): bool
    {
        return $this->statut === StatutOffre::PUBLIEE
            && $this->disponibilite === true
            && $this->placesDisponibles !== null
            && $this->placesDisponibles > 0
            && $this->aUnDepartFutur($maintenant);
    }

    /**
     * Une offre ne peut être publiée que si son départ est dans le futur (au plus tôt le lendemain).
     */
    public function estPubliable(?\DateTimeImmutable $maintenant = null): bool
    {
        return $this->statut !== StatutOffre::PUBLIEE && $this->aUnDepartFutur($maintenant);
    }

    /**
     * Badge « Départ proche » : offre réservable dont le départ a lieu dans JOURS_DEPART_PROCHE jours ou moins.
     * Calculé à l'affichage, jamais enregistré.
     */
    public function estDepartProche(?\DateTimeImmutable $maintenant = null): bool
    {
        if (!$this->estReservable($maintenant)) {
            return false;
        }

        $aujourdhui = ($maintenant ?? new \DateTimeImmutable())->setTime(0, 0);

        return $aujourdhui->diff($this->dateDepart->setTime(0, 0))->days <= self::JOURS_DEPART_PROCHE;
    }

    /**
     * Nombre de voyageurs proposé dans le formulaire de réservation (modifiable) :
     * 2 pour un voyage de noces si les places le permettent, sinon 1. Le prix reste par voyageur.
     */
    public function getNombreVoyageursParDefaut(): int
    {
        return $this->type === TypeOffre::VOYAGE_DE_NOCES && (int) $this->placesDisponibles >= 2 ? 2 : 1;
    }

    public function aUnDepartFutur(?\DateTimeImmutable $maintenant = null): bool
    {
        $aujourdhui = ($maintenant ?? new \DateTimeImmutable())->setTime(0, 0);

        return $this->dateDepart !== null && $this->dateDepart->setTime(0, 0) > $aujourdhui;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(string $description): static
    {
        $this->description = $description;
        return $this;
    }

    public function getPrix(): ?string
    {
        return $this->prix;
    }

    public function setPrix(?string $prix): static
    {
        $this->prix = $prix;
        return $this;
    }

    public function getDateDepart(): ?\DateTimeImmutable
    {
        return $this->dateDepart;
    }

    public function setDateDepart(?\DateTimeImmutable $dateDepart): static
    {
        $this->dateDepart = $dateDepart;
        return $this;
    }

    public function getDateRetour(): ?\DateTimeImmutable
    {
        return $this->dateRetour;
    }

    public function setDateRetour(?\DateTimeImmutable $dateRetour): static
    {
        $this->dateRetour = $dateRetour;
        return $this;
    }

    public function isDisponibilite(): ?bool
    {
        return $this->disponibilite;
    }

    public function setDisponibilite(bool $disponibilite): static
    {
        $this->disponibilite = $disponibilite;
        return $this;
    }

    public function getPlacesDisponibles(): ?int
    {
        return $this->placesDisponibles;
    }

    public function setPlacesDisponibles(?int $placesDisponibles): static
    {
        $this->placesDisponibles = $placesDisponibles;
        return $this;
    }

    public function getDestination(): ?Destination
    {
        return $this->destination;
    }

    public function setDestination(?Destination $destination): static
    {
        $this->destination = $destination;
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
            $reservation->setOffreVoyage($this);
        }

        return $this;
    }

    // Pas de removeReservation() : offreVoyage est obligatoire sur Reservation.
    // Une réservation s'annule (statut ANNULEE), elle n'est pas détachée de son offre.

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
            $favori->setOffreVoyage($this);
        }

        return $this;
    }

    public function removeFavori(Favori $favori): static
    {
        // orphanRemoval : le favori retiré sera supprimé de la base au prochain flush.
        if ($this->favoris->removeElement($favori)) {
            if ($favori->getOffreVoyage() === $this) {
                $favori->setOffreVoyage(null);
            }
        }

        return $this;
    }

    // Plus de collection avis : un avis est lié à une réservation (RG11),
    // les avis d'une offre se lisent via ses réservations ou AvisRepository.
}
