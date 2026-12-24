<?php

namespace App\Tests\Functional;

use App\Entity\OffreVoyage;
use App\Entity\Paiement;
use App\Entity\Reservation;
use App\Enum\ModePaiement;
use App\Enum\StatutPaiement;
use App\Enum\StatutReservation;
use App\Tests\Integration\ReservationDeTestTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Parcours de réservation et de paiement simulé dans le navigateur, et cloisonnement des données (RG10).
 */
final class ReservationParcoursTest extends WebTestCase
{
    use ComptesDeTestTrait;
    use ReservationDeTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testReserverPuisPayerDeuxReservationsEnUneFois(): void
    {
        $voyageur = $this->creerVoyageur();
        $this->client->loginUser($voyageur);
        $offreA = $this->offrePubliee(prix: '150.00', places: 10, titre: 'Offre A');
        $offreB = $this->offrePubliee(prix: '99.90', places: 4, titre: 'Offre B');

        $this->reserverDepuisLaFiche($offreA, 2);
        $reservationA = $this->em()->getRepository(Reservation::class)->findOneBy(['offreVoyage' => $offreA->getId()]);
        self::assertResponseRedirects('/voyageur/reservations/'.$reservationA->getId());
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', '300,00');
        self::assertSelectorExists('button:contains("Payer maintenant")');
        self::assertSelectorExists('a:contains("Continuer mes réservations")');

        $this->reserverDepuisLaFiche($offreB, 1);

        $crawler = $this->client->request('GET', '/voyageur/reservations');
        self::assertResponseIsSuccessful();
        $form = $crawler->selectButton('Payer la sélection')->form();
        foreach ($form['reservations'] as $case) {
            $case->tick();
        }
        $form['mode']->select(ModePaiement::PAYPAL->value);
        $this->client->submit($form);

        $paiement = $this->em()->getRepository(Paiement::class)->findOneBy([], ['id' => 'DESC']);
        self::assertResponseRedirects('/voyageur/paiements/'.$paiement->getId());
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Paiement simulé');
        self::assertSelectorTextContains('body', '399,90');
        self::assertCount(0, $crawler->filter('input[type="text"], input[type="number"], input[name*="carte"], input[name*="cvv"]'), 'Aucun champ bancaire.');

        $this->client->submit($crawler->selectButton('Simuler un succès')->form());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'vos réservations sont confirmées');

