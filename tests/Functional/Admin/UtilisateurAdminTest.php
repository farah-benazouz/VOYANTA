<?php

namespace App\Tests\Functional\Admin;

use App\Entity\Administrateur;
use App\Entity\Favori;
use App\Entity\Utilisateur;
use App\Exception\ActionImpossibleException;
use App\Service\FavoriService;
use App\Service\UtilisateurService;
use App\Tests\Functional\ComptesDeTestTrait;
use App\Tests\Integration\ReservationDeTestTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Gestion des comptes par l'administrateur (cahier 4.10).
 */
final class UtilisateurAdminTest extends WebTestCase
{
    use BaseVideTrait;
    use ComptesDeTestTrait;
    use ReservationDeTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->viderLaBase();
    }

    public function testInterditAuVoyageur(): void
    {
        $voyageur = $this->creerVoyageur();
        $autre = $this->creerVoyageur('autre@voyanta.test');
        $this->client->loginUser($voyageur);

        foreach (['/admin/utilisateurs', '/admin/utilisateurs/'.$autre->getId(), '/admin/utilisateurs/'.$autre->getId().'/modifier'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(403, $url);
        }
        $this->client->request('POST', '/admin/utilisateurs/'.$autre->getId().'/supprimer');
        self::assertResponseStatusCodeSame(403);
        self::assertNotNull($this->relire($autre));
    }

    public function testListeRechercheEtFiltreSansMotDePasseHache(): void
    {
        $admin = $this->creerAdministrateur();
        $this->creerVoyageur('nadia@voyanta.test', 'Nadia');
        $this->creerVoyageur('karim@voyanta.test', 'Karim');
        $this->client->loginUser($admin);

        $this->client->request('GET', '/admin/utilisateurs');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', '3 utilisateurs');
        self::assertStringNotContainsString((string) $admin->getPassword(), (string) $this->client->getResponse()->getContent());

        $this->client->request('GET', '/admin/utilisateurs?type=voyageur');
        self::assertSelectorTextContains('body', '2 utilisateurs');
        self::assertSelectorTextNotContains('table', 'admin.test@voyanta.test');

        $this->client->request('GET', '/admin/utilisateurs?type=administrateur');
        self::assertSelectorTextContains('body', '1 utilisateur');

        $this->client->request('GET', '/admin/utilisateurs?q=karim');
        self::assertSelectorTextContains('table', 'karim@voyanta.test');
        self::assertSelectorTextNotContains('table', 'nadia@voyanta.test');
    }

    public function testModificationSansTypeNiMotDePasse(): void
    {
        $admin = $this->creerAdministrateur();
        $voyageur = $this->creerVoyageur();
        $hash = $voyageur->getPassword();
        $this->client->loginUser($admin);

        $crawler = $this->client->request('GET', '/admin/utilisateurs/'.$voyageur->getId().'/modifier');
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('input[type="password"], [name*="motDePasse"], [name*="type"], [name*="role"]'));
        self::assertStringNotContainsString((string) $hash, (string) $this->client->getResponse()->getContent());

        $this->client->submitForm('Enregistrer', [
            'utilisateur[nom]' => 'Nouveau nom',
            'utilisateur[budgetMax]' => '2500',
        ]);
        self::assertResponseRedirects('/admin/utilisateurs/'.$voyageur->getId());

        $voyageur = $this->relire($voyageur);
        self::assertSame('Nouveau nom', $voyageur->getNom());
        self::assertSame('2500.00', $voyageur->getBudgetMax());
        self::assertSame($hash, $voyageur->getPassword(), 'Le mot de passe n\'est pas touché.');

        // Un champ « type » ajouté à la main est refusé (champ supplémentaire).
        $valeurs = $this->client->request('GET', '/admin/utilisateurs/'.$voyageur->getId().'/modifier')
            ->selectButton('Enregistrer')->form()->getPhpValues();
        $valeurs['utilisateur']['type'] = 'administrateur';
        $this->client->request('POST', '/admin/utilisateurs/'.$voyageur->getId().'/modifier', $valeurs);
        self::assertResponseStatusCodeSame(422);
        $this->em()->clear();
        self::assertNotInstanceOf(Administrateur::class, $this->em()->find(Utilisateur::class, $voyageur->getId()));
    }

    public function testSuppressionRefuseeSiLeCompteADesReservations(): void
    {
        $admin = $this->creerAdministrateur();
        $voyageur = $this->creerVoyageur();
        $this->reservations()->reserver($this->offrePubliee(), $voyageur, 1);
        $this->client->loginUser($admin);

        $crawler = $this->client->request('GET', '/admin/utilisateurs/'.$voyageur->getId());
        self::assertCount(0, $crawler->selectButton('Supprimer'));
        self::assertSelectorTextContains('.alert', 'il a 1 réservation');

        $this->posterSuppression($voyageur);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'il a 1 réservation');
        self::assertNotNull($this->relire($voyageur));
    }

    public function testSuppressionDeSonPropreCompteRefusee(): void
    {
        $admin = $this->creerAdministrateur();
        $this->creerAdministrateur('second.admin@voyanta.test');
        $this->client->loginUser($admin);

        $this->posterSuppression($admin);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Vous ne pouvez pas supprimer votre propre compte.');
        self::assertNotNull($this->relire($admin));
    }

    public function testSuppressionDuDernierAdministrateurRefusee(): void
    {
        $seulAdmin = $this->creerAdministrateur();
        $auteur = $this->creerAdministrateur('auteur@voyanta.test');
        $service = static::getContainer()->get(UtilisateurService::class);

        // Deux administrateurs : l'un peut supprimer l'autre.
        self::assertNull($service->motifRefusSuppression($seulAdmin, $auteur));
        $service->supprimer($auteur, $seulAdmin);

        // Il n'en reste qu'un : sa suppression est refusée, quel que soit l'auteur.
        $autreAuteur = $this->creerVoyageur();
        try {
            $service->supprimer($this->em()->find(Utilisateur::class, $seulAdmin->getId()), $autreAuteur);
            self::fail('Le dernier administrateur ne doit pas être supprimé.');
        } catch (ActionImpossibleException $e) {
            self::assertSame('Impossible de supprimer le dernier administrateur.', $e->getMessage());
        }
        self::assertNotNull($this->em()->find(Utilisateur::class, $seulAdmin->getId()));
    }

    public function testSuppressionDUnVoyageurSansReservation(): void
    {
        $admin = $this->creerAdministrateur();
        $voyageur = $this->creerVoyageur();
        static::getContainer()->get(FavoriService::class)->ajouter($voyageur, $this->offrePubliee());
        $id = $voyageur->getId();
        $this->client->loginUser($admin);

        $crawler = $this->client->request('GET', '/admin/utilisateurs/'.$id);
        $this->client->submit($crawler->selectButton('Supprimer')->form());
        self::assertResponseRedirects('/admin/utilisateurs');

        $this->em()->clear();
        self::assertNull($this->em()->find(Utilisateur::class, $id));
        self::assertSame(0, $this->em()->getRepository(Favori::class)->count(['voyageur' => $id]), 'Ses favoris sont supprimés avec lui.');
    }

    /**
     * Poste une suppression avec un jeton CSRF valide, même quand la page n'affiche pas le bouton :
     * le refus doit venir du serveur, pas seulement de l'interface.
     */
    private function posterSuppression(Utilisateur $utilisateur): void
    {
        $this->client->request('GET', '/admin/utilisateurs/'.$utilisateur->getId());
        $this->client->request('POST', '/admin/utilisateurs/'.$utilisateur->getId().'/supprimer', [
            '_token' => $this->jetonDeSession('supprimer-utilisateur-'.$utilisateur->getId()),
        ]);
    }

    /**
     * Génère un jeton CSRF dans la session du client de test (celle de la dernière requête).
     */
    private function jetonDeSession(string $identifiant): string
    {
        $requete = $this->client->getRequest();
        $pile = $this->client->getContainer()->get('request_stack');
        $pile->push($requete);
        try {
            $jeton = $this->client->getContainer()->get('security.csrf.token_manager')->getToken($identifiant)->getValue();
            $requete->getSession()->save();
        } finally {
            $pile->pop();
        }

        return $jeton;
    }
}
