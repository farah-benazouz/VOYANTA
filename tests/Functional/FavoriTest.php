<?php

namespace App\Tests\Functional;

use App\Entity\Favori;
use App\Entity\OffreVoyage;
use App\Entity\Voyageur;
use App\Enum\StatutOffre;
use App\Service\FavoriService;
use App\Tests\Integration\ReservationDeTestTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Favoris (cahier 4.7, RG10).
 */
final class FavoriTest extends WebTestCase
{
    use ComptesDeTestTrait;
    use ReservationDeTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testAjoutDepuisLaCarteSansJavaScriptPuisRetourSurLaPage(): void
    {
        $voyageur = $this->creerVoyageur();
        $offre = $this->offrePubliee(titre: 'Offre coup de cœur');
        $this->client->loginUser($voyageur);

        $crawler = $this->client->request('GET', '/offres?pays=Pays+de+test');
        $form = $crawler->filter('form[action="/voyageur/favoris/'.$offre->getId().'/ajouter"]')->form();
        $this->client->submit($form);

        self::assertResponseRedirects('/offres?pays=Pays+de+test');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'est dans vos favoris');
        self::assertSelectorExists('form[action="/voyageur/favoris/'.$offre->getId().'/retirer"] button[aria-pressed="true"]');
        self::assertSame(1, $this->nombreDeFavoris($voyageur, $offre));

