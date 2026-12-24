<?php

namespace App\Tests\Functional\Admin;

use App\Entity\OffreVoyage;
use App\Enum\StatutOffre;
use App\Tests\Functional\ComptesDeTestTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class OffreAdminTest extends WebTestCase
{
    use CatalogueDeTestTrait;
    use ComptesDeTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->loginUser($this->creerAdministrateur());
        $this->viderUploads();
    }

    protected function tearDown(): void
    {
        $this->viderUploads();
        parent::tearDown();
    }

    public function testCreationValideEnBrouillon(): void
    {
        $destination = $this->creerDestination();

        $this->soumettreNouvelleOffre([
            'offre_voyage[destination]' => (string) $destination->getId(),
        ], true);

        $offre = $this->em()->getRepository(OffreVoyage::class)->findOneBy(['titre' => 'Désert de Douz']);
        self::assertNotNull($offre);
        self::assertResponseRedirects('/admin/offres/'.$offre->getId());
        self::assertSame(StatutOffre::BROUILLON, $offre->getStatut());
        self::assertSame('320.00', $offre->getPrix());
        self::assertNotNull($offre->getImage());
        self::assertFileExists($this->dossierUploads('offres').'/'.$offre->getImage());
    }

    public function testRetourAvantDepartRefuse(): void
    {
        $destination = $this->creerDestination();

        $this->soumettreNouvelleOffre([
            'offre_voyage[destination]' => (string) $destination->getId(),
            'offre_voyage[dateDepart]' => (new \DateTimeImmutable('+20 days'))->format('Y-m-d'),
            'offre_voyage[dateRetour]' => (new \DateTimeImmutable('+18 days'))->format('Y-m-d'),
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'La date de retour doit être après la date de départ.');
        self::assertNull($this->em()->getRepository(OffreVoyage::class)->findOneBy(['titre' => 'Désert de Douz']));
    }

    public function testRetourLeJourDuDepartRefuse(): void
    {
        $destination = $this->creerDestination();
        $jour = (new \DateTimeImmutable('+20 days'))->format('Y-m-d');

        $this->soumettreNouvelleOffre([
            'offre_voyage[destination]' => (string) $destination->getId(),
            'offre_voyage[dateDepart]' => $jour,
            'offre_voyage[dateRetour]' => $jour,
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'La date de retour doit être après la date de départ.');
    }

    public function testPrixNulEtPlacesNegativesRefuses(): void
    {
        $destination = $this->creerDestination();

        $this->soumettreNouvelleOffre([
            'offre_voyage[destination]' => (string) $destination->getId(),
            'offre_voyage[prix]' => '0',
            'offre_voyage[placesDisponibles]' => '-1',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Le prix doit être supérieur à 0.');
        self::assertSelectorTextContains('body', 'Le nombre de places ne peut pas être négatif.');
    }

    public function testFiltreParStatutEtDestination(): void
    {
        $tozeur = $this->creerDestination('Tozeur');
        $bizerte = $this->creerDestination('Bizerte');
        $this->creerOffre($tozeur, titre: 'Offre Tozeur');
        $publiee = $this->creerOffre($bizerte, titre: 'Offre Bizerte publiée');
        $publiee->setStatut(StatutOffre::PUBLIEE);
        $this->creerOffre($bizerte, titre: 'Offre Bizerte brouillon');

        $this->client->request('GET', '/admin/offres?statut=PUBLIEE&destination='.$bizerte->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table', 'Offre Bizerte publiée');
        self::assertSelectorTextNotContains('table', 'Offre Bizerte brouillon');
        self::assertSelectorTextNotContains('table', 'Offre Tozeur');
    }

    public function testPublicationRefuseeSiDepartPasse(): void
    {
        $offre = $this->creerOffre($this->creerDestination(), '-2 days');

        $crawler = $this->client->request('GET', '/admin/offres/'.$offre->getId());
        self::assertSelectorTextContains('.alert-warning', 'ne peut pas être publiée');
        self::assertCount(0, $crawler->selectButton('Publier'));
    }

    public function testPublicationRefuseeCoteServeurSiLeDepartEstDevenuPasse(): void
    {
        $offre = $this->creerOffre($this->creerDestination());

        // Page ouverte quand l'offre était publiable, dates modifiées entre-temps.
        $formulaire = $this->client->request('GET', '/admin/offres/'.$offre->getId())->selectButton('Publier')->form();
        $offre->setDateDepart(new \DateTimeImmutable('-2 days'))->setDateRetour(new \DateTimeImmutable('+1 day'));
        $this->em()->flush();

        $this->client->submit($formulaire);
        self::assertResponseRedirects('/admin/offres/'.$offre->getId());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'sa date de départ doit être dans le futur');
        $this->em()->clear();
        self::assertSame(StatutOffre::BROUILLON, $this->em()->find(OffreVoyage::class, $offre->getId())->getStatut());
    }

    public function testPublierPuisArchiver(): void
    {
        $offre = $this->creerOffre($this->creerDestination());

        $crawler = $this->client->request('GET', '/admin/offres/'.$offre->getId());
        $this->client->submit($crawler->selectButton('Publier')->form());
        self::assertResponseRedirects('/admin/offres/'.$offre->getId());
        $this->em()->clear();
        self::assertSame(StatutOffre::PUBLIEE, $this->em()->find(OffreVoyage::class, $offre->getId())->getStatut());

        $crawler = $this->client->request('GET', '/admin/offres/'.$offre->getId());
        $this->client->submit($crawler->selectButton('Archiver')->form());
        $this->em()->clear();
        self::assertSame(StatutOffre::ARCHIVEE, $this->em()->find(OffreVoyage::class, $offre->getId())->getStatut());
    }

    public function testSuppressionRefuseeSiReservationsEtArchivagePropose(): void
    {
        $offre = $this->creerOffre($this->creerDestination());
        $voyageur = $this->creerVoyageur();

        // Page ouverte avant l'arrivée de la réservation : le bouton Supprimer y figure encore.
        $formulaire = $this->client->request('GET', '/admin/offres/'.$offre->getId())->selectButton('Supprimer')->form();
        $this->creerReservation($offre, $voyageur);

        $this->client->submit($formulaire);
        self::assertResponseRedirects('/admin/offres/'.$offre->getId());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Impossible de supprimer « Oasis et chotts » : elle a 1 réservation. Archivez-la plutôt');
        self::assertSelectorTextContains('.alert-info', 'Archivez-la pour la retirer du catalogue.');
        self::assertCount(0, $this->client->getCrawler()->selectButton('Supprimer'));
        self::assertCount(1, $this->client->getCrawler()->selectButton('Archiver'));
        $this->em()->clear();
        self::assertNotNull($this->em()->find(OffreVoyage::class, $offre->getId()));
    }

    public function testSuppressionSansReservation(): void
    {
        $offre = $this->creerOffre($this->creerDestination());
        $id = $offre->getId();

        $crawler = $this->client->request('GET', '/admin/offres/'.$id);
        $this->client->submit($crawler->selectButton('Supprimer')->form());

        self::assertResponseRedirects('/admin/offres');
        $this->em()->clear();
        self::assertNull($this->em()->find(OffreVoyage::class, $id));
    }

    public function testLeTypeEstUneListeDeroulanteAvecLesPacks(): void
    {
        $crawler = $this->client->request('GET', '/admin/offres/nouvelle');

        self::assertSelectorExists('select[name="offre_voyage[type]"] optgroup[label="Packs"] option[value="Voyage de noces"]');
        self::assertSelectorExists('select[name="offre_voyage[type]"] optgroup[label="Types"] option[value="City break"]');
        self::assertCount(10, $crawler->filter('select[name="offre_voyage[type]"] option[value!=""]'));
    }

    public function testTypeHorsListeRefuseCoteServeur(): void
    {
        $destination = $this->creerDestination();
        $crawler = $this->client->request('GET', '/admin/offres/nouvelle');
        $form = $crawler->selectButton('Créer l\'offre')->form();
        $valeurs = $form->getPhpValues();
        $valeurs['offre_voyage'] = [
            'titre' => 'Désert de Douz',
            'destination' => (string) $destination->getId(),
            'type' => 'Pack inventé',
            'description' => 'Deux nuits sous tente dans le Sahara.',
            'prix' => '320',
            'dateDepart' => (new \DateTimeImmutable('+20 days'))->format('Y-m-d'),
            'dateRetour' => (new \DateTimeImmutable('+23 days'))->format('Y-m-d'),
            'placesDisponibles' => '10',
        ] + $valeurs['offre_voyage'];

        // Envoi direct : le navigateur ne proposerait pas cette valeur.
        $this->client->request('POST', '/admin/offres/nouvelle', $valeurs);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Choisissez un type de la liste.');
        self::assertNull($this->em()->getRepository(OffreVoyage::class)->findOneBy(['titre' => 'Désert de Douz']));
    }

    public function testTypeObligatoire(): void
    {
        $destination = $this->creerDestination();

        $this->soumettreNouvelleOffre([
            'offre_voyage[destination]' => (string) $destination->getId(),
            'offre_voyage[type]' => '',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Le type est obligatoire.');
    }

    public function testAncienTypeHorsListeConserveALaModification(): void
    {
        // creerOffre() utilise le type « Circuit », absent de la liste actuelle.
        $offre = $this->creerOffre($this->creerDestination());

        $crawler = $this->client->request('GET', '/admin/offres/'.$offre->getId().'/modifier');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('select[name="offre_voyage[type]"] optgroup[label="Ancien type"] option[value="Circuit"][selected]');

        $this->client->submit($crawler->selectButton('Enregistrer')->form(['offre_voyage[titre]' => 'Oasis et chotts, nouvelle édition']));

        self::assertResponseRedirects('/admin/offres/'.$offre->getId());
        $this->em()->clear();
        $offre = $this->em()->getRepository(OffreVoyage::class)->find($offre->getId());
        self::assertSame('Circuit', $offre->getType());
        self::assertSame('Oasis et chotts, nouvelle édition', $offre->getTitre());
    }

    public function testUnAncienTypeNEstPasProposeAUneAutreOffre(): void
    {
        $offre = $this->creerOffre($this->creerDestination());
        $offre->setType('Séjour');
        $this->em()->flush();

        $this->client->request('GET', '/admin/offres/'.$offre->getId().'/modifier');

        self::assertSelectorNotExists('optgroup[label="Ancien type"]');
    }

    /**
     * @param array<string, string> $valeurs
     */
    private function soumettreNouvelleOffre(array $valeurs, bool $avecImage = false): void
    {
        $crawler = $this->client->request('GET', '/admin/offres/nouvelle');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[name*="statut"]');

        $form = $crawler->selectButton('Créer l\'offre')->form($valeurs + [
            'offre_voyage[titre]' => 'Désert de Douz',
            'offre_voyage[type]' => 'Aventure',
            'offre_voyage[description]' => 'Deux nuits sous tente dans le Sahara.',
            'offre_voyage[prix]' => '320',
            'offre_voyage[dateDepart]' => (new \DateTimeImmutable('+20 days'))->format('Y-m-d'),
            'offre_voyage[dateRetour]' => (new \DateTimeImmutable('+23 days'))->format('Y-m-d'),
            'offre_voyage[placesDisponibles]' => '10',
        ]);
        if ($avecImage) {
            $form['offre_voyage[nouvelleImage]']->upload($this->imagePng());
        }
        $this->client->submit($form);
    }
}