        $this->em()->clear();
        self::assertSame(StatutPaiement::PAYE, $this->em()->find(Paiement::class, $paiement->getId())->getStatut());
        self::assertSame(8, $this->em()->find(OffreVoyage::class, $offreA->getId())->getPlacesDisponibles());
        self::assertSame(3, $this->em()->find(OffreVoyage::class, $offreB->getId())->getPlacesDisponibles());
    }

    public function testLeMontantNEstJamaisLuDepuisLeFormulaire(): void
    {
        $this->client->loginUser($this->creerVoyageur());
        $offre = $this->offrePubliee(prix: '200.00');

        $crawler = $this->client->request('GET', '/offres/'.$offre->getId());
        $valeurs = $crawler->selectButton('Réserver')->form()->getPhpValues();
        $valeurs['reservation']['nombreVoyageurs'] = '2';
        $valeurs['reservation']['montantTotal'] = '1.00';
        $this->client->request('POST', '/offres/'.$offre->getId().'/reserver', $valeurs);

        self::assertResponseStatusCodeSame(422, 'Un champ inconnu fait échouer le formulaire.');
        self::assertNull($this->em()->getRepository(Reservation::class)->findOneBy(['offreVoyage' => $offre->getId()]));
    }

    public function testPlacesInsuffisantesAffichentUneErreur(): void
    {
        $this->client->loginUser($this->creerVoyageur());
        $offre = $this->offrePubliee(places: 2);

        $this->reserverDepuisLaFiche($offre, 3);
        self::assertResponseRedirects('/offres/'.$offre->getId());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Il ne reste que 2 places');
    }

    public function testAccesAuxDonneesDUnAutreVoyageurInterdit(): void
    {
        $proprietaire = $this->creerVoyageur('proprietaire@voyanta.test');
        $reservation = $this->reservations()->reserver($this->offrePubliee(), $proprietaire, 1);
        $paiement = $this->paiements()->creer($proprietaire, [$reservation->getId()], ModePaiement::CARTE);

        $intrus = $this->creerVoyageur('intrus@voyanta.test');
        $this->client->loginUser($intrus);

        $this->client->request('GET', '/voyageur/reservations/'.$reservation->getId());
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/voyageur/paiements/'.$paiement->getId());
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/voyageur/reservations/'.$reservation->getId().'/annuler');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/voyageur/paiements/'.$paiement->getId().'/simuler-succes');
        self::assertResponseStatusCodeSame(403);

        $crawler = $this->client->request('GET', '/voyageur/reservations');
        self::assertSelectorNotExists('a[href="/voyageur/reservations/'.$reservation->getId().'"]');

        // Identifiant d'une réservation d'autrui glissé dans une demande de paiement.
        $jeton = $this->jetonCreationPaiement();
        $this->client->request('POST', '/voyageur/paiements', ['_token' => $jeton, 'reservations' => [$reservation->getId()], 'mode' => 'CARTE']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'ne vous appartient pas');

        $this->em()->clear();
        $reservation = $this->em()->find(Reservation::class, $reservation->getId());
        self::assertSame(StatutReservation::EN_ATTENTE, $reservation->getStatut());
        self::assertSame($paiement->getId(), $reservation->getPaiement()->getId());
        self::assertSame(StatutPaiement::EN_ATTENTE, $reservation->getPaiement()->getStatut());
    }

    public function testLeVoyageurAnnuleUneReservationEnAttente(): void
    {
        $voyageur = $this->creerVoyageur();
        $reservation = $this->reservations()->reserver($this->offrePubliee(depart: '+1 day'), $voyageur, 1);
        $this->client->loginUser($voyageur);

        $crawler = $this->client->request('GET', '/voyageur/reservations/'.$reservation->getId());
        $this->client->submit($crawler->selectButton('Annuler la réservation')->form());
        $this->client->followRedirect();

        self::assertSelectorTextContains('.alert-success', 'Réservation annulée.');
        self::assertSame(StatutReservation::ANNULEE, $this->relire($reservation)->getStatut());
    }

    public function testLeVoyageurNePeutPasAnnulerUneConfirmeeAUnJourDuDepart(): void
    {
        $voyageur = $this->creerVoyageur();
        $offre = $this->offrePubliee(depart: '+20 days');
        $reservation = $this->reservations()->reserver($offre, $voyageur, 1);
        $this->payer($voyageur, [$reservation]);
        $this->deplacerDepart($offre, '+1 day');
        $this->client->loginUser($voyageur);

        $crawler = $this->client->request('GET', '/voyageur/reservations/'.$reservation->getId());
        self::assertCount(0, $crawler->selectButton('Annuler la réservation'));
        self::assertSelectorTextContains('body', 'à moins de 3 jours du départ');
    }

    public function testPagesAdministrationInterditesAuVoyageur(): void
    {
        $voyageur = $this->creerVoyageur();
        $reservation = $this->reservations()->reserver($this->offrePubliee(), $voyageur, 1);
        $this->client->loginUser($voyageur);

        foreach (['/admin/reservations', '/admin/paiements', '/admin/reservations/'.$reservation->getId(), '/admin/reservations/'.$reservation->getId().'/annuler'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(403, $url);
        }
    }

    public function testLAdministrateurAnnuleApresConfirmationEtConsulteLePaiement(): void
    {
        $voyageur = $this->creerVoyageur();
        $offre = $this->offrePubliee(prix: '450.00', places: 10, depart: '+20 days');
        $reservation = $this->reservations()->reserver($offre, $voyageur, 2);
        $paiement = $this->payer($voyageur, [$reservation]);
        $this->deplacerDepart($offre, '+1 day');

        $this->client->loginUser($this->creerAdministrateur());
        $this->client->request('GET', '/admin/reservations?statut=CONFIRMEE&q=voyageur.test');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table', 'Offre de test');

        $crawler = $this->client->request('GET', '/admin/reservations/'.$reservation->getId().'/annuler');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('dl', 'Places rendues à l\'offre2');
        self::assertSelectorTextContains('dl', '900,00');
        self::assertSelectorTextContains('dl', 'Remboursé');

        $this->client->submit($crawler->selectButton('Confirmer l\'annulation')->form());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Places rendues : 2. Montant remboursé : 900,00.');

        $this->client->request('GET', '/admin/paiements?statut=REMBOURSE');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[href="/admin/paiements/'.$paiement->getId().'"]');
        $this->client->request('GET', '/admin/paiements/'.$paiement->getId());
        self::assertSelectorTextContains('body', 'Montant remboursé');
        self::assertSelectorNotExists('button:contains("Simuler")');

        // L'administrateur ne simule jamais un paiement.
        $this->client->request('POST', '/voyageur/paiements/'.$paiement->getId().'/simuler-succes');
        self::assertResponseStatusCodeSame(403);
    }

    private function reserverDepuisLaFiche(OffreVoyage $offre, int $nombre): void
    {
        $crawler = $this->client->request('GET', '/offres/'.$offre->getId());
        $this->client->submit($crawler->selectButton('Réserver')->form(['reservation[nombreVoyageurs]' => (string) $nombre]));
    }

    private function jetonCreationPaiement(): string
    {
        $crawler = $this->client->request('GET', '/voyageur/reservations/'.$this->reservations()->reserver(
            $this->offrePubliee(),
            $this->em()->getRepository(\App\Entity\Voyageur::class)->findOneBy(['email' => 'intrus@voyanta.test']),
            1,
        )->getId());

        return (string) $crawler->filter('form[action="/voyageur/paiements"] input[name="_token"]')->attr('value');
    }
}
