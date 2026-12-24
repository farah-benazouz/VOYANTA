<?php

namespace App\Twig;

use App\Entity\Destination;
use App\Entity\OffreVoyage;
use App\Entity\Utilisateur;
use App\Entity\Voyageur;
use App\Offre\TypeOffre;
use App\Service\FavoriService;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Asset\Packages;
use Symfony\Component\Routing\RouterInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Fonctions Twig d'affichage, sans logique métier (les données viennent des services).
 */
final class VoyantaExtension extends AbstractExtension
{
    public const DOSSIER_DESTINATIONS = 'uploads/destinations/';
    public const DOSSIER_OFFRES = 'uploads/offres/';
    public const DOSSIER_PHOTOS = 'uploads/photos/';
    private const IMAGE_REMPLACEMENT = 'images/placeholder.svg';
    private const AVATAR_REMPLACEMENT = 'images/avatar.svg';

    public function __construct(
        private readonly RouterInterface $router,
        private readonly Packages $packages,
        private readonly Security $security,
        private readonly FavoriService $favoris,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('route_exists', $this->routeExiste(...)),
            new TwigFunction('image_destination', $this->imageDestination(...)),
            new TwigFunction('image_offre', $this->imageOffre(...)),
            new TwigFunction('image_profil', $this->imageProfil(...)),
            new TwigFunction('est_favori', $this->estFavori(...)),
            new TwigFunction('type_offre_icone', TypeOffre::icone(...)),
            new TwigFunction('type_offre_est_pack', TypeOffre::estPack(...)),
            new TwigFunction('type_offre_presentation', TypeOffre::presentation(...)),
        ];
    }

    /**
     * L'offre est-elle dans les favoris du voyageur connecté ? Une seule requête par page.
     */
    public function estFavori(OffreVoyage $offre): bool
    {
        $utilisateur = $this->security->getUser();

        return $utilisateur instanceof Voyageur && isset($this->favoris->idsOffres($utilisateur)[$offre->getId()]);
    }

    public function imageProfil(?Utilisateur $utilisateur): string
    {
        $photo = $utilisateur?->getPhotoProfil();

        return $this->packages->getUrl($photo !== null ? self::DOSSIER_PHOTOS.$photo : self::AVATAR_REMPLACEMENT);
    }

    /**
     * Permet d'afficher un lien vers un module pas encore développé sans faire échouer la page.
     */
    public function routeExiste(string $nom): bool
    {
        return $this->router->getRouteCollection()->get($nom) !== null;
    }

    public function imageDestination(?Destination $destination): string
    {
        $image = $destination?->getImagePrincipale();

        return $this->packages->getUrl($image !== null ? self::DOSSIER_DESTINATIONS.$image : self::IMAGE_REMPLACEMENT);
    }

    /**
     * Image de l'offre, sinon image principale de sa destination, sinon image de remplacement.
     */
    public function imageOffre(OffreVoyage $offre): string
    {
        if ($offre->getImage() !== null) {
            return $this->packages->getUrl(self::DOSSIER_OFFRES.$offre->getImage());
        }

        return $this->imageDestination($offre->getDestination());
    }
}
