<?php

namespace App\Entity;

use App\Enum\ModePaiement;
use App\Enum\StatutPaiement;
use App\Enum\StatutReservation;
use App\Service\Montant;
use App\Repository\PaiementRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Paiement SIMULÉ d'une ou plusieurs réservations du même voyageur.
 * Aucune donnée bancaire (numéro de carte, IBAN...) n'est stockée.
 *
 * Une réservation a 0 ou 1 paiement : la clé étrangère paiement_id (nullable) est portée par Reservation.
 */
#[ORM\Entity(repositoryClass: PaiementRepository::class)]
class Paiement
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    // Somme des montants des réservations, calculée côté serveur : jamais saisie dans un formulaire.
    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    #[Assert\PositiveOrZero]
    private ?string $montant = null;

    #[ORM\Column(enumType: ModePaiement::class)]
    #[Assert\NotNull(message: 'Veuillez choisir un mode de paiement.')]
    private ?ModePaiement $modePaiement = null;

    #[ORM\Column(enumType: StatutPaiement::class)]
    private StatutPaiement $statut = StatutPaiement::EN_ATTENTE;

    // Rempli uniquement quand le paiement réussit (statut PAYE).
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $datePaiement = null;

    /**
     * Pas de cascade : supprimer un paiement ne supprime jamais de réservation.
     *
     * @var Collection<int, Reservation>
     */
    #[ORM\OneToMany(targetEntity: Reservation::class, mappedBy: 'paiement')]
    private Collection $reservations;

    public function __construct()
    {
        $this->reservations = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMontant(): ?string
    {
        return $this->montant;
    }

    public function setMontant(string $montant): static
    {
        $this->montant = $montant;
        return $this;
    }

    public function getModePaiement(): ?ModePaiement
    {
        return $this->modePaiement;
    }

    public function setModePaiement(?ModePaiement $modePaiement): static
    {
        $this->modePaiement = $modePaiement;
        return $this;
    }

    public function getStatut(): StatutPaiement
    {
        return $this->statut;
    }

    public function setStatut(StatutPaiement $statut): static
    {
        $this->statut = $statut;
        return $this;
    }

    public function getDatePaiement(): ?\DateTimeImmutable
    {
        return $this->datePaiement;
    }

    public function setDatePaiement(?\DateTimeImmutable $datePaiement): static
    {
        $this->datePaiement = $datePaiement;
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
            $reservation->setPaiement($this);
        }

        return $this;
    }

    public function removeReservation(Reservation $reservation): static
    {
        if ($this->reservations->removeElement($reservation)) {
            if ($reservation->getPaiement() === $this) {
                $reservation->setPaiement(null);
            }
        }

        return $this;
    }

    /**
     * Montant remboursé : somme des réservations annulées encore rattachées au paiement.
     * Seule une réservation confirmée (donc payée) garde son lien avec le paiement après annulation.
     */
    public function getMontantRembourse(): string
    {
        if ($this->statut !== StatutPaiement::PAYE && $this->statut !== StatutPaiement::REMBOURSE) {
            return '0.00';
        }

        return Montant::somme($this->reservations
            ->filter(static fn (Reservation $r): bool => $r->getStatut() === StatutReservation::ANNULEE)
            ->map(static fn (Reservation $r): ?string => $r->getMontantTotal()));
    }

    /**
     * Voyageur commun à toutes les réservations du paiement.
     */
    public function getVoyageur(): ?Voyageur
    {
        $premiere = $this->reservations->first();

        return $premiere instanceof Reservation ? $premiere->getVoyageur() : null;
    }

    #[Assert\Callback]
    public function validerReservations(ExecutionContextInterface $context): void
    {
        if ($this->reservations->isEmpty()) {
            $context->buildViolation('Un paiement doit couvrir au moins une réservation.')
                ->atPath('reservations')
                ->addViolation();

            return;
        }

        $voyageur = $this->getVoyageur();
        foreach ($this->reservations as $reservation) {
            if ($reservation->getVoyageur() !== $voyageur) {
                $context->buildViolation('Toutes les réservations d\'un paiement doivent appartenir au même voyageur.')
                    ->atPath('reservations')
                    ->addViolation();

                return;
            }
        }
    }
}
