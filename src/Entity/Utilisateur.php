<?php

namespace App\Entity;

use App\Enum\Role;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Classe mère abstraite : on ne crée jamais un "Utilisateur" directement,
 * seulement un Voyageur ou un Administrateur.
 *
 * Héritage SINGLE_TABLE : tous les comptes sont dans la table "utilisateur",
 * la colonne "type" (discriminateur) indique la sous-classe.
 */
#[ORM\Entity(repositoryClass: UtilisateurRepository::class)]
#[ORM\Table(name: 'utilisateur')]
#[ORM\UniqueConstraint(name: 'UNIQ_UTILISATEUR_EMAIL', columns: ['email'])]
#[ORM\InheritanceType('SINGLE_TABLE')]
#[ORM\DiscriminatorColumn(name: 'type', type: 'string', length: 20)]
#[ORM\DiscriminatorMap(['voyageur' => Voyageur::class, 'administrateur' => Administrateur::class])]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity(fields: ['email'], entityClass: Utilisateur::class, message: 'Un compte existe déjà avec cette adresse email.')]
abstract class Utilisateur implements UserInterface, PasswordAuthenticatedUserInterface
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
    #[Assert\NotBlank(message: 'Le prénom est obligatoire.')]
    #[Assert\Length(max: 255)]
    private ?string $prenom = null;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank(message: 'L\'email est obligatoire.')]
    #[Assert\Email(message: 'L\'adresse email n\'est pas valide.')]
    #[Assert\Length(max: 180)]
    private ?string $email = null;

    // Mot de passe HASHÉ uniquement. Le mot de passe en clair est validé dans le formulaire.
    #[ORM\Column(length: 255)]
    private ?string $motDePasse = null;

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Length(max: 20)]
    #[Assert\Regex(pattern: '/^\+?[0-9 .\-]{6,20}$/', message: 'Le numéro de téléphone n\'est pas valide.')]
    private ?string $telephone = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $photoProfil = null;

    // Fixé une seule fois par le constructeur de la sous-classe : aucun setter public.
    #[ORM\Column(enumType: Role::class)]
    private Role $role;

    #[ORM\Column]
    private ?\DateTimeImmutable $dateInscription = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $updatedAt = null;

    protected function __construct(Role $role)
    {
        $now = new \DateTimeImmutable();

        $this->role = $role;
        $this->dateInscription = $now;
        $this->createdAt = $now;
        $this->updatedAt = $now;

        $this->verifierCoherenceRole();
    }

    /**
     * Rôle (enum UML) qui correspond obligatoirement à la sous-classe.
     */
    abstract public static function roleAttendu(): Role;

    #[ORM\PrePersist]
    public function onPrePersist(): void
    {
        $this->verifierCoherenceRole();
    }

    #[ORM\PreUpdate]
    public function onPreUpdate(): void
    {
        $this->verifierCoherenceRole();
        $this->updatedAt = new \DateTimeImmutable();
    }

    /**
     * Garde-fou : le champ role doit toujours correspondre au type Doctrine.
     */
    private function verifierCoherenceRole(): void
    {
        if ($this->role !== static::roleAttendu()) {
            throw new \LogicException(sprintf(
                'Incohérence : %s doit avoir le rôle %s, %s trouvé.',
                static::class,
                static::roleAttendu()->value,
                $this->role->value,
            ));
        }
    }

    // ---- Symfony Security ----

    public function getUserIdentifier(): string
    {
        return (string) $this->email;
    }

    /**
     * Convertit l'enum Role (UML) en rôles Symfony.
     * Voyageur : ROLE_USER + ROLE_VOYAGEUR. Administrateur : ROLE_USER + ROLE_ADMIN.
     * VISITEUR existe dans le diagramme mais aucun compte ne le porte (visiteur = non connecté).
     *
     * @return list<string>
     */
    public function getRoles(): array
    {
        return match ($this->role) {
            Role::VOYAGEUR => ['ROLE_USER', 'ROLE_VOYAGEUR'],
            Role::ADMINISTRATEUR => ['ROLE_USER', 'ROLE_ADMIN'],
            Role::VISITEUR => throw new \LogicException('Aucun compte ne peut avoir le rôle VISITEUR.'),
        };
    }

    public function getPassword(): ?string
    {
        return $this->motDePasse;
    }

    #[\Deprecated]
    public function eraseCredentials(): void
    {
        // Aucune donnée sensible temporaire stockée sur l'entité.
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

    public function getPrenom(): ?string
    {
        return $this->prenom;
    }

    public function setPrenom(string $prenom): static
    {
        $this->prenom = $prenom;
        return $this;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        // Normalisé pour que l'unicité (RG01) ne dépende pas des majuscules ou des espaces.
        $this->email = mb_strtolower(trim($email));
        return $this;
    }

    public function getMotDePasse(): ?string
    {
        return $this->motDePasse;
    }

    public function setMotDePasse(string $motDePasse): static
    {
        $this->motDePasse = $motDePasse;
        return $this;
    }

    public function getTelephone(): ?string
    {
        return $this->telephone;
    }

    public function setTelephone(?string $telephone): static
    {
        $this->telephone = $telephone;
        return $this;
    }

    public function getPhotoProfil(): ?string
    {
        return $this->photoProfil;
    }

    public function setPhotoProfil(?string $photoProfil): static
    {
        $this->photoProfil = $photoProfil;
        return $this;
    }

    public function getRole(): Role
    {
        return $this->role;
    }

    public function getDateInscription(): ?\DateTimeImmutable
    {
        return $this->dateInscription;
    }

    public function setDateInscription(\DateTimeImmutable $dateInscription): static
    {
        $this->dateInscription = $dateInscription;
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

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(\DateTimeImmutable $updatedAt): static
    {
        $this->updatedAt = $updatedAt;
        return $this;
    }
}
