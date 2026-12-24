<?php

namespace App\Tests\Functional;

use App\Entity\Utilisateur;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class ProfilTest extends WebTestCase
{
    use ComptesDeTestTrait;

    public function testLeVoyageurModifieSonProfil(): void
    {
        $client = static::createClient();
        $client->loginUser($this->creerVoyageur('profil@voyanta.test'));

        $crawler = $client->request('GET', '/profil');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[name="profil[budgetMax]"]');

        $client->submit($crawler->selectButton('Enregistrer')->form([
            'profil[prenom]' => 'Nadia',
            'profil[nom]' => 'Nouveau Nom',
            'profil[telephone]' => '+216 20 123 456',
            'profil[preferences]' => 'Plage',
            'profil[budgetMax]' => '1500',
        ]));

        self::assertResponseRedirects('/profil');
        $compte = $this->recharger('profil@voyanta.test');
        self::assertSame('Nouveau Nom', $compte->getNom());
        self::assertSame('1500.00', $compte->getBudgetMax());
    }

    public function testLAdministrateurNAPasDeChampsVoyageur(): void
    {
        $client = static::createClient();
        $client->loginUser($this->creerAdministrateur('profil.admin@voyanta.test'));

        $client->request('GET', '/profil');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[name="profil[budgetMax]"]');
        self::assertSelectorNotExists('[name="profil[preferences]"]');
    }

    public function testLeChangementDeMotDePasseExigeLAncien(): void
    {
        $client = static::createClient();
        $client->loginUser($this->creerVoyageur('mdp@voyanta.test'));

        $crawler = $client->request('GET', '/profil');
        $client->submit($crawler->selectButton('Changer le mot de passe')->form([
            'changement_mot_de_passe[ancienMotDePasse]' => 'Faux123456',
            'changement_mot_de_passe[nouveauMotDePasse][first]' => 'Nouveau2027!',
            'changement_mot_de_passe[nouveauMotDePasse][second]' => 'Nouveau2027!',
        ]));
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Le mot de passe actuel est incorrect.');

        $crawler = $client->request('GET', '/profil');
        $client->submit($crawler->selectButton('Changer le mot de passe')->form([
            'changement_mot_de_passe[ancienMotDePasse]' => self::MOT_DE_PASSE,
            'changement_mot_de_passe[nouveauMotDePasse][first]' => 'Nouveau2027!',
            'changement_mot_de_passe[nouveauMotDePasse][second]' => 'Nouveau2027!',
        ]));
        self::assertResponseRedirects('/profil');

        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertTrue($hasher->isPasswordValid($this->recharger('mdp@voyanta.test'), 'Nouveau2027!'));
    }

    private function recharger(string $email): Utilisateur
    {
        $em = static::getContainer()->get('doctrine')->getManager();
        $em->clear();

        return $em->getRepository(Utilisateur::class)->findOneBy(['email' => $email]);
    }
}
