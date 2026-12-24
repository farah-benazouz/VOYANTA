<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Enregistre les images envoyées (photos de profil, destinations, offres) sous public/uploads/<dossier>/,
 * avec un nom de fichier généré : le nom d'origine n'est jamais réutilisé.
 *
 * La taille et le type sont contrôlés par les contraintes du formulaire ; ce service refuse en plus
 * toute extension réelle (déduite du contenu) qui n'est pas JPG, PNG ou WebP.
 */
final class FileUploader
{
    public const PHOTOS = 'photos';
    public const DESTINATIONS = 'destinations';
    public const OFFRES = 'offres';

    private const DOSSIERS = [self::PHOTOS, self::DESTINATIONS, self::OFFRES];
    private const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    private readonly Filesystem $filesystem;

    public function __construct(
        #[Autowire('%app.dossier_uploads%')]
        private readonly string $dossierRacine,
    ) {
        $this->filesystem = new Filesystem();
    }

    /**
     * @return string le nom du fichier enregistré (à stocker sur l'entité)
     */
    public function upload(UploadedFile $fichier, string $dossier): string
    {
        $cible = $this->cheminDossier($dossier);

        // Extension déduite du contenu (type MIME), pas du nom fourni par le navigateur.
        $extension = $fichier->guessExtension();
        if ($extension === null || !\in_array($extension, self::EXTENSIONS, true)) {
            throw new \InvalidArgumentException('Seules les images JPG, PNG et WebP sont acceptées.');
        }

        $nom = bin2hex(random_bytes(16)).'.'.($extension === 'jpeg' ? 'jpg' : $extension);
        $fichier->move($cible, $nom);

        return $nom;
    }

    /**
     * Supprime un fichier précédemment enregistré. Sans effet si le nom est vide ou le fichier absent.
     */
    public function supprimer(?string $nom, string $dossier): void
    {
        if ($nom === null || $nom === '') {
            return;
        }

        // basename() empêche de sortir du dossier (ex. "../../.env").
        $chemin = $this->cheminDossier($dossier).'/'.basename($nom);
        if (is_file($chemin)) {
            $this->filesystem->remove($chemin);
        }
    }

    private function cheminDossier(string $dossier): string
    {
        if (!\in_array($dossier, self::DOSSIERS, true)) {
            throw new \InvalidArgumentException(sprintf('Dossier d\'envoi inconnu : "%s".', $dossier));
        }

        return rtrim($this->dossierRacine, '/\\').'/'.$dossier;
    }
}
