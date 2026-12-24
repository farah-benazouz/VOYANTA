<?php

namespace App\Tests\Functional;

use App\Entity\Destination;
use App\Entity\OffreVoyage;
use App\Entity\Reservation;
use App\Enum\CategorieDestination;
use App\Enum\StatutOffre;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Packs d'offres : filtre du catalogue, section « Nos packs » de l'accueil, badges et nombre de voyageurs proposé.
 *
 * La base de test peut contenir les données de démonstration : les tests du catalogue filtrent sur un pays
 * qui n'y figure pas, et ceux de l'accueil archivent d'abord les offres existantes (annulé en fin de test).
 */
final class PacksTest extends WebTestCase
{
    use ComptesDeTestTrait;

    private const PAYS = 'Pays-Packs';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testFiltrePackSeul(): void
    {
        $destination = $this->destination('Zarzis');
        $this->offre($destination, 'Lune de miel', 'Voyage de noces');
        $this->offre($destination, 'Vacances en tribu', 'Famille');
        $this->offre($destination, 'Simple séjour', 'Séjour');

        $this->client->request('GET', '/offres', ['pays' => self::PAYS, 'pack' => 'voyage-de-noces']);

        self::assertResponseIsSuccessful();
        $this->assertTitres(['Lune de miel']);
        self::assertSelectorExists('select[name="pack"] option[value="voyage-de-noces"][selected]');
    }

    public function testFiltrePackCombineAvecLesAutresFiltres(): void
    {
        $zarzis = $this->destination('Zarzis');
        $tozeur = $this->destination('Tozeur');
        $this->offre($zarzis, 'Famille abordable', 'Famille', prix: '400.00');
        $this->offre($zarzis, 'Famille trop chère', 'Famille', prix: '1500.00');
        $this->offre($tozeur, 'Famille ailleurs', 'Famille', prix: '400.00');
        $this->offre($zarzis, 'Aventure abordable', 'Aventure', prix: '400.00');

        $this->client->request('GET', '/offres', ['pays' => self::PAYS, 'destination' => 'Zarzis', 'prix_max' => '800', 'pack' => 'famille']);

        $this->assertTitres(['Famille abordable']);
    }

    public function testLaPaginationConserveLePack(): void
    {
        $destination = $this->destination('Zarzis');
        for ($i = 1; $i <= 13; ++$i) {
            $this->offre($destination, sprintf('Offre VIP %02d', $i), 'VIP', depart: sprintf('+%d days', 20 + $i), flush: false);
        }
        $this->offre($destination, 'Hors pack', 'Séjour');

        $this->client->request('GET', '/offres', ['pays' => self::PAYS, 'pack' => 'vip']);
        self::assertCount(12, $this->client->getCrawler()->filter('.card-title'));

        $lien = (string) $this->client->getCrawler()->filter('.pagination a[aria-label="Page suivante"]')->attr('href');
        parse_str((string) parse_url($lien, \PHP_URL_QUERY), $parametres);
        self::assertSame(['pays' => self::PAYS, 'pack' => 'vip', 'page' => '2'], $parametres);

        $this->client->request('GET', $lien);
        $this->assertTitres(['Offre VIP 13']);
    }

    public function testPackInconnuIgnoreSansErreur(): void
    {
        $destination = $this->destination('Zarzis');
        $this->offre($destination, 'Lune de miel', 'Voyage de noces');
        $this->offre($destination, 'Simple séjour', 'Séjour');

        // Clé inconnue, type classique (pas un pack) et valeur en tableau : les autres filtres s'appliquent.
        foreach (['pack-inexistant', 'sejour'] as $pack) {
            $this->client->request('GET', '/offres', ['pays' => self::PAYS, 'pack' => $pack]);
            self::assertResponseIsSuccessful();
            self::assertSelectorNotExists('.alert-danger');
            $this->assertTitres(['Lune de miel', 'Simple séjour']);
        }

        $this->client->request('GET', '/offres?pays='.self::PAYS.'&pack[]=vip');
        self::assertResponseIsSuccessful();
        $this->assertTitres(['Lune de miel', 'Simple séjour']);
    }

    public function testAccueilAfficheLesNombresDesPacksEnUneSeuleRequete(): void
    {
        $this->archiverLesOffresExistantes();
        $destination = $this->destination('Zarzis');
        $this->offre($destination, 'VIP 1', 'VIP');
        $this->offre($destination, 'VIP 2', 'VIP');
        $this->offre($destination, 'VIP brouillon', 'VIP', statut: StatutOffre::BROUILLON);
        $this->offre($destination, 'VIP complet', 'VIP', places: 0);
        $this->offre($destination, 'Famille 1', 'Famille');
        $this->offre($destination, 'Noces passé', 'Voyage de noces', depart: '-3 days');
        $this->offre($destination, 'Séjour', 'Séjour');

        $this->client->enableProfiler();
        $crawler = $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        $cartes = $crawler->filter('.vy-carte-pack');
        self::assertCount(2, $cartes, 'Seuls les packs avec une offre réservable sont affichés.');
        self::assertStringContainsString('2 offres réservables', $crawler->filter('a[href="/offres?pack=vip"]')->closest('.vy-carte-pack')->text());
        self::assertStringContainsString('1 offre réservable', $crawler->filter('a[href="/offres?pack=famille"]')->closest('.vy-carte-pack')->text());
        self::assertSelectorNotExists('a[href="/offres?pack=voyage-de-noces"]');

        $comptages = array_filter(
            $this->client->getProfile()->getCollector('db')->getQueries()['default'],
            static fn (array $requete): bool => str_contains($requete['sql'], 'GROUP BY'),
        );
        self::assertCount(1, $comptages, 'Tous les nombres de packs viennent d\'une seule requête.');
    }

