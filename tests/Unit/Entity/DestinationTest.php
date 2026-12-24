<?php

namespace App\Tests\Unit\Entity;

use App\Entity\Destination;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DestinationTest extends TestCase
{
    public function testSansImageRenvoieUnTableauVideEtAucuneImagePrincipale(): void
    {
        $destination = new Destination();

        self::assertSame([], $destination->getImages());
        self::assertNull($destination->getImagePrincipale());
    }

    public function testSetImagesStockeLesNomsSepares(): void
    {
        $destination = (new Destination())->setImages(['image1.jpg', 'image2.jpg']);

        self::assertSame('image1.jpg;image2.jpg', $this->valeurStockee($destination));
        self::assertSame(['image1.jpg', 'image2.jpg'], $destination->getImages());
        self::assertSame('image1.jpg', $destination->getImagePrincipale());
    }

    public function testSetImagesIgnoreLesEntreesVidesEtLesEspaces(): void
    {
        $destination = (new Destination())->setImages(['', '  image1.jpg ', '   ', 'image2.jpg']);

        self::assertSame('image1.jpg;image2.jpg', $this->valeurStockee($destination));
        self::assertSame('image1.jpg', $destination->getImagePrincipale());
    }

    public function testSetImagesAvecUnTableauVideStockeNull(): void
    {
        $destination = (new Destination())
            ->setImages(['image1.jpg'])
            ->setImages([]);

        self::assertNull($this->valeurStockee($destination));
        self::assertSame([], $destination->getImages());
        self::assertNull($destination->getImagePrincipale());
    }

    /**
     * @param list<string> $attendu
     */
    #[DataProvider('chainesStockees')]
    public function testGetImagesLitLaChaineStockee(?string $stocke, array $attendu): void
    {
        $destination = new Destination();
        (new \ReflectionProperty(Destination::class, 'images'))->setValue($destination, $stocke);

        self::assertSame($attendu, $destination->getImages());
        self::assertSame($attendu[0] ?? null, $destination->getImagePrincipale());
    }

    /**
     * @return iterable<string, array{?string, list<string>}>
     */
    public static function chainesStockees(): iterable
    {
        yield 'null' => [null, []];
        yield 'chaîne vide' => ['', []];
        yield 'espaces seulement' => ['   ', []];
        yield 'une image' => ['plage.jpg', ['plage.jpg']];
        yield 'plusieurs images' => ['a.jpg;b.jpg;c.jpg', ['a.jpg', 'b.jpg', 'c.jpg']];
        yield 'séparateurs en trop' => [';a.jpg;;b.jpg;', ['a.jpg', 'b.jpg']];
        yield 'espaces autour' => [' a.jpg ; b.jpg ', ['a.jpg', 'b.jpg']];
    }

    private function valeurStockee(Destination $destination): ?string
    {
        return (new \ReflectionProperty(Destination::class, 'images'))->getValue($destination);
    }
}
