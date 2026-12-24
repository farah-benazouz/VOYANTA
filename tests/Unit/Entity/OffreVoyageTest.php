<?php

namespace App\Tests\Unit\Entity;

use App\Entity\Destination;
use App\Entity\OffreVoyage;
use App\Enum\StatutOffre;
use PHPUnit\Framework\TestCase;

final class OffreVoyageTest extends TestCase
{
    private const MAINTENANT = '2027-03-10 15:30:00';

    public function testUneNouvelleOffreEstUnBrouillonNonReservable(): void
    {
        $offre = new OffreVoyage();

        self::assertSame(StatutOffre::BROUILLON, $offre->getStatut());
        self::assertFalse($offre->estReservable($this->maintenant()));
    }

    public function testOffrePublieeDisponibleAvecPlacesEtDepartFuturEstReservable(): void
    {
        self::assertTrue($this->offreReservable()->estReservable($this->maintenant()));
    }

    public function testOffreEnBrouillonNestPasReservable(): void
    {
        $offre = $this->offreReservable()->setStatut(StatutOffre::BROUILLON);

        self::assertFalse($offre->estReservable($this->maintenant()));
    }

    public function testOffreArchiveeNestPasReservable(): void
    {
        $offre = $this->offreReservable()->setStatut(StatutOffre::ARCHIVEE);

        self::assertFalse($offre->estReservable($this->maintenant()));
    }

    public function testOffreIndisponibleNestPasReservable(): void
    {
        $offre = $this->offreReservable()->setDisponibilite(false);

        self::assertFalse($offre->estReservable($this->maintenant()));
    }

    public function testOffreSansPlaceNestPasReservable(): void
    {
        $offre = $this->offreReservable()->setPlacesDisponibles(0);

        self::assertFalse($offre->estReservable($this->maintenant()));
    }

    public function testOffreSansNombreDePlacesNestPasReservable(): void
    {
        $offre = (new OffreVoyage())
            ->setStatut(StatutOffre::PUBLIEE)
            ->setDisponibilite(true)
            ->setDateDepart(new \DateTimeImmutable('2027-04-01'));

        self::assertFalse($offre->estReservable($this->maintenant()));
    }

    public function testOffreSansDateDeDepartNestPasReservable(): void
    {
        $offre = (new OffreVoyage())
            ->setStatut(StatutOffre::PUBLIEE)
            ->setDisponibilite(true)
            ->setPlacesDisponibles(10);

        self::assertFalse($offre->estReservable($this->maintenant()));
    }

    public function testDepartAujourdhuiNestPasReservable(): void
    {
        $offre = $this->offreReservable()->setDateDepart(new \DateTimeImmutable('2027-03-10'));

        self::assertFalse($offre->estReservable($this->maintenant()));
    }

    public function testDepartPasseNestPasReservable(): void
    {
        $offre = $this->offreReservable()->setDateDepart(new \DateTimeImmutable('2027-03-01'));

        self::assertFalse($offre->estReservable($this->maintenant()));
    }

    public function testDepartLeLendemainEstReservable(): void
    {
        $offre = $this->offreReservable()->setDateDepart(new \DateTimeImmutable('2027-03-11'));

        self::assertTrue($offre->estReservable($this->maintenant()));
    }

    public function testSansDateFournieUtiliseLaDateDuJour(): void
    {
        $offre = $this->offreReservable()->setDateDepart(new \DateTimeImmutable('+1 year'));
        self::assertTrue($offre->estReservable());

        $offre->setDateDepart(new \DateTimeImmutable('-1 day'));
        self::assertFalse($offre->estReservable());
    }

    public function testImageAfficheeUtiliseLImageDeLOffre(): void
    {
        $offre = $this->offreReservable()->setImage('offre.jpg');

        self::assertSame('offre.jpg', $offre->getImageAffichee());
    }

    public function testImageAfficheeUtiliseLImagePrincipaleDeLaDestinationSiLOffreNEnAPas(): void
    {
        $offre = $this->offreReservable()->setImage('   ');

        self::assertNull($offre->getImage());
        self::assertSame('destination1.jpg', $offre->getImageAffichee());
    }

    public function testImageAfficheeNulleSansAucuneImage(): void
    {
        self::assertNull((new OffreVoyage())->getImageAffichee());
    }

    public function testBrouillonAvecDepartFuturEstPubliable(): void
    {
        $offre = $this->offreReservable()->setStatut(StatutOffre::BROUILLON);

        self::assertTrue($offre->estPubliable($this->maintenant()));
    }

    public function testOffreArchiveeAvecDepartFuturPeutEtreRepubliee(): void
    {
        $offre = $this->offreReservable()->setStatut(StatutOffre::ARCHIVEE);

        self::assertTrue($offre->estPubliable($this->maintenant()));
    }

    public function testOffreDejaPublieeNEstPasPubliable(): void
    {
        self::assertFalse($this->offreReservable()->estPubliable($this->maintenant()));
    }

    public function testOffreAvecDepartPasseOuAujourdHuiNEstPasPubliable(): void
    {
        $offre = $this->offreReservable()->setStatut(StatutOffre::BROUILLON);

        $offre->setDateDepart($this->maintenant()->modify('-1 day'));
        self::assertFalse($offre->estPubliable($this->maintenant()));

        $offre->setDateDepart($this->maintenant()->setTime(0, 0));
        self::assertFalse($offre->estPubliable($this->maintenant()));
    }

    public function testOffreSansDateDeDepartNEstPasPubliable(): void
    {
        self::assertFalse((new OffreVoyage())->estPubliable($this->maintenant()));
    }

    public function testDepartProcheA14JoursMaisPasA15(): void
    {
        $offre = $this->offreReservable();

        self::assertTrue($offre->setDateDepart(new \DateTimeImmutable('2027-03-24'))->estDepartProche($this->maintenant()));
        self::assertFalse($offre->setDateDepart(new \DateTimeImmutable('2027-03-25'))->estDepartProche($this->maintenant()));
    }

    public function testPasDeDepartProcheSiLOffreNEstPasReservable(): void
    {
        $offre = $this->offreReservable()->setDateDepart(new \DateTimeImmutable('2027-03-20'));

        self::assertFalse((clone $offre)->setPlacesDisponibles(0)->estDepartProche($this->maintenant()));
        self::assertFalse((clone $offre)->setStatut(StatutOffre::BROUILLON)->estDepartProche($this->maintenant()));
        self::assertFalse((clone $offre)->setDateDepart(new \DateTimeImmutable('2027-03-10'))->estDepartProche($this->maintenant()));
    }

    public function testDeuxVoyageursProposesPourUnVoyageDeNoces(): void
    {
        $offre = $this->offreReservable()->setType('Voyage de noces');
        self::assertSame(2, $offre->getNombreVoyageursParDefaut());

        self::assertSame(1, $offre->setPlacesDisponibles(1)->getNombreVoyageursParDefaut());
        self::assertSame(1, $this->offreReservable()->setType('Famille')->getNombreVoyageursParDefaut());
    }

    private function offreReservable(): OffreVoyage
    {
        $destination = (new Destination())->setImages(['destination1.jpg', 'destination2.jpg']);

        return (new OffreVoyage())
            ->setStatut(StatutOffre::PUBLIEE)
            ->setDisponibilite(true)
            ->setPlacesDisponibles(10)
            ->setDateDepart(new \DateTimeImmutable('2027-04-01'))
            ->setDateRetour(new \DateTimeImmutable('2027-04-08'))
            ->setDestination($destination);
    }

    private function maintenant(): \DateTimeImmutable
    {
        return new \DateTimeImmutable(self::MAINTENANT);
    }
}
