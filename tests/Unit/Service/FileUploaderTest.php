<?php

namespace App\Tests\Unit\Service;

use App\Service\FileUploader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class FileUploaderTest extends TestCase
{
    // Image PNG de 1 x 1 pixel.
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private string $racine;
    private FileUploader $uploader;

    protected function setUp(): void
    {
        $this->racine = sys_get_temp_dir().'/voyanta-uploads-'.bin2hex(random_bytes(4));
        $this->uploader = new FileUploader($this->racine);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->racine);
    }

    public function testEnregistreLImageSousUnNomGenere(): void
    {
        $nom = $this->uploader->upload($this->fichier(base64_decode(self::PNG), 'Ma Photo de Vacances.png'), FileUploader::PHOTOS);

        self::assertMatchesRegularExpression('/^[a-f0-9]{32}\.png$/', $nom);
        self::assertFileExists($this->racine.'/photos/'.$nom);
    }

    public function testDeuxEnvoisNeProduisentJamaisLeMemeNom(): void
    {
        $premier = $this->uploader->upload($this->fichier(base64_decode(self::PNG), 'a.png'), FileUploader::OFFRES);
        $second = $this->uploader->upload($this->fichier(base64_decode(self::PNG), 'a.png'), FileUploader::OFFRES);

        self::assertNotSame($premier, $second);
    }

    public function testRefuseUnFichierQuiNEstPasUneImageMemeAvecUneExtensionDImage(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->uploader->upload($this->fichier('<?php echo "pirate";', 'photo.jpg'), FileUploader::PHOTOS);
    }

    public function testRefuseUnDossierInconnu(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->uploader->upload($this->fichier(base64_decode(self::PNG), 'a.png'), '../config');
    }

    public function testSupprimerRetireLeFichier(): void
    {
        $nom = $this->uploader->upload($this->fichier(base64_decode(self::PNG), 'a.png'), FileUploader::DESTINATIONS);

        $this->uploader->supprimer($nom, FileUploader::DESTINATIONS);

        self::assertFileDoesNotExist($this->racine.'/destinations/'.$nom);
    }

    public function testSupprimerNeSortPasDuDossier(): void
    {
        mkdir($this->racine.'/photos', 0777, true);
        file_put_contents($this->racine.'/secret.txt', 'ne pas supprimer');

        $this->uploader->supprimer('../secret.txt', FileUploader::PHOTOS);
        $this->uploader->supprimer(null, FileUploader::PHOTOS);
        $this->uploader->supprimer('', FileUploader::PHOTOS);

        self::assertFileExists($this->racine.'/secret.txt');
    }

    private function fichier(string $contenu, string $nomOriginal): UploadedFile
    {
        $chemin = tempnam(sys_get_temp_dir(), 'vy');
        file_put_contents($chemin, $contenu);

        return new UploadedFile($chemin, $nomOriginal, null, null, true);
    }
}
