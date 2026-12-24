<?php

namespace App\Service;

use App\Entity\Administrateur;
use App\Entity\Utilisateur;
use App\Entity\Voyageur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Création et mise à jour des comptes. Les mots de passe sont toujours hachés par Symfony.
 */
final class CompteService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly FileUploader $uploader,
    ) {
    }

    /**
     * L'inscription publique crée toujours un Voyageur : le rôle est fixé par la classe.
     */
    public function inscrire(Voyageur $voyageur, string $motDePasseEnClair): void
    {
        $voyageur->setMotDePasse($this->hasher->hashPassword($voyageur, $motDePasseEnClair));
        $this->em->persist($voyageur);
        $this->em->flush();
    }

    public function creerAdministrateur(Administrateur $administrateur, string $motDePasseEnClair): void
    {
        $administrateur->setMotDePasse($this->hasher->hashPassword($administrateur, $motDePasseEnClair));
        $this->em->persist($administrateur);
        $this->em->flush();
    }

    /**
     * Enregistre le profil déjà modifié par le formulaire, et remplace la photo si une nouvelle est fournie.
     */
    public function mettreAJourProfil(Utilisateur $utilisateur, ?UploadedFile $photo): void
    {
        $anciennePhoto = null;
        if ($photo !== null) {
            $anciennePhoto = $utilisateur->getPhotoProfil();
            $utilisateur->setPhotoProfil($this->uploader->upload($photo, FileUploader::PHOTOS));
        }

        $this->em->flush();

        // L'ancienne photo n'est supprimée qu'une fois la nouvelle enregistrée en base.
        if ($anciennePhoto !== null) {
            $this->uploader->supprimer($anciennePhoto, FileUploader::PHOTOS);
        }
    }

    public function changerMotDePasse(Utilisateur $utilisateur, string $nouveauMotDePasse): void
    {
        $utilisateur->setMotDePasse($this->hasher->hashPassword($utilisateur, $nouveauMotDePasse));
        $this->em->flush();
    }
}
