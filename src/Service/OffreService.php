<?php

namespace App\Service;

use App\Entity\OffreVoyage;
use App\Enum\StatutOffre;
use App\Exception\ActionImpossibleException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Gestion des offres par l'administrateur (RG09). Le statut ne change que par publier() et archiver().
 */
final class OffreService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly FileUploader $uploader,
    ) {
    }

    /**
     * Enregistre l'offre déjà modifiée par le formulaire. Une nouvelle image remplace l'ancienne ;
     * l'ancienne n'est effacée du disque qu'après un enregistrement réussi.
     */
    public function enregistrer(OffreVoyage $offre, ?UploadedFile $nouvelleImage = null, bool $retirerImage = false): void
    {
        $ancienne = $offre->getImage();
        $envoyee = null;

        try {
            if ($nouvelleImage !== null) {
                $envoyee = $this->uploader->upload($nouvelleImage, FileUploader::OFFRES);
                $offre->setImage($envoyee);
            } elseif ($retirerImage) {
                $offre->setImage(null);
            }

            $this->em->persist($offre);
            $this->em->flush();
        } catch (\Throwable $e) {
            if ($envoyee !== null) {
                $this->uploader->supprimer($envoyee, FileUploader::OFFRES);
            }

            throw $e;
        }

        if ($ancienne !== null && $ancienne !== $offre->getImage()) {
            $this->uploader->supprimer($ancienne, FileUploader::OFFRES);
        }
    }

    /**
     * @throws ActionImpossibleException si l'offre est déjà publiée ou si son départ n'est pas dans le futur
     */
    public function publier(OffreVoyage $offre): void
    {
        if ($offre->getStatut() === StatutOffre::PUBLIEE) {
            throw new ActionImpossibleException('Cette offre est déjà publiée.');
        }
        if (!$offre->estPubliable()) {
            throw new ActionImpossibleException('Impossible de publier cette offre : sa date de départ doit être dans le futur.');
        }

        $offre->setStatut(StatutOffre::PUBLIEE);
        $this->em->flush();
    }

    /**
     * L'archivage retire l'offre du catalogue sans perdre ses réservations.
     */
    public function archiver(OffreVoyage $offre): void
    {
        if ($offre->getStatut() === StatutOffre::ARCHIVEE) {
            throw new ActionImpossibleException('Cette offre est déjà archivée.');
        }

        $offre->setStatut(StatutOffre::ARCHIVEE);
        $this->em->flush();
    }

    /**
     * @throws ActionImpossibleException si l'offre a des réservations (proposer l'archivage)
     */
    public function supprimer(OffreVoyage $offre): void
    {
        $nombre = $offre->getReservations()->count();
        if ($nombre > 0) {
            throw new ActionImpossibleException(sprintf(
                'Impossible de supprimer « %s » : elle a %d réservation%s. Archivez-la plutôt pour la retirer du catalogue.',
                $offre->getTitre(),
                $nombre,
                $nombre > 1 ? 's' : '',
            ));
        }

        $image = $offre->getImage();
        $this->em->remove($offre);
        $this->em->flush();

        $this->uploader->supprimer($image, FileUploader::OFFRES);
    }
}
