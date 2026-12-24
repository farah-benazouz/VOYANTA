<?php

namespace App\Tests\Functional;

use App\Entity\Avis;
use App\Entity\Destination;
use App\Entity\OffreVoyage;
use App\Entity\Reservation;
use App\Enum\CategorieDestination;
use App\Enum\StatutOffre;
use App\Enum\StatutReservation;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Espace public : destinations, catalogue des offres, recherche et filtres (cahier 4.4).
 *
 * La base de test peut contenir les données de démonstration : les tests utilisent un pays,
 * des noms et des montants qui n'y figurent pas.
 */
final class CatalogueTest extends WebTestCase
{
    use ComptesDeTestTrait;

    private const PAYS = 'Pays-Test';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testListeDesDestinationsEtFicheSansConnexion(): void
    {
        $destination = $this->destination('Zarzis', 'Zarzis');
        $destination->setDescription('Plages et oliviers.')->setLocalisation('33.50, 11.11')->setNoteMoyenne(4.5);
        $this->offre($destination, 'Séjour à Zarzis');
        $this->offre($destination, 'Zarzis brouillon', statut: StatutOffre::BROUILLON);
        $this->em()->flush();

        $this->client->request('GET', '/destinations');
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/destinations/'.$destination->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Zarzis');
        self::assertSelectorTextContains('body', 'Plages et oliviers.');
        self::assertSelectorTextContains('body', '33.50, 11.11');
        self::assertSelectorTextContains('body', '4,5 / 5');
        self::assertSelectorTextContains('body', 'Séjour à Zarzis');
        self::assertSelectorTextNotContains('body', 'Zarzis brouillon');
    }

    public function testFicheOffreSansConnexion(): void
    {
        $offre = $this->offre($this->destination('Zarzis', 'Zarzis'), 'Séjour à Zarzis', prix: '640.00', places: 3, depart: '+30 days', nuits: 4);
        $this->avis($offre, 'Superbe séjour, très bien organisé.', approuve: true);
        $this->avis($offre, 'Avis encore en attente de modération.', approuve: false);

        $this->client->request('GET', '/offres/'.$offre->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Séjour à Zarzis');
        self::assertSelectorTextContains('aside', '640,00');
        self::assertSelectorTextContains('aside', '5 jours, 4 nuits');
        self::assertSelectorTextContains('aside', 'Places restantes 3');
        self::assertSelectorTextContains('aside', (new \DateTimeImmutable('+30 days'))->format('d/m/Y'));
        self::assertSelectorTextContains('#titre-avis', '(1)');
        self::assertSelectorTextContains('body', 'Superbe séjour, très bien organisé.');
        self::assertSelectorTextNotContains('body', 'Avis encore en attente de modération.');
        self::assertSelectorExists('a[href="/offres/'.$offre->getId().'/reserver"]');
    }

    /**
     * @return iterable<string, array{StatutOffre, bool, int, string}>
     */
    public static function offresInvisibles(): iterable
    {
        yield 'brouillon' => [StatutOffre::BROUILLON, true, 10, '+30 days'];
        yield 'archivée' => [StatutOffre::ARCHIVEE, true, 10, '+30 days'];
        yield 'indisponible' => [StatutOffre::PUBLIEE, false, 10, '+30 days'];
        yield 'complète' => [StatutOffre::PUBLIEE, true, 0, '+30 days'];
        yield 'départ passé' => [StatutOffre::PUBLIEE, true, 10, '-1 day'];
        yield 'départ aujourd\'hui' => [StatutOffre::PUBLIEE, true, 10, 'today'];
    }

    #[DataProvider('offresInvisibles')]
    public function testOffreNonVisibleRenvoie404EtNEstPasListee(StatutOffre $statut, bool $disponible, int $places, string $depart): void
    {
        $offre = $this->offre($this->destination('Zarzis', 'Zarzis'), 'Offre cachée', statut: $statut, places: $places, depart: $depart);
        $offre->setDisponibilite($disponible);
        $this->em()->flush();

        $this->client->request('GET', '/offres/'.$offre->getId());
        self::assertResponseStatusCodeSame(404);

        $this->client->loginUser($this->creerVoyageur());
        $this->client->request('GET', '/offres/'.$offre->getId().'/reserver');
        self::assertResponseStatusCodeSame(404, 'Même un voyageur connecté ne doit pas atteindre une offre invisible.');

        $this->client->request('GET', '/offres?pays='.self::PAYS);
        self::assertSelectorTextNotContains('body', 'Offre cachée');
    }

    public function testBrouillonInaccessibleAuVoyageurConnecte(): void
    {
        $offre = $this->offre($this->destination('Zarzis', 'Zarzis'), 'Offre cachée', statut: StatutOffre::BROUILLON);
        $this->client->loginUser($this->creerVoyageur());

        $this->client->request('GET', '/offres/'.$offre->getId());
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/offres/'.$offre->getId().'/reserver');
        self::assertResponseStatusCodeSame(404);
    }

    public function testFiltreDestinationSurLeNomOuLaVille(): void
    {
        $this->offre($this->destination('Île Test-Alpha', 'Villetest-Beta'), 'Offre Alpha');
        $this->offre($this->destination('Zarzis', 'Zarzis'), 'Offre Zarzis');

        $this->rechercher(['destination' => 'test-alpha']);
        $this->assertTitres(['Offre Alpha']);

        $this->rechercher(['destination' => 'villetest']);
        $this->assertTitres(['Offre Alpha']);
    }

    public function testFiltrePays(): void
    {
        $this->offre($this->destination('Zarzis', 'Zarzis'), 'Offre du pays test');

        $this->rechercher(['pays' => self::PAYS]);
        $this->assertTitres(['Offre du pays test']);
        self::assertSelectorExists('select[name="pays"] option[value="'.self::PAYS.'"][selected]');
    }

    public function testFiltrePrixMinimum(): void
    {
        $destination = $this->destination('Zarzis', 'Zarzis');
        $this->offre($destination, 'Offre très chère', prix: '9500.00');
        $this->offre($destination, 'Offre chère', prix: '9000.00');
        $this->offre($destination, 'Offre moins chère', prix: '8999.99');

        $this->rechercher(['prix_min' => '9000']);
        $this->assertTitres(['Offre chère', 'Offre très chère'], ordonne: false);
    }

    public function testFiltrePrixMaximum(): void
    {
        $destination = $this->destination('Zarzis', 'Zarzis');
        $this->offre($destination, 'Offre à 10', prix: '10.00');
        $this->offre($destination, 'Offre à 20', prix: '20.00');
        $this->offre($destination, 'Offre à 21', prix: '21.00');

        $this->rechercher(['prix_max' => '20']);
        $this->assertTitres(['Offre à 10', 'Offre à 20'], ordonne: false);
    }

    public function testFiltreDateDeDepart(): void
    {
        $destination = $this->destination('Zarzis', 'Zarzis');
        $this->offre($destination, 'Départ lointain', depart: '+1000 days');
        $this->offre($destination, 'Départ proche', depart: '+999 days');

        $this->rechercher(['depart_du' => (new \DateTimeImmutable('+1000 days'))->format('Y-m-d')]);
        $this->assertTitres(['Départ lointain']);
    }

    public function testFiltreDateDeRetour(): void
    {
        $destination = $this->destination('Zarzis', 'Zarzis');
        $this->offre($destination, 'Retour rapide', depart: '+2 days', nuits: 2);
        $this->offre($destination, 'Retour tardif', depart: '+2 days', nuits: 5);

        $this->rechercher(['retour_au' => (new \DateTimeImmutable('+4 days'))->format('Y-m-d')]);
        $this->assertTitres(['Retour rapide']);
    }

    public function testFiltresCombines(): void
    {
        $alpha = $this->destination('Île Test-Alpha', 'Villetest-Beta');
        $zarzis = $this->destination('Zarzis', 'Zarzis');
        $this->offre($alpha, 'Bonne offre', prix: '300.00', depart: '+40 days');
        $this->offre($alpha, 'Trop chère', prix: '900.00', depart: '+40 days');
        $this->offre($alpha, 'Trop tôt', prix: '300.00', depart: '+5 days');
        $this->offre($zarzis, 'Autre destination', prix: '300.00', depart: '+40 days');

        $parametres = [
            'destination' => 'test-alpha',
            'pays' => self::PAYS,
            'prix_min' => '100',
            'prix_max' => '500',
            'depart_du' => (new \DateTimeImmutable('+30 days'))->format('Y-m-d'),
            'retour_au' => (new \DateTimeImmutable('+60 days'))->format('Y-m-d'),
        ];
        $this->rechercher($parametres);
        $this->assertTitres(['Bonne offre']);

        // Les critères restent dans le formulaire.
        self::assertInputValueSame('destination', 'test-alpha');
        self::assertInputValueSame('prix_max', '500');
        self::assertInputValueSame('depart_du', $parametres['depart_du']);
    }

    public function testTriParPrixCroissantEtDecroissant(): void
    {
        $destination = $this->destination('Zarzis', 'Zarzis');
        $this->offre($destination, 'Moyenne', prix: '500.00', depart: '+10 days');
        $this->offre($destination, 'Économique', prix: '150.00', depart: '+20 days');
        $this->offre($destination, 'Premium', prix: '1200.00', depart: '+30 days');

        $this->rechercher(['pays' => self::PAYS, 'tri' => 'prix_asc']);
        $this->assertTitres(['Économique', 'Moyenne', 'Premium']);

        $this->rechercher(['pays' => self::PAYS, 'tri' => 'prix_desc']);
        $this->assertTitres(['Premium', 'Moyenne', 'Économique']);

        // Sans tri : date de départ la plus proche d'abord.
        $this->rechercher(['pays' => self::PAYS]);
        $this->assertTitres(['Moyenne', 'Économique', 'Premium']);
    }

    public function testPageSansResultat(): void
    {
        $this->rechercher(['destination' => 'Destination introuvable']);

        self::assertSelectorNotExists('.card-title');
        self::assertSelectorTextContains('.vy-etat-vide', 'Aucune offre ne correspond à votre recherche');
        self::assertSelectorExists('.vy-etat-vide a[href="/offres"]');
    }

    public function testFiltreInvalideAfficheUneErreurSansPlanter(): void
    {
        $this->rechercher(['prix_min' => 'abc', 'prix_max' => '-5', 'tri' => 'inconnu']);

        self::assertSelectorTextContains('form', 'Certains filtres ne sont pas valides');
        self::assertSelectorTextContains('form', 'Le prix minimum doit être un nombre.');
    }

    public function testPrixMaximumInferieurAuMinimumRefuse(): void
    {
        $this->rechercher(['prix_min' => '500', 'prix_max' => '100']);

        self::assertSelectorTextContains('form', 'Le prix maximum doit être supérieur ou égal au prix minimum.');
    }

    public function testLaPaginationConserveLesFiltres(): void
    {
        $destination = $this->destination('Zarzis', 'Zarzis');
        for ($i = 1; $i <= 13; ++$i) {
            $this->offre($destination, sprintf('Offre %02d', $i), prix: (string) (100 + $i).'.00', flush: false);
        }
        $this->em()->flush();

        $this->rechercher(['pays' => self::PAYS, 'tri' => 'prix_desc']);
        self::assertCount(12, $this->client->getCrawler()->filter('.card-title'));
        $lien = $this->client->getCrawler()->filter('.pagination a[aria-label="Page suivante"]')->attr('href');
        parse_str((string) parse_url((string) $lien, \PHP_URL_QUERY), $parametres);
        self::assertSame(['pays' => self::PAYS, 'tri' => 'prix_desc', 'page' => '2'], $parametres);

        $this->client->request('GET', $lien);
        $this->assertTitres(['Offre 01']);
    }

    public function testPasDeRequeteNPlusUnSurLeCatalogue(): void
    {
        $destinations = [$this->destination('Zarzis', 'Zarzis'), $this->destination('Île Test-Alpha', 'Villetest-Beta')];
        for ($i = 1; $i <= 10; ++$i) {
            $this->offre($destinations[$i % 2], 'Offre '.$i, flush: false);
        }
        $this->em()->flush();
        $this->em()->clear();

        $this->client->enableProfiler();
        $this->rechercher(['pays' => self::PAYS]);
        self::assertCount(10, $this->client->getCrawler()->filter('.card-title'));

        // Le collecteur contient aussi les insertions de la préparation : seules les lectures sont comptées.
        // Attendu : pays du filtre, comptage de la pagination, offres avec leur destination.
        $lectures = array_filter(
            $this->client->getProfile()->getCollector('db')->getQueries()['default'],
            static fn (array $requete): bool => str_starts_with($requete['sql'], 'SELECT'),
        );
        self::assertCount(3, $lectures, sprintf('%d lectures pour 10 offres : chargement N+1 probable.', \count($lectures)));
    }

    public function testLeVisiteurQuiReserveEstRamenéALOffreApresConnexion(): void
    {
        $offre = $this->offre($this->destination('Zarzis', 'Zarzis'), 'Séjour à Zarzis');
        $this->creerVoyageur('reserve@voyanta.test');

        $crawler = $this->client->request('GET', '/offres/'.$offre->getId());
        $this->client->click($crawler->selectLink('Réserver')->link());
        self::assertResponseRedirects('/connexion');

        $this->client->followRedirect();
        $this->seConnecter($this->client, 'reserve@voyanta.test');
        self::assertResponseRedirects('/offres/'.$offre->getId().'/reserver');

        $this->client->followRedirect();
        self::assertResponseRedirects('/offres/'.$offre->getId());
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Séjour à Zarzis');
    }

    public function testLAdministrateurNePeutPasReserver(): void
    {
        $offre = $this->offre($this->destination('Zarzis', 'Zarzis'), 'Séjour à Zarzis');
        $this->client->loginUser($this->creerAdministrateur());

        $this->client->request('GET', '/offres/'.$offre->getId());
        self::assertSelectorTextContains('aside', 'réservée aux comptes voyageurs');
        $this->client->request('GET', '/offres/'.$offre->getId().'/reserver');
        self::assertResponseStatusCodeSame(403);
    }

    /**
     * @param array<string, string> $parametres
     */
    private function rechercher(array $parametres): void
    {
        $this->client->request('GET', '/offres?'.http_build_query($parametres));
        self::assertResponseIsSuccessful();
    }

    /**
     * @param list<string> $attendus
     */
    private function assertTitres(array $attendus, bool $ordonne = true): void
    {
        $titres = $this->client->getCrawler()->filter('.card-title')->each(static fn ($noeud): string => trim($noeud->text()));
        if (!$ordonne) {
            sort($titres);
            sort($attendus);
        }
        self::assertSame($attendus, $titres);
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function destination(string $nom, string $ville): Destination
    {
        $destination = (new Destination())
            ->setNom($nom)
            ->setVille($ville)
            ->setPays(self::PAYS)
            ->setCategorie(CategorieDestination::cases()[0]);
        $this->em()->persist($destination);
        $this->em()->flush();

        return $destination;
    }

    private function offre(
        Destination $destination,
        string $titre,
        string $prix = '450.00',
        int $places = 10,
        string $depart = '+30 days',
        int $nuits = 3,
        StatutOffre $statut = StatutOffre::PUBLIEE,
        bool $flush = true,
    ): OffreVoyage {
        $dateDepart = (new \DateTimeImmutable($depart))->setTime(0, 0);
        $offre = (new OffreVoyage())
            ->setTitre($titre)
            ->setType('Séjour')
            ->setDescription('Description de test.')
            ->setPrix($prix)
            ->setDateDepart($dateDepart)
            ->setDateRetour($dateDepart->modify(sprintf('+%d days', $nuits)))
            ->setPlacesDisponibles($places)
            ->setDisponibilite(true)
            ->setStatut($statut);
        $destination->addOffre($offre);
        $this->em()->persist($offre);
        if ($flush) {
            $this->em()->flush();
        }

        return $offre;
    }

    private function avis(OffreVoyage $offre, string $commentaire, bool $approuve): void
    {
        static $numero = 0;
        $voyageur = $this->creerVoyageur(sprintf('avis%d@voyanta.test', ++$numero));
        $reservation = (new Reservation())
            ->setOffreVoyage($offre)
            ->setVoyageur($voyageur)
            ->setNombreVoyageurs(1)
            ->setMontantTotal((string) $offre->getPrix())
            ->setStatut(StatutReservation::CONFIRMEE);
        $offre->addReservation($reservation);
        $avis = (new Avis())->setNote(5)->setCommentaire($commentaire)->setApprouve($approuve);
        $reservation->setAvis($avis);
        $this->em()->persist($reservation);
        $this->em()->persist($avis);
        $this->em()->flush();
    }
}