    public function testAccueilSansOffreReservableMasqueLaSection(): void
    {
        $this->archiverLesOffresExistantes();

        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('#titre-packs');
    }

    public function testBadgesDuPackEtDuDepartProche(): void
    {
        $destination = $this->destination('Zarzis');
        $proche = $this->offre($destination, 'Départ à 14 jours', 'Réveillon', depart: '+14 days');
        $lointaine = $this->offre($destination, 'Départ à 15 jours', 'Réveillon', depart: '+15 days');

        $this->client->request('GET', '/offres/'.$proche->getId());
        self::assertSelectorTextContains('.vy-badge-pack', 'Réveillon');
        self::assertSelectorExists('.vy-badge-pack svg');
        self::assertSelectorTextContains('.vy-badge-depart', 'Départ proche');

        $this->client->request('GET', '/offres/'.$lointaine->getId());
        self::assertSelectorExists('.vy-badge-pack');
        self::assertSelectorNotExists('.vy-badge-depart');

        $crawler = $this->client->request('GET', '/offres', ['pays' => self::PAYS]);
        self::assertCount(1, $crawler->filter('.vy-carte .vy-badge-depart'));
    }

    public function testVoyageDeNocesProposeDeuxVoyageursSiLesPlacesLePermettent(): void
    {
        $destination = $this->destination('Zarzis');
        $noces = $this->offre($destination, 'Lune de miel', 'Voyage de noces', places: 6);
        $nocesUnePlace = $this->offre($destination, 'Dernière place', 'Voyage de noces', places: 1);
        $sejour = $this->offre($destination, 'Simple séjour', 'Séjour', places: 6);
        $this->client->loginUser($this->creerVoyageur('noces@voyanta.test'));

        $this->client->request('GET', '/offres/'.$noces->getId());
        self::assertInputValueSame('reservation[nombreVoyageurs]', '2');

        $this->client->request('GET', '/offres/'.$nocesUnePlace->getId());
        self::assertInputValueSame('reservation[nombreVoyageurs]', '1');

        $this->client->request('GET', '/offres/'.$sejour->getId());
        self::assertInputValueSame('reservation[nombreVoyageurs]', '1');
    }

    public function testLeNombreDeVoyageursProposeResteModifiableEtLePrixResteParVoyageur(): void
    {
        $noces = $this->offre($this->destination('Zarzis'), 'Lune de miel', 'Voyage de noces', prix: '700.00', places: 6);
        $this->client->loginUser($this->creerVoyageur('noces@voyanta.test'));

        $crawler = $this->client->request('GET', '/offres/'.$noces->getId());
        $this->client->submit($crawler->selectButton('Réserver')->form(['reservation[nombreVoyageurs]' => '3']));

        self::assertResponseRedirects();
        $reservation = $this->em()->getRepository(Reservation::class)->findOneBy(['offreVoyage' => $noces]);
        self::assertNotNull($reservation);
        self::assertSame(3, $reservation->getNombreVoyageurs());
        self::assertSame('2100.00', $reservation->getMontantTotal());
    }

    private function archiverLesOffresExistantes(): void
    {
        $this->em()->createQuery('UPDATE '.OffreVoyage::class.' o SET o.statut = :archivee')
            ->setParameter('archivee', StatutOffre::ARCHIVEE)
            ->execute();
    }

    /**
     * @param list<string> $attendus
     */
    private function assertTitres(array $attendus): void
    {
        $titres = $this->client->getCrawler()->filter('.card-title')->each(static fn ($noeud): string => trim($noeud->text()));
        sort($titres);
        sort($attendus);
        self::assertSame($attendus, $titres);
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function destination(string $nom): Destination
    {
        $destination = (new Destination())
            ->setNom($nom)
            ->setVille($nom)
            ->setPays(self::PAYS)
            ->setCategorie(CategorieDestination::cases()[0]);
        $this->em()->persist($destination);
        $this->em()->flush();

        return $destination;
    }

    private function offre(
        Destination $destination,
        string $titre,
        string $type,
        string $prix = '450.00',
        int $places = 10,
        string $depart = '+30 days',
        StatutOffre $statut = StatutOffre::PUBLIEE,
        bool $flush = true,
    ): OffreVoyage {
        $dateDepart = (new \DateTimeImmutable($depart))->setTime(0, 0);
        $offre = (new OffreVoyage())
            ->setTitre($titre)
            ->setType($type)
            ->setDescription('Description de test.')
            ->setPrix($prix)
            ->setDateDepart($dateDepart)
            ->setDateRetour($dateDepart->modify('+4 days'))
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
}