        $this->client->request('GET', '/voyageur/favoris');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.card-title', 'Offre coup de cœur');
    }

    public function testDoubleClicNeCreePasDeDoublonNiDErreur(): void
    {
        $voyageur = $this->creerVoyageur();
        $offre = $this->offrePubliee();
        $this->client->loginUser($voyageur);

        // Les deux envois partent du même état de page (bouton « ajouter »), comme lors d'un double clic.
        $form = $this->client->request('GET', '/offres/'.$offre->getId())
            ->filter('form[action="/voyageur/favoris/'.$offre->getId().'/ajouter"]')->form();
        $this->client->submit($form);
        self::assertResponseRedirects();
        $this->client->submit($form);
        self::assertResponseRedirects('/offres/'.$offre->getId(), null, 'Pas d\'erreur 500 au second envoi.');

        self::assertSame(1, $this->nombreDeFavoris($voyageur, $offre));
    }

    public function testLaContrainteUniqueDeLaBaseEstGereeParLeService(): void
    {
        $voyageur = $this->creerVoyageur();
        $offre = $this->offrePubliee();
        $service = static::getContainer()->get(FavoriService::class);

        self::assertTrue($service->ajouter($voyageur, $offre));
        self::assertFalse($service->ajouter($voyageur, $offre), 'Le doublon est refusé par la base, sans exception.');

        // L'EntityManager reste utilisable après la violation de contrainte.
        self::assertSame(1, $this->nombreDeFavoris($voyageur, $offre));
    }

    public function testRetrait(): void
    {
        $voyageur = $this->creerVoyageur();
        $offre = $this->offrePubliee();
        static::getContainer()->get(FavoriService::class)->ajouter($voyageur, $offre);
        $this->client->loginUser($voyageur);

        $crawler = $this->client->request('GET', '/voyageur/favoris');
        $this->client->submit($crawler->selectButton('Retirer')->form());
        self::assertResponseRedirects('/voyageur/favoris');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.vy-etat-vide', 'Aucun favori');
        self::assertSame(0, $this->nombreDeFavoris($voyageur, $offre));

        // Second retrait (double clic) : sans effet ni erreur.
        $this->client->request('POST', '/voyageur/favoris/'.$offre->getId().'/retirer', ['_token' => $this->jeton($offre)]);
        self::assertResponseRedirects('/voyageur/favoris');
    }

    public function testIsolationEntreDeuxVoyageurs(): void
    {
        $nadia = $this->creerVoyageur('nadia@voyanta.test', 'Nadia');
        $karim = $this->creerVoyageur('karim@voyanta.test', 'Karim');
        $offreNadia = $this->offrePubliee(titre: 'Choix de Nadia');
        $offreCommune = $this->offrePubliee(titre: 'Choix commun');
        $service = static::getContainer()->get(FavoriService::class);
        $service->ajouter($nadia, $offreNadia);
        $service->ajouter($nadia, $offreCommune);
        $service->ajouter($karim, $offreCommune);

        $this->client->loginUser($karim);
        $this->client->request('GET', '/voyageur/favoris');
        self::assertSelectorTextContains('body', 'Choix commun');
        self::assertSelectorTextNotContains('body', 'Choix de Nadia');

        // Le cœur de Karim sur l'offre de Nadia est vide.
        $this->client->request('GET', '/offres/'.$offreNadia->getId());
        self::assertSelectorExists('form[action="/voyageur/favoris/'.$offreNadia->getId().'/ajouter"]');

        // Karim retire « Choix commun » : seul son favori disparaît.
        $this->client->request('POST', '/voyageur/favoris/'.$offreCommune->getId().'/retirer', ['_token' => $this->jeton($offreCommune)]);
        self::assertSame(0, $this->nombreDeFavoris($karim, $offreCommune));
        self::assertSame(1, $this->nombreDeFavoris($nadia, $offreCommune));
        self::assertSame(1, $this->nombreDeFavoris($nadia, $offreNadia));
    }

    public function testOffreDevenueIndisponibleResteVisible(): void
    {
        $voyageur = $this->creerVoyageur();
        $offre = $this->offrePubliee(titre: 'Offre archivée');
        static::getContainer()->get(FavoriService::class)->ajouter($voyageur, $offre);
        $this->em()->find(OffreVoyage::class, $offre->getId())->setStatut(StatutOffre::ARCHIVEE);
        $this->em()->flush();
        $this->client->loginUser($voyageur);

        $this->client->request('GET', '/voyageur/favoris');
        self::assertSelectorTextContains('.card', 'Offre archivée');
        self::assertSelectorTextContains('.card .badge', 'Indisponible');
        self::assertSelectorNotExists('.card-title a', 'Pas de lien vers une page qui renverrait une 404.');
    }

    public function testLeVisiteurEstEnvoyeALaConnexionPuisRameneALOffre(): void
    {
        $offre = $this->offrePubliee();
        $this->creerVoyageur('coeur@voyanta.test');

        $crawler = $this->client->request('GET', '/offres/'.$offre->getId());
        $this->client->click($crawler->filter('a.vy-favori')->link());
        self::assertResponseRedirects('/connexion');

        $this->client->followRedirect();
        $this->seConnecter($this->client, 'coeur@voyanta.test');
        self::assertResponseRedirects('/voyageur/favoris/'.$offre->getId().'/ajouter');
        $this->client->followRedirect();
        self::assertResponseRedirects('/offres/'.$offre->getId());

        // Un envoi en POST sans session (cookies effacés) est aussi renvoyé vers la connexion.
        $this->client->getCookieJar()->clear();
        $this->client->request('POST', '/voyageur/favoris/'.$offre->getId().'/ajouter');
        self::assertResponseRedirects('/connexion');
    }

    public function testLAdministrateurNeVoitPasLeBouton(): void
    {
        $offre = $this->offrePubliee();
        $this->client->loginUser($this->creerAdministrateur());

        $this->client->request('GET', '/offres/'.$offre->getId());
        self::assertSelectorNotExists('.vy-favori');
        $this->client->request('GET', '/offres?pays=Pays+de+test');
        self::assertSelectorNotExists('.vy-favori');

        $this->client->request('POST', '/voyageur/favoris/'.$offre->getId().'/ajouter');
        self::assertResponseStatusCodeSame(403);
    }

    public function testUneSeuleRequetePourLesFavorisDUneListe(): void
    {
        $voyageur = $this->creerVoyageur();
        $service = static::getContainer()->get(FavoriService::class);
        for ($i = 1; $i <= 6; ++$i) {
            $offre = $this->offrePubliee(titre: 'Offre '.$i);
            if ($i % 2 === 0) {
                $service->ajouter($voyageur, $offre);
            }
        }
        $this->client->loginUser($voyageur);

        $this->client->enableProfiler();
        $crawler = $this->client->request('GET', '/offres?pays=Pays+de+test');
        self::assertCount(6, $crawler->filter('.vy-favori'));
        self::assertCount(3, $crawler->filter('.vy-favori.actif'));

        $requetesFavori = array_filter(
            $this->client->getProfile()->getCollector('db')->getQueries()['default'],
            static fn (array $q): bool => str_starts_with($q['sql'], 'SELECT') && str_contains($q['sql'], 'FROM favori'),
        );
        self::assertCount(1, $requetesFavori);
    }

    public function testJetonInvalideRefuse(): void
    {
        $voyageur = $this->creerVoyageur();
        $offre = $this->offrePubliee();
        $this->client->loginUser($voyageur);

        $this->client->request('POST', '/voyageur/favoris/'.$offre->getId().'/ajouter', ['_token' => 'faux']);
        self::assertSame(0, $this->nombreDeFavoris($voyageur, $offre));
    }

    private function nombreDeFavoris(Voyageur $voyageur, OffreVoyage $offre): int
    {
        return $this->em()->getRepository(Favori::class)->count(['voyageur' => $voyageur->getId(), 'offreVoyage' => $offre->getId()]);
    }

    private function jeton(OffreVoyage $offre): string
    {
        return (string) $this->client->request('GET', '/offres/'.$offre->getId())
            ->filter('form.vy-favori-form input[name="_token"]')->attr('value');
    }
}
