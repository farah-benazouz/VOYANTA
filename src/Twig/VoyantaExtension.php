<?php

namespace App\Twig;

use App\Entity\Destination;
use App\Entity\OffreVoyage;
use Symfony\Component\Asset\Packages;
use Symfony\Component\Routing\RouterInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Fonctions Twig d'affichage, sans logique métier.
 */
final class VoyantaExtension extends AbstractExtension
{
    public const DOSSIER_DESTINATIONS = 'uploads/destinations/';
    public const DOSSIER_OFFRES = 'uploads/offres/';
    private const IMAGE_REMPLACEMENT = 'images/placeholder.svg';

    public function __construct(
        private readonly RouterInterface $router,
        private readonly Packages $packages,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('route_exists', $this->routeExiste(...)),
            new TwigFunction('image_destination', $this->imageDestination(...)),
            new TwigFunction('image_offre', $this->imageOffre(...)),
        ];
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
