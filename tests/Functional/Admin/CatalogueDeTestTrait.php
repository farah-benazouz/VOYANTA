<?php

namespace App\Tests\Functional\Admin;

use App\Entity\Destination;
use App\Entity\OffreVoyage;
use App\Entity\Reservation;
use App\Entity\Voyageur;
use App\Enum\CategorieDestination;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Destinations, offres et images pour les tests de l'administration du catalogue.
 * Les fichiers envoyés vont dans var/test-uploads (paramètre app.dossier_uploads en test).
 */
trait CatalogueDeTestTrait
{
    /** Image PNG valide de 1 x 1 pixel. */
    private const PNG_1PX = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function dossierUploads(string $dossier): string
    {
        return static::getContainer()->getParameter('app.dossier_uploads').'/'.$dossier;
    }

    private function viderUploads(): void
    {
        (new Filesystem())->remove(static::getContainer()->getParameter('app.dossier_uploads'));
    }

    /**
     * Crée une image PNG temporaire et renvoie son chemin.
     */
    private function imagePng(): string
    {
        $chemin = tempnam(sys_get_temp_dir(), 'vy').'.png';
        file_put_contents($chemin, base64_decode(self::PNG_1PX));

        return $chemin;
    }

    /**
     * @param list<string> $images noms de fichiers créés dans le dossier des destinations
     */
    private function creerDestination(string $nom = 'Tozeur', array $images = []): Destination
    {
        $fs = new Filesystem();
        foreach ($images as $image) {
            $fs->dumpFile($this->dossierUploads('destinations').'/'.$image, base64_decode(self::PNG_1PX));
        }

        $destination = (new Destination())
            ->setNom($nom)
            ->setVille($nom)
            ->setPays('Tunisie')
            ->setCategorie(CategorieDestination::cases()[0])
            ->setImages($images);

        $this->em()->persist($destination);
        $this->em()->flush();

        return $destination;
    }

    private function creerOffre(Destination $destination, string $depart = '+30 days', string $titre = 'Oasis et chotts'): OffreVoyage
    {
        $dateDepart = new \DateTimeImmutable($depart);
        $offre = (new OffreVoyage())
            ->setTitre($titre)
            ->setType('Circuit')
            ->setDescription('Trois jours dans le sud tunisien.')
            ->setPrix('450.00')
            ->setDateDepart($dateDepart)
            ->setDateRetour($dateDepart->modify('+3 days'))
            ->setPlacesDisponibles(12)
            ->setDisponibilite(true);
        $destination->addOffre($offre);

        $this->em()->persist($offre);
        $this->em()->flush();

        return $offre;
    }

    private function creerReservation(OffreVoyage $offre, Voyageur $voyageur): Reservation
    {
        $reservation = (new Reservation())
            ->setOffreVoyage($offre)
            ->setVoyageur($voyageur)
            ->setNombreVoyageurs(2)
            ->setMontantTotal('900.00');
        $offre->addReservation($reservation);

        $this->em()->persist($reservation);
        $this->em()->flush();

        return $reservation;
    }
}
