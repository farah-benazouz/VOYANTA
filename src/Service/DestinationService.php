<?php

namespace App\Service;

use App\Entity\Destination;
use App\Exception\ActionImpossibleException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Gestion des destinations par l'administrateur (RG09).
 *
 * Fichiers : les nouvelles images sont envoyées avant l'enregistrement ; les images retirées ne sont
 * effacées du disque qu'après un enregistrement réussi. En cas d'échec, les fichiers tout juste envoyés
 * sont effacés pour ne pas laisser d'orphelins.
 */
final class DestinationService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly FileUploader $uploader,
    ) {
    }

    /**
     * @param list<UploadedFile> $nouvellesImages
     * @param list<string>       $imagesARetirer  noms de fichiers déjà enregistrés sur la destination
     */
    public function enregistrer(Destination $destination, array $nouvellesImages = [], array $imagesARetirer = []): void
    {
        $envoyees = [];
        try {
            foreach ($nouvellesImages as $image) {
                $envoyees[] = $this->uploader->upload($image, FileUploader::DESTINATIONS);
            }

            $actuelles = $destination->getImages();
            // Seules des images réellement rattachées à la destination peuvent être retirées.
            $retirees = array_values(array_intersect($actuelles, $imagesARetirer));
            $destination->setImages([...array_values(array_diff($actuelles, $retirees)), ...$envoyees]);

            $this->em->persist($destination);
            $this->em->flush();
        } catch (\Throwable $e) {
            foreach ($envoyees as $nom) {
                $this->uploader->supprimer($nom, FileUploader::DESTINATIONS);
            }

            throw $e;
        }

        foreach ($retirees as $nom) {
            $this->uploader->supprimer($nom, FileUploader::DESTINATIONS);
        }
    }

    /**
     * @throws ActionImpossibleException si des offres sont rattachées à la destination
     */
    public function supprimer(Destination $destination): void
    {
        $nombreOffres = $destination->getOffres()->count();
        if ($nombreOffres > 0) {
            throw new ActionImpossibleException(sprintf(
                'Impossible de supprimer « %s » : %d offre%s y %s rattachée%s. Supprimez ces offres ou rattachez-les à une autre destination.',
                $destination->getNom(),
                $nombreOffres,
                $nombreOffres > 1 ? 's' : '',
                $nombreOffres > 1 ? 'sont' : 'est',
                $nombreOffres > 1 ? 's' : '',
            ));
        }

        $images = $destination->getImages();
        $this->em->remove($destination);
        $this->em->flush();

        foreach ($images as $nom) {
            $this->uploader->supprimer($nom, FileUploader::DESTINATIONS);
        }
    }
}
