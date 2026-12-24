<?php

namespace App\Tests\Functional\Admin;

use App\Entity\Destination;
use App\Entity\OffreVoyage;
use App\Entity\Reservation;
use App\Entity\Voyageur;
use App\Enum\CategorieDestination;
use App\Enum\StatutOffre;
use App\Enum\StatutReservation;
use App\Service\TableauDeBordService;
use App\Tests\Functional\ComptesDeTestTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Tableau de bord d'administration (cahier 4.10) sur des données connues.
 */
final class TableauDeBordTest extends WebTestCase
{
    use BaseVideTrait;
    use ComptesDeTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->viderLaBase();
    }

    public function testBaseVide(): void
    {
        $this->client->loginUser($this->creerAdministrateur());

        $this->client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-indicateur="utilisateurs"]', '1');
        self::assertSelectorTextContains('[data-indicateur="destinations"]', '0');
        self::assertSelectorTextContains('[data-indicateur="offres"]', '0');
        self::assertSelectorTextContains('[data-indicateur="reservations"]', '0');
        self::assertSelectorTextContains('[data-indicateur="montant"]', '0,00');
        self::assertSelectorTextContains('.vy-etat-vide', 'Aucune réservation pour le moment');
        self::assertSelectorNotExists('canvas');
    }

    public function testChiffresExacts(): void
    {
        $this->jeuDeDonnees();
        $service = static::getContainer()->get(TableauDeBordService::class);

        self::assertSame([
            'utilisateurs' => 3,
            'voyageurs' => 2,
            'administrateurs' => 1,
            'destinations' => 3,
            'offres_publiees' => 3,
            'reservations' => 5,
            'montant_confirme' => '600.00',
        ], $service->indicateurs());

        $parStatut = [];
        foreach ($service->reservationsParStatut() as $ligne) {
            $parStatut[$ligne['statut']->value] = $ligne['total'];
        }
        self::assertSame(['EN_ATTENTE' => 1, 'CONFIRMEE' => 3, 'ANNULEE' => 1], $parStatut);

        $parMois = array_column($service->reservationsParMois(), 'total', 'mois');
        self::assertCount(12, $parMois);
        $maintenant = new \DateTimeImmutable('first day of this month');
        self::assertSame(2, $parMois[$maintenant->format('Y-m')]);
        self::assertSame(1, $parMois[$maintenant->modify('-1 month')->format('Y-m')]);
        self::assertSame(1, $parMois[$maintenant->modify('-2 months')->format('Y-m')]);
        self::assertSame(4, array_sum($parMois), 'La réservation d\'il y a 14 mois est hors de la période.');

        self::assertSame(
            [['nom' => 'Alpha', 'total' => 3], ['nom' => 'Bêta', 'total' => 1]],
            array_map(static fn (array $d): array => ['nom' => $d['nom'], 'total' => $d['total']], $service->destinationsLesPlusReservees()),
            'Les réservations annulées ne comptent pas ; une destination sans réservation n\'apparaît pas.',
        );

        self::assertCount(5, $service->dernieresReservations());
    }

    public function testLaPageAfficheLesChiffresEtLesGraphiques(): void
    {
        $admin = $this->jeuDeDonnees();
        $this->client->loginUser($admin);

        $crawler = $this->client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-indicateur="utilisateurs"]', '3');
        self::assertSelectorTextContains('[data-indicateur="offres"]', '3');
        self::assertSelectorTextContains('[data-indicateur="reservations"]', '5');
        self::assertSelectorTextContains('[data-indicateur="montant"]', '600,00');
        self::assertSelectorTextContains('[data-statut="CONFIRMEE"]', '3');
        self::assertSame(['Alpha', 'Bêta'], $crawler->filter('[data-tableau="top-destinations"] a')->each(static fn ($n): string => $n->text()));
        self::assertCount(2, $crawler->filter('canvas[data-controller="graphique"]'));
        self::assertSame(12, \count(json_decode((string) $crawler->filter('canvas')->first()->attr('data-graphique-valeurs-value'), true)));
        self::assertCount(5, $crawler->filter('[data-tableau="dernieres"] > li'));
    }

    public function testInterditAuVoyageur(): void
    {
        $this->client->loginUser($this->creerVoyageur());
        $this->client->request('GET', '/admin');
        self::assertResponseStatusCodeSame(403);
    }

    /**
     * 2 voyageurs, 1 administrateur ; destinations Alpha, Bêta, Gamma ; 3 offres publiées et 1 brouillon ;
     * 5 réservations : 3 confirmées (450,50 + 100,25 + 49,25 = 600,00), 1 en attente, 1 annulée.
     */
    private function jeuDeDonnees(): \App\Entity\Administrateur
    {
        $admin = $this->creerAdministrateur();
        $nadia = $this->creerVoyageur('nadia@voyanta.test');
        $karim = $this->creerVoyageur('karim@voyanta.test', 'Karim');

        $alpha = $this->destination('Alpha');
        $beta = $this->destination('Bêta');
        $gamma = $this->destination('Gamma');
        $a1 = $this->offre($alpha, StatutOffre::PUBLIEE);
        $a2 = $this->offre($alpha, StatutOffre::PUBLIEE);
        $b1 = $this->offre($beta, StatutOffre::PUBLIEE);
        $this->offre($gamma, StatutOffre::BROUILLON);

        $debutDuMois = new \DateTimeImmutable('first day of this month 10:00');
        $this->reservation($a1, $nadia, StatutReservation::CONFIRMEE, '450.50', $debutDuMois->modify('+1 day'));
        $this->reservation($a2, $karim, StatutReservation::CONFIRMEE, '100.25', $debutDuMois);
        $this->reservation($b1, $nadia, StatutReservation::EN_ATTENTE, '999.00', $debutDuMois->modify('-1 month +3 days'));
        $this->reservation($b1, $karim, StatutReservation::ANNULEE, '300.00', $debutDuMois->modify('-2 months +3 days'));
        $this->reservation($a1, $karim, StatutReservation::CONFIRMEE, '49.25', $debutDuMois->modify('-14 months'));
        $this->em()->flush();

        return $admin;
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function destination(string $nom): Destination
    {
        $destination = (new Destination())->setNom($nom)->setVille($nom)->setPays('Pays')->setCategorie(CategorieDestination::cases()[0]);
        $this->em()->persist($destination);

        return $destination;
    }

    private function offre(Destination $destination, StatutOffre $statut): OffreVoyage
    {
        $depart = new \DateTimeImmutable('+30 days');
        $offre = (new OffreVoyage())
            ->setTitre('Offre '.$destination->getNom())
            ->setType('Séjour')
            ->setDescription('Description.')
            ->setPrix('100.00')
            ->setDateDepart($depart)
            ->setDateRetour($depart->modify('+3 days'))
            ->setPlacesDisponibles(20)
            ->setDisponibilite(true)
            ->setStatut($statut);
        $destination->addOffre($offre);
        $this->em()->persist($offre);

        return $offre;
    }

    private function reservation(OffreVoyage $offre, Voyageur $voyageur, StatutReservation $statut, string $montant, \DateTimeImmutable $date): void
    {
        $reservation = (new Reservation())
            ->setNombreVoyageurs(1)
            ->setMontantTotal($montant)
            ->setStatut($statut)
            ->setDateReservation($date);
        $offre->addReservation($reservation);
        $voyageur->addReservation($reservation);
        $this->em()->persist($reservation);
    }
}
