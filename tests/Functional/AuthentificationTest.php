<?php

namespace App\Tests\Functional;

use App\Entity\Utilisateur;
use App\Entity\Voyageur;
use App\Repository\UtilisateurRepository;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AuthentificationTest extends WebTestCase
{
    use ComptesDeTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    // ---- Inscription ----

    public function testInscriptionCreeUnVoyageurEtLeConnecte(): void
    {
        $crawler = $this->client->request('GET', '/inscription');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[name*="role"]', 'Le formulaire d\'inscription ne doit proposer aucun rôle.');

        $this->client->submit($crawler->selectButton('Créer mon compte')->form([
            'inscription[prenom]' => 'Nadia',
            'inscription[nom]' => 'Ben Ali',
            'inscription[email]' => '  Nadia.BenAli@Voyanta.test ',
            'inscription[motDePasseEnClair][first]' => 'Voyage2027!',
            'inscription[motDePasseEnClair][second]' => 'Voyage2027!',
        ]));

        self::assertResponseRedirects('/voyageur');
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Bonjour Nadia');

        $compte = $this->trouverCompte('nadia.benali@voyanta.test');
        self::assertInstanceOf(Voyageur::class, $compte);
        self::assertSame(['ROLE_USER', 'ROLE_VOYAGEUR'], $compte->getRoles());
        self::assertNotSame('Voyage2027!', $compte->getPassword(), 'Le mot de passe ne doit jamais être stocké en clair.');
        self::assertTrue(static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($compte, 'Voyage2027!'));
    }

    public function testInscriptionRefuseUnEmailDejaUtilise(): void
    {
        $this->creerVoyageur('deja.inscrit@voyanta.test');

        $crawler = $this->client->request('GET', '/inscription');
        $this->client->submit($crawler->selectButton('Créer mon compte')->form([
            'inscription[prenom]' => 'Autre',
            'inscription[nom]' => 'Personne',
            'inscription[email]' => 'DEJA.INSCRIT@voyanta.test',
            'inscription[motDePasseEnClair][first]' => 'Voyage2027!',
            'inscription[motDePasseEnClair][second]' => 'Voyage2027!',
        ]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.invalid-feedback', 'Un compte existe déjà avec cette adresse email.');
        self::assertSame(1, static::getContainer()->get(UtilisateurRepository::class)->count(['email' => 'deja.inscrit@voyanta.test']));
    }

    public function testInscriptionRefuseUnMotDePasseTropCourtOuNonConfirme(): void
    {
        $crawler = $this->client->request('GET', '/inscription');
        $this->client->submit($crawler->selectButton('Créer mon compte')->form([
            'inscription[prenom]' => 'Court',
            'inscription[nom]' => 'Test',
            'inscription[email]' => 'court@voyanta.test',
            'inscription[motDePasseEnClair][first]' => 'abc',
            'inscription[motDePasseEnClair][second]' => 'abc',
        ]));
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'au moins 8 caractères');

        $crawler = $this->client->request('GET', '/inscription');
        $this->client->submit($crawler->selectButton('Créer mon compte')->form([
            'inscription[prenom]' => 'Court',
            'inscription[nom]' => 'Test',
            'inscription[email]' => 'court@voyanta.test',
            'inscription[motDePasseEnClair][first]' => 'Voyage2027!',
            'inscription[motDePasseEnClair][second]' => 'Voyage2028!',
        ]));
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Les deux mots de passe ne correspondent pas.');

        self::assertNull($this->trouverCompte('court@voyanta.test'));
    }

    // ---- Connexion ----

    public function testConnexionAvecUnMauvaisMotDePasseEstRefusee(): void
    {
        $this->creerVoyageur('mauvais.mdp@voyanta.test');

        $this->seConnecter($this->client, 'mauvais.mdp@voyanta.test', 'PasLeBonMotDePasse');

        self::assertResponseRedirects('/connexion');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Identifiants invalides.');
        self::assertInputValueSame('email', 'mauvais.mdp@voyanta.test');

        $this->client->request('GET', '/profil');
        self::assertResponseRedirects('/connexion');
    }

    public function testLAdministrateurEstRedirigeVersAdmin(): void
    {
        $this->creerAdministrateur('admin.redirection@voyanta.test');

        $this->seConnecter($this->client, 'admin.redirection@voyanta.test');

        self::assertResponseRedirects('/admin');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Bonjour Sami');
    }

    public function testLeVoyageurEstRedirigeVersSonEspace(): void
    {
        $this->creerVoyageur('voyageur.redirection@voyanta.test');

        $this->seConnecter($this->client, 'voyageur.redirection@voyanta.test');

        self::assertResponseRedirects('/voyageur');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Bonjour Nadia');
    }

    public function testApresConnexionLeVoyageurRetrouveLaPageDemandee(): void
    {
        $this->creerVoyageur('page.demandee@voyanta.test');

        $this->client->request('GET', '/profil');
        self::assertResponseRedirects('/connexion');

        $this->seConnecter($this->client, 'page.demandee@voyanta.test');
        self::assertResponseRedirects('/profil');
    }

    public function testUnUtilisateurConnecteQuiOuvreConnexionEstRedirigeVersSonEspace(): void
    {
        $this->client->loginUser($this->creerVoyageur('deja.connecte@voyanta.test'));

        $this->client->request('GET', '/connexion');
        self::assertResponseRedirects('/voyageur');
    }

    // ---- Contrôle d'accès ----

    public function testAdminEstRefuseAUnVoyageur(): void
    {
        $this->client->loginUser($this->creerVoyageur('acces.admin@voyanta.test'));

        $this->client->request('GET', '/admin');
        self::assertResponseStatusCodeSame(403);
    }

    public function testEspaceVoyageurEstRefuseAUnAdministrateur(): void
    {
        $this->client->loginUser($this->creerAdministrateur('acces.voyageur@voyanta.test'));

        $this->client->request('GET', '/voyageur');
        self::assertResponseStatusCodeSame(403);
    }

    public function testAdminRedirigeUnVisiteurVersLaConnexion(): void
    {
        $this->client->request('GET', '/admin');
        self::assertResponseRedirects('/connexion');
    }

    // ---- Déconnexion ----

    public function testDeconnexionParLeBouton(): void
    {
        $this->client->loginUser($this->creerVoyageur('deconnexion@voyanta.test'));

        $crawler = $this->client->request('GET', '/voyageur');
        $this->client->submit($crawler->selectButton('Déconnexion')->form());
        self::assertResponseRedirects('/');

        $this->client->request('GET', '/voyageur');
        self::assertResponseRedirects('/connexion');
    }

    public function testDeconnexionEnGetEstRefusee(): void
    {
        $this->client->loginUser($this->creerVoyageur('deconnexion.get@voyanta.test'));

        $this->client->request('GET', '/deconnexion');
        self::assertResponseStatusCodeSame(405);
    }

    private function trouverCompte(string $email): ?Utilisateur
    {
        $em = static::getContainer()->get('doctrine')->getManager();
        $em->clear();

        return $em->getRepository(Utilisateur::class)->findOneBy(['email' => $email]);
    }
}
