<?php

namespace App\Tests\Functional\Admin;

use App\Entity\Destination;
use App\Tests\Functional\ComptesDeTestTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class DestinationAdminTest extends WebTestCase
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

    public function testCreationValideAvecDeuxImages(): void
    {
        $crawler = $this->client->request('GET', '/admin/destinations/nouvelle');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[name*="noteMoyenne"]');

        $form = $crawler->selectButton('Créer la destination')->form([
            'destination[nom]' => 'Tabarka',
            'destination[ville]' => 'Tabarka',
            'destination[pays]' => 'Tunisie',
            'destination[categorie]' => $crawler->filter('[name="destination[categorie]"] option[value!=""]')->first()->attr('value'),
            'destination[description]' => 'Corail et forêts.',
        ]);
        $form['destination[nouvellesImages]'][0]->upload($this->imagePng());
        $this->client->submit($form);

        $destination = $this->em()->getRepository(Destination::class)->findOneBy(['nom' => 'Tabarka']);
        self::assertNotNull($destination);
        self::assertResponseRedirects('/admin/destinations/'.$destination->getId());
        self::assertCount(1, $destination->getImages());
        self::assertFileExists($this->dossierUploads('destinations').'/'.$destination->getImages()[0]);
        self::assertNull($destination->getNoteMoyenne());
    }

    public function testLaNoteMoyenneEnvoyeeEstIgnoree(): void
    {
        $destination = $this->creerDestination();
        $crawler = $this->client->request('GET', '/admin/destinations/'.$destination->getId().'/modifier');
        $form = $crawler->selectButton('Enregistrer')->form();

        $valeurs = $form->getPhpValues();
        $valeurs['destination']['noteMoyenne'] = '5';
        $this->client->request('POST', $form->getUri(), $valeurs);

        // Un champ inconnu fait échouer le formulaire : rien n'est enregistré.
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Ce formulaire ne doit pas contenir de champs supplémentaires');
        $this->em()->clear();
        self::assertNull($this->em()->find(Destination::class, $destination->getId())->getNoteMoyenne());
    }

    public function testRetraitDUneImageSupprimeSonFichierApresEnregistrement(): void
    {
        $destination = $this->creerDestination('Kairouan', ['a.png', 'b.png']);
        $dossier = $this->dossierUploads('destinations');

        $crawler = $this->client->request('GET', '/admin/destinations/'.$destination->getId().'/modifier');
        $form = $crawler->selectButton('Enregistrer')->form();
        $form['destination[imagesARetirer][0]']->tick();
        $this->client->submit($form);

        self::assertResponseRedirects('/admin/destinations/'.$destination->getId());
        $this->em()->clear();
        self::assertSame(['b.png'], $this->em()->find(Destination::class, $destination->getId())->getImages());
        self::assertFileDoesNotExist($dossier.'/a.png');
        self::assertFileExists($dossier.'/b.png');
    }

    public function testFormulaireInvalideNeSupprimeAucuneImage(): void
    {
        $destination = $this->creerDestination('Kairouan', ['a.png']);

        $crawler = $this->client->request('GET', '/admin/destinations/'.$destination->getId().'/modifier');
        $form = $crawler->selectButton('Enregistrer')->form(['destination[nom]' => '']);
        $form['destination[imagesARetirer][0]']->tick();
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertFileExists($this->dossierUploads('destinations').'/a.png');
    }

    public function testRechercheFiltreLaListe(): void
    {
        $this->creerDestination('Tozeur');
        $this->creerDestination('Bizerte');

        $this->client->request('GET', '/admin/destinations?q=biz');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table', 'Bizerte');
        self::assertSelectorTextNotContains('table', 'Tozeur');
    }

    public function testSuppressionRefuseeSiDesOffresSontRattachees(): void
    {
        $destination = $this->creerDestination('Tozeur', ['a.png']);
        $this->creerOffre($destination);

        $this->supprimer($destination);

        self::assertResponseRedirects('/admin/destinations/'.$destination->getId());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Impossible de supprimer « Tozeur » : 1 offre y est rattachée.');
        $this->em()->clear();
        self::assertNotNull($this->em()->find(Destination::class, $destination->getId()));
        self::assertFileExists($this->dossierUploads('destinations').'/a.png');
    }

    public function testSuppressionSansOffreRetireLesImages(): void
    {
        $destination = $this->creerDestination('Tozeur', ['a.png']);
        $id = $destination->getId();

        $this->supprimer($destination);

        self::assertResponseRedirects('/admin/destinations');
        $this->em()->clear();
        self::assertNull($this->em()->find(Destination::class, $id));
        self::assertFileDoesNotExist($this->dossierUploads('destinations').'/a.png');
    }

    public function testSuppressionAvecJetonInvalideRefusee(): void
    {
        $destination = $this->creerDestination();

        $this->client->request('POST', '/admin/destinations/'.$destination->getId().'/supprimer', ['_token' => 'faux']);

        $this->em()->clear();
        self::assertNotNull($this->em()->find(Destination::class, $destination->getId()));
    }

    private function supprimer(Destination $destination): void
    {
        $crawler = $this->client->request('GET', '/admin/destinations/'.$destination->getId());
        $this->client->submit($crawler->selectButton('Supprimer')->form());
    }
}
