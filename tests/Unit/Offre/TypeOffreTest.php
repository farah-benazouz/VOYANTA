<?php

namespace App\Tests\Unit\Offre;

use App\Offre\TypeOffre;
use PHPUnit\Framework\TestCase;

final class TypeOffreTest extends TestCase
{
    public function testListeDesPacksEtDesTypesClassiques(): void
    {
        self::assertSame(
            ['VIP', 'Réveillon', 'Voyage de noces', 'Famille', 'Bien-être', 'Aventure'],
            array_values(TypeOffre::packs()),
        );
        self::assertSame(['Séjour', 'Circuit culturel', 'Croisière', 'City break'], array_values(TypeOffre::classiques()));
        self::assertCount(10, TypeOffre::libelles());
    }

    public function testChaqueTypeAUneIconeEtUnePresentation(): void
    {
        foreach (TypeOffre::libelles() as $libelle) {
            self::assertNotNull(TypeOffre::icone($libelle), $libelle);
            self::assertNotSame('', (string) TypeOffre::presentation($libelle), $libelle);
        }
    }

    public function testPackEtTypeHorsListe(): void
    {
        self::assertTrue(TypeOffre::estPack('Bien-être'));
        self::assertFalse(TypeOffre::estPack('Croisière'));
        self::assertTrue(TypeOffre::existe('Croisière'));
        self::assertFalse(TypeOffre::existe('Randonnée'));
        self::assertNull(TypeOffre::icone('Randonnée'));
    }

    public function testLibelleDuPackDepuisLaCleDeLAdresse(): void
    {
        self::assertSame('Voyage de noces', TypeOffre::libelleDuPack('voyage-de-noces'));
        self::assertNull(TypeOffre::libelleDuPack('sejour'), 'Un type classique n\'est pas un pack.');
        self::assertNull(TypeOffre::libelleDuPack('inconnu'));
        self::assertNull(TypeOffre::libelleDuPack(null));
    }
}
