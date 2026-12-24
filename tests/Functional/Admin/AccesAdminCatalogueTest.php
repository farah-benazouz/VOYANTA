<?php

namespace App\Tests\Functional\Admin;

use App\Tests\Functional\ComptesDeTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * RG09 : seul l'administrateur gère les destinations et les offres.
 */
final class AccesAdminCatalogueTest extends WebTestCase
{
    use CatalogueDeTestTrait;
    use ComptesDeTestTrait;

    /**
     * @return iterable<string, array{string}>
     */
    public static function pagesAdmin(): iterable
    {
        yield 'liste des destinations' => ['/admin/destinations'];
        yield 'nouvelle destination' => ['/admin/destinations/nouvelle'];
        yield 'liste des offres' => ['/admin/offres'];
        yield 'nouvelle offre' => ['/admin/offres/nouvelle'];
    }

    #[DataProvider('pagesAdmin')]
    public function testLeVoyageurNAPasAccesAuxPages(string $url): void
    {
        $client = static::createClient();
        $client->loginUser($this->creerVoyageur());

        $client->request('GET', $url);
        self::assertResponseStatusCodeSame(403);
    }

    #[DataProvider('pagesAdmin')]
    public function testLeVisiteurEstRenvoyeVersLaConnexion(string $url): void
    {
        $client = static::createClient();
        $client->request('GET', $url);
        self::assertResponseRedirects('/connexion');
    }

    public function testLeVoyageurNePeutNiSupprimerNiPublier(): void
    {
        $client = static::createClient();
        $client->loginUser($this->creerVoyageur());
        $destination = $this->creerDestination();
        $offre = $this->creerOffre($destination);

        foreach ([
            '/admin/destinations/'.$destination->getId().'/supprimer',
            '/admin/offres/'.$offre->getId().'/supprimer',
            '/admin/offres/'.$offre->getId().'/publier',
            '/admin/offres/'.$offre->getId().'/archiver',
        ] as $url) {
            $client->request('POST', $url);
            self::assertResponseStatusCodeSame(403, $url);
        }

        $this->em()->clear();
        self::assertNotNull($this->em()->find($destination::class, $destination->getId()));
        self::assertNotNull($this->em()->find($offre::class, $offre->getId()));
    }

    public function testLAdministrateurAccedeAuxListes(): void
    {
        $client = static::createClient();
        $client->loginUser($this->creerAdministrateur());
        $destination = $this->creerDestination();
        $this->creerOffre($destination);

        // La base de test peut contenir les données de démonstration : on filtre pour éviter la pagination.
        $client->request('GET', '/admin/destinations?q=Tozeur');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table', 'Tozeur');

        $client->request('GET', '/admin/offres?destination='.$destination->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table', 'Oasis et chotts');
    }
}
