<?php

namespace App\Tests\Functional;

use App\Entity\Avis;
use App\Entity\Destination;
use App\Entity\OffreVoyage;
use App\Entity\Reservation;
use App\Entity\Voyageur;
use App\Enum\StatutOffre;
use App\Exception\ActionImpossibleException;
use App\Service\AvisService;
use App\Tests\Integration\ReservationDeTestTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Avis et modération (cahier 4.8, RG11).
 */
final class AvisTest extends WebTestCase
{
    use ComptesDeTestTrait;
    use ReservationDeTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testDonnerUnAvisSurUnVoyageTermineEnAttenteDeValidation(): void
    {
        $voyageur = $this->creerVoyageur();
        $reservation = $this->voyageTermine($voyageur);
        $this->client->loginUser($voyageur);

        $crawler = $this->client->request('GET', '/voyageur/reservations');
        $this->client->click($crawler->selectLink('Donner mon avis')->link());
        self::assertResponseIsSuccessful();

        $this->client->submitForm('Envoyer mon avis', [
            'avis[note]' => '4',
            'avis[commentaire]' => 'Très beau voyage, guide passionnant.',
        ]);
        self::assertResponseRedirects('/voyageur/reservations/'.$reservation->getId());
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'En attente de validation');

        $avis = $this->relire($reservation)->getAvis();
        self::assertNotNull($avis);
        self::assertFalse($avis->isApprouve());
        self::assertSame(4, $avis->getNote());
        self::assertNull($avis->getOffreVoyage()->getDestination()->getNoteMoyenne(), 'Un avis non approuvé ne compte pas.');
    }

    public function testRefusSiLeVoyageNEstPasTermine(): void
    {
        $voyageur = $this->creerVoyageur();
        $enCours = $this->voyageTermine($voyageur, retour: '+2 days');
        $retourAujourdhui = $this->voyageTermine($voyageur, retour: 'today');
        $this->client->loginUser($voyageur);

        foreach ([$enCours, $retourAujourdhui] as $reservation) {
            $this->client->request('GET', '/voyageur/reservations/'.$reservation->getId().'/avis');
            self::assertResponseStatusCodeSame(403);
        }
        $this->client->request('GET', '/voyageur/reservations');
        self::assertSelectorNotExists('a:contains("Donner mon avis")');
    }

    public function testRefusSiLaReservationEstAnnuleeOuNonPayee(): void
    {
        $voyageur = $this->creerVoyageur();
        $offre = $this->offrePubliee(depart: '+20 days');
        $annulee = $this->reservations()->reserver($offre, $voyageur, 1);
        $this->reservations()->annuler($annulee);
        $nonPayee = $this->reservations()->reserver($offre, $voyageur, 1);
        $this->deplacerDepart($offre, '-10 days');
        $this->client->loginUser($voyageur);

        foreach ([$annulee, $nonPayee] as $reservation) {
            $this->client->request('GET', '/voyageur/reservations/'.$reservation->getId().'/avis');
            self::assertResponseStatusCodeSame(403);
            $this->client->request('POST', '/voyageur/reservations/'.$reservation->getId().'/avis', ['avis' => ['note' => '5', 'commentaire' => 'Tentative directe sans droit.']]);
            self::assertResponseStatusCodeSame(403);
        }
        self::assertSame(0, $this->em()->getRepository(Avis::class)->count(['reservation' => [$annulee->getId(), $nonPayee->getId()]]));
    }

    public function testUnSeulAvisParReservation(): void
    {
        $voyageur = $this->creerVoyageur();
        $reservation = $this->voyageTermine($voyageur);
        $this->client->loginUser($voyageur);

        // Formulaire ouvert deux fois (double envoi).
        $crawler = $this->client->request('GET', '/voyageur/reservations/'.$reservation->getId().'/avis');
        $form = $crawler->selectButton('Envoyer mon avis')->form(['avis[note]' => '5', 'avis[commentaire]' => 'Premier envoi du formulaire.']);
        $this->client->submit($form);
        self::assertResponseRedirects();

        $this->client->request('GET', '/voyageur/reservations/'.$reservation->getId().'/avis');
        self::assertResponseStatusCodeSame(403, 'Un second avis est refusé par le Voter.');
        $this->client->submit($form);
        self::assertResponseStatusCodeSame(403);

        // Le service refuse aussi, même appelé directement.
        try {
            static::getContainer()->get(AvisService::class)->creer(
                $this->em()->find(Reservation::class, $reservation->getId()),
                (new Avis())->setNote(1)->setCommentaire('Second avis interdit.'),
            );
            self::fail('Un second avis doit être refusé.');
        } catch (ActionImpossibleException $e) {
            self::assertSame('Vous avez déjà donné un avis sur cette réservation.', $e->getMessage());
        }
        self::assertSame(1, $this->em()->getRepository(Avis::class)->count(['reservation' => $reservation->getId()]));
    }

    public function testRefusPourLaReservationDUnAutreVoyageur(): void
    {
        $reservation = $this->voyageTermine($this->creerVoyageur('auteur@voyanta.test'));
        $avis = $this->donnerAvis($reservation, 5, approuve: false);
        $this->client->loginUser($this->creerVoyageur('intrus@voyanta.test'));

        $this->client->request('GET', '/voyageur/reservations/'.$reservation->getId().'/avis');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/voyageur/avis/'.$avis->getId().'/modifier');
        self::assertResponseStatusCodeSame(403);
    }

    public function testAvisNonApprouveInvisiblePuisVisibleApresApprobation(): void
    {
        $voyageur = $this->creerVoyageur('lina.avis@voyanta.test', 'Lina');
        $voyageur->setNom('Ben Salah');
        $reservation = $this->voyageTermine($voyageur);
        $avis = $this->donnerAvis($reservation, 5, approuve: false, commentaire: 'Commentaire encore en modération.');
        $destination = $reservation->getOffreVoyage()->getDestination();
        $offreVisible = $this->offreSurDestination($destination);

        foreach (['/destinations/'.$destination->getId(), '/offres/'.$offreVisible->getId()] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertSelectorTextNotContains('body', 'Commentaire encore en modération.');
        }

        $this->client->loginUser($this->creerAdministrateur());
        $crawler = $this->client->request('GET', '/admin/avis?statut=attente');
        self::assertSelectorTextContains('body', 'Commentaire encore en modération.');
        $this->client->submit($crawler->selectButton('Approuver')->form());
        self::assertResponseRedirects('/admin/avis?statut=attente');

        $this->client->request('GET', '/destinations/'.$destination->getId());
        self::assertSelectorTextContains('.vy-avis', 'Commentaire encore en modération.');
        self::assertSelectorTextContains('.vy-avis-auteur', 'Lina B.');
        self::assertSelectorTextNotContains('.vy-avis', 'Ben Salah');
        self::assertSelectorTextNotContains('.vy-avis', 'lina.avis@voyanta.test');
        self::assertTrue($this->relire($avis)->isApprouve());
    }

    public function testCalculDeLaMoyenne(): void
    {
        $service = static::getContainer()->get(AvisService::class);
        $destination = null;
        $avis = [];
        foreach ([5 => true, 4 => true, 1 => false] as $note => $approuver) {
            $reservation = $this->voyageTermine($this->creerVoyageur(sprintf('note%d@voyanta.test', $note)), destination: $destination);
            $destination ??= $reservation->getOffreVoyage()->getDestination();
            $avis[$note] = $this->donnerAvis($reservation, $note, approuve: false);
            if ($approuver) {
                $service->approuver($avis[$note]);
            }
        }

        self::assertSame(4.5, $this->noteDe($destination), 'L\'avis non approuvé (1/5) est exclu.');

        // Modification d'un avis approuvé : il repasse en attente et sort de la moyenne.
        $quatre = $this->em()->find(Avis::class, $avis[4]->getId());
        $quatre->setNote(2);
        $service->modifier($quatre);
        self::assertFalse($quatre->isApprouve());
        self::assertSame(5.0, $this->noteDe($destination));

        $service->approuver($this->em()->find(Avis::class, $avis[4]->getId()));
        self::assertSame(3.5, $this->noteDe($destination));

        $service->supprimer($this->em()->find(Avis::class, $avis[5]->getId()));
        self::assertSame(2.0, $this->noteDe($destination));

        $service->supprimer($this->em()->find(Avis::class, $avis[4]->getId()));
        self::assertNull($this->noteDe($destination), 'Sans avis approuvé, la note vaut null.');
    }

    public function testLaModificationParLeVoyageurRepasseEnAttente(): void
    {
        $voyageur = $this->creerVoyageur();
        $reservation = $this->voyageTermine($voyageur);
        $avis = $this->donnerAvis($reservation, 5, approuve: false);
        static::getContainer()->get(AvisService::class)->approuver($avis);
        self::assertSame(5.0, $this->noteDe($reservation->getOffreVoyage()->getDestination()));
        $this->client->loginUser($voyageur);

        $this->client->request('GET', '/voyageur/avis/'.$avis->getId().'/modifier');
        self::assertSelectorTextContains('.alert-info', 'repassera en attente de validation');
        $this->client->submitForm('Enregistrer', ['avis[note]' => '3', 'avis[commentaire]' => 'Avis revu après réflexion.']);
        self::assertResponseRedirects('/voyageur/reservations/'.$reservation->getId());

        $avis = $this->relire($avis);
        self::assertFalse($avis->isApprouve());
        self::assertSame(3, $avis->getNote());
        self::assertNull($avis->getOffreVoyage()->getDestination()->getNoteMoyenne());
    }

    public function testModerationReserveeALAdministrateur(): void
    {
        $voyageur = $this->creerVoyageur();
        $avis = $this->donnerAvis($this->voyageTermine($voyageur), 4, approuve: false);
        $this->client->loginUser($voyageur);

        $this->client->request('GET', '/admin/avis');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/admin/avis/'.$avis->getId().'/approuver');
        self::assertResponseStatusCodeSame(403);
        self::assertFalse($this->relire($avis)->isApprouve());
    }

    public function testLAdministrateurSupprimeUnAvis(): void
    {
        $reservation = $this->voyageTermine($this->creerVoyageur());
        $avis = $this->donnerAvis($reservation, 2, approuve: false);
        static::getContainer()->get(AvisService::class)->approuver($avis);
        $idAvis = $avis->getId();
        $this->client->loginUser($this->creerAdministrateur());

        $crawler = $this->client->request('GET', '/admin/avis?statut=approuves');
        $this->client->submit($crawler->filter('form[action^="/admin/avis/'.$idAvis.'/supprimer"]')->form());
        self::assertResponseRedirects('/admin/avis?statut=approuves');

        $this->em()->clear();
        self::assertNull($this->em()->find(Avis::class, $idAvis));
        self::assertNull($this->em()->find(Destination::class, $reservation->getOffreVoyage()->getDestination()->getId())->getNoteMoyenne());
    }

    /**
     * Réservation CONFIRMEE (payée) dont le voyage revient à la date $retour.
     */
    private function voyageTermine(Voyageur $voyageur, string $retour = '-2 days', ?Destination $destination = null): Reservation
    {
        $offre = $destination !== null ? $this->offreSurDestination($destination) : $this->offrePubliee(depart: '+20 days');
        $reservation = $this->reservations()->reserver($offre, $voyageur, 1);
        $this->payer($voyageur, [$reservation]);

        $dateRetour = (new \DateTimeImmutable($retour))->setTime(0, 0);
        $offre->setDateDepart($dateRetour->modify('-5 days'))->setDateRetour($dateRetour);
        $this->em()->flush();

        return $reservation;
    }

    private function offreSurDestination(Destination $destination): OffreVoyage
    {
        $depart = (new \DateTimeImmutable('+20 days'))->setTime(0, 0);
        $offre = (new OffreVoyage())
            ->setTitre('Autre offre')
            ->setType('Séjour')
            ->setDescription('Description de test.')
            ->setPrix('300.00')
            ->setDateDepart($depart)
            ->setDateRetour($depart->modify('+5 days'))
            ->setPlacesDisponibles(10)
            ->setDisponibilite(true)
            ->setStatut(StatutOffre::PUBLIEE);
        $this->em()->find(Destination::class, $destination->getId())->addOffre($offre);
        $this->em()->persist($offre);
        $this->em()->flush();

        return $offre;
    }

    private function donnerAvis(Reservation $reservation, int $note, bool $approuve, string $commentaire = 'Un commentaire de test suffisamment long.'): Avis
    {
        $avis = static::getContainer()->get(AvisService::class)->creer(
            $this->em()->find(Reservation::class, $reservation->getId()),
            (new Avis())->setNote($note)->setCommentaire($commentaire),
        );
        if ($approuve) {
            static::getContainer()->get(AvisService::class)->approuver($avis);
        }

        return $avis;
    }

    private function noteDe(Destination $destination): ?float
    {
        $this->em()->clear();

        return $this->em()->find(Destination::class, $destination->getId())->getNoteMoyenne();
    }
}
