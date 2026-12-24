<?php

namespace App\Entity;

use App\Enum\CategorieDestination;
use App\Repository\DestinationRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: DestinationRepository::class)]
class Destination
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Le nom est obligatoire.')]
    #[Assert\Length(max: 255)]
    private ?string $nom = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Le pays est obligatoire.')]
    #[Assert\Length(max: 255)]
    private ?string $pays = null;

    /**
     * @var Collection<int, OffreVoyage>
     */
    #[ORM\OneToMany(targetEntity: OffreVoyage::class, mappedBy: 'destination', fetch: 'EXTRA_LAZY')]
    private Collection $offres;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank(message: 'La ville est obligatoire.')]
    #[Assert\Length(max: 100)]
    private ?string $ville = null;

    #[ORM\Column(length: 20, enumType: CategorieDestination::class)]
    #[Assert\NotNull(message: 'La catégorie est obligatoire.')]
    private ?CategorieDestination $categorie = null;

    // Noms de fichiers séparés par ";" (ex. "image1.jpg;image2.jpg"). Passer par getImages()/setImages().
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $images = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $localisation = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Assert\Length(max: 5000)]
    private ?string $description = null;

    // Calculée par un service à partir des avis approuvés : ne jamais la mettre dans un formulaire.
    #[ORM\Column(nullable: true)]
    #[Assert\Range(min: 0, max: 5)]
    private ?float $noteMoyenne = null;

    public function __construct()
    {
        $this->offres = new ArrayCollection();
    }

    public function __toString(): string
    {
        return (string) $this->nom;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        $this->nom = $nom;

        return $this;
    }

    public function getPays(): ?string
    {
        return $this->pays;
    }

    public function setPays(string $pays): static
    {
        $this->pays = $pays;

        return $this;
    }

    /**
     * @return Collection<int, OffreVoyage>
     */
    public function getOffres(): Collection
    {
        return $this->offres;
    }

    public function addOffre(OffreVoyage $offre): static
    {
        if (!$this->offres->contains($offre)) {
            $this->offres->add($offre);
            $offre->setDestination($this);
        }

        return $this;
    }

    // Pas de removeOffre() : destination est obligatoire sur OffreVoyage.
    // Pour retirer une offre, la supprimer ($em->remove()) ou la rattacher à une autre destination.

    public function getVille(): ?string
    {
        return $this->ville;
    }

    public function setVille(string $ville): static
    {
        $this->ville = $ville;

        return $this;
    }

    public function getCategorie(): ?CategorieDestination
    {
        return $this->categorie;
    }

    public function setCategorie(?CategorieDestination $categorie): static
    {
        $this->categorie = $categorie;

        return $this;
    }

    /**
     * @return list<string>
     */
    public function getImages(): array
    {
        if ($this->images === null || trim($this->images) === '') {
            return [];
        }

        return self::nettoyerImages(explode(';', $this->images));
    }

    /**
     * @param array<string> $images
     */
    public function setImages(array $images): static
    {
        $images = self::nettoyerImages($images);
        $this->images = $images === [] ? null : implode(';', $images);

        return $this;
    }

    public function getImagePrincipale(): ?string
    {
        return $this->getImages()[0] ?? null;
    }

    /**
     * Retire les espaces autour des noms et les entrées vides.
     *
     * @param array<string> $images
     *
     * @return list<string>
     */
    private static function nettoyerImages(array $images): array
    {
        return array_values(array_filter(
            array_map('trim', $images),
            static fn (string $image): bool => $image !== '',
        ));
    }

    public function getLocalisation(): ?string
    {
        return $this->localisation;
    }

    public function setLocalisation(?string $localisation): static
    {
        $this->localisation = $localisation;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getNoteMoyenne(): ?float
    {
        return $this->noteMoyenne;
    }

    public function setNoteMoyenne(?float $noteMoyenne): static
    {
        $this->noteMoyenne = $noteMoyenne;

        return $this;
    }
}
