<?php

namespace App\Tests\Functional;

use App\Entity\Administrateur;
use App\Entity\Utilisateur;
use App\Entity\Voyageur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Création de comptes et connexion pour les tests fonctionnels.
 * Les données sont annulées à la fin de chaque test (DAMA DoctrineTestBundle).
 */
trait ComptesDeTestTrait
{
    private const MOT_DE_PASSE = 'MotDePasse123';

    private function creerVoyageur(string $email = 'voyageur.test@voyanta.test', string $prenom = 'Nadia'): Voyageur
    {
        $voyageur = (new Voyageur())->setPrenom($prenom)->setNom('Testeur')->setEmail($email);

        return $this->enregistrer($voyageur);
    }

    private function creerAdministrateur(string $email = 'admin.test@voyanta.test'): Administrateur
    {
        $administrateur = (new Administrateur())->setPrenom('Sami')->setNom('Testeur')->setEmail($email)->setPoste('Test');

        return $this->enregistrer($administrateur);
    }

    /**
     * @template T of Utilisateur
     *
     * @param T $compte
     *
     * @return T
     */
    private function enregistrer(Utilisateur $compte): Utilisateur
    {
        $container = static::getContainer();
        $compte->setMotDePasse($container->get(UserPasswordHasherInterface::class)->hashPassword($compte, self::MOT_DE_PASSE));

        $em = $container->get(EntityManagerInterface::class);
        $em->persist($compte);
        $em->flush();

        return $compte;
    }

    private function seConnecter(KernelBrowser $client, string $email, string $motDePasse = self::MOT_DE_PASSE): void
    {
        $crawler = $client->request('GET', '/connexion');
        $client->submit($crawler->selectButton('Se connecter')->form([
            'email' => $email,
            'mot_de_passe' => $motDePasse,
        ]));
    }
}
