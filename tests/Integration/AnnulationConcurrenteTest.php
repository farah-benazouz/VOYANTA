<?php

namespace App\Tests\Integration;

use App\Entity\OffreVoyage;
use App\Entity\Paiement;
use App\Entity\Reservation;
use App\Enum\StatutPaiement;
use App\Enum\StatutReservation;
use App\Tests\Functional\ComptesDeTestTrait;
use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Process\Process;

/**
 * Deux annulations simultanées de réservations confirmées du même paiement et de la même offre.
 *
 * Chaque annulation tourne dans son propre processus PHP, donc sur sa propre connexion. Une troisième
 * connexion verrouille le paiement le temps que les deux transactions aient lu leurs données et attendent
 * ce verrou : la seconde à passer doit alors relire l'état laissé par la première, pas son ancienne lecture.
 *
 * Les données doivent être visibles des autres connexions : ce test les enregistre réellement
 * (pas de transaction annulée) et les supprime à la fin.
 */
#[SkipDatabaseRollback]
final class AnnulationConcurrenteTest extends KernelTestCase
{
    use ComptesDeTestTrait;
    use ReservationDeTestTrait;

    private const DELAI_SECONDES = 20;

    public function testDeuxAnnulationsSimultaneesRendentToutesLesPlaces(): void
    {
        self::bootKernel();
        $voyageur = $this->creerVoyageur('concurrence.'.bin2hex(random_bytes(4)).'@voyanta.test');
        $offre = $this->offrePubliee(prix: '100.00', places: 10, titre: 'Offre de test concurrente');
        $ids = ['voyageur' => $voyageur->getId(), 'offre' => $offre->getId(), 'destination' => $offre->getDestination()->getId()];

        try {
            $premiere = $this->reservations()->reserver($offre, $voyageur, 2);
            $seconde = $this->reservations()->reserver($offre, $voyageur, 3);
            $paiement = $this->payer($voyageur, [$premiere, $seconde]);
            $ids += ['premiere' => $premiere->getId(), 'seconde' => $seconde->getId(), 'paiement' => $paiement->getId()];
            self::assertSame(5, $this->relire($offre)->getPlacesDisponibles());

            $verrou = $this->nouvelleConnexion();
            $verrou->beginTransaction();
            $processus = [];
            $verrou->fetchOne('SELECT id FROM paiement WHERE id = ? FOR UPDATE', [$ids['paiement']]);

            foreach ([$ids['premiere'], $ids['seconde']] as $id) {
                $p = new Process([\PHP_BINARY, 'tests/Integration/bin/annuler_reservation.php', (string) $id], static::getContainer()->getParameter('kernel.project_dir'));
                $p->setTimeout(self::DELAI_SECONDES * 3);
                $p->start();
                $processus[] = $p;
            }

            $this->attendreDeuxTransactionsBloquees($verrou, $processus, $ids['paiement']);
            $verrou->commit();
            $verrou->close();

            foreach ($processus as $p) {
                $p->wait();
                self::assertTrue($p->isSuccessful(), 'Annulation refusée : '.$p->getErrorOutput().$p->getOutput());
            }

            $this->em()->clear();
            self::assertSame(10, $this->em()->find(OffreVoyage::class, $ids['offre'])->getPlacesDisponibles(), 'Toutes les places sont rendues.');
            self::assertSame(StatutReservation::ANNULEE, $this->em()->find(Reservation::class, $ids['premiere'])->getStatut());
            self::assertSame(StatutReservation::ANNULEE, $this->em()->find(Reservation::class, $ids['seconde'])->getStatut());
            $paiement = $this->em()->find(Paiement::class, $ids['paiement']);
            self::assertSame(StatutPaiement::REMBOURSE, $paiement->getStatut());
            self::assertSame('500.00', $paiement->getMontantRembourse());
        } finally {
            if (isset($verrou) && $verrou->isTransactionActive()) {
                $verrou->rollBack();
            }
            foreach ($processus ?? [] as $p) {
                $p->stop(0);
            }
            $this->nettoyer($ids);
        }
    }

    /**
     * Attend que les deux processus soient bloqués sur le verrou du paiement.
     * MariaDB 10.4 n'expose pas toujours ces attentes dans INNODB_TRX : on lit la liste des requêtes en cours.
     *
     * @param list<Process> $processus
     */
    private function attendreDeuxTransactionsBloquees(Connection $connexion, array $processus, int $idPaiement): void
    {
        $limite = microtime(true) + self::DELAI_SECONDES;
        while (microtime(true) < $limite) {
            $bloquees = (int) $connexion->fetchOne(
                "SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE id <> CONNECTION_ID() AND info LIKE ? AND info LIKE '%FOR UPDATE'",
                ['%FROM paiement t0 WHERE t0.id = '.$idPaiement.' %'],
            );
            if ($bloquees >= 2) {
                return;
            }
            foreach ($processus as $p) {
                if (!$p->isRunning()) {
                    self::fail('Une annulation s\'est terminée sans attendre le verrou : '.$p->getErrorOutput().$p->getOutput());
                }
            }
            usleep(50_000);
        }

        self::fail('Les deux annulations n\'ont pas atteint le verrou du paiement à temps.');
    }

    private function nouvelleConnexion(): Connection
    {
        $parametres = $this->em()->getConnection()->getParams();
        unset($parametres['dama.connection_key']);

        return DriverManager::getConnection($parametres);
    }

    /**
     * Supprime les données enregistrées par le test, même s'il a échoué en cours de route.
     *
     * @param array<string, int|null> $ids
     */
    private function nettoyer(array $ids): void
    {
        $this->em()->clear();
        $connexion = $this->em()->getConnection();
        if (isset($ids['offre'])) {
            $connexion->executeStatement('DELETE FROM reservation WHERE offre_voyage_id = ?', [$ids['offre']]);
            $connexion->executeStatement('DELETE FROM offre_voyage WHERE id = ?', [$ids['offre']]);
        }
        if (isset($ids['paiement'])) {
            $connexion->executeStatement('DELETE FROM paiement WHERE id = ?', [$ids['paiement']]);
        }
        if (isset($ids['destination'])) {
            $connexion->executeStatement('DELETE FROM destination WHERE id = ?', [$ids['destination']]);
        }
        if (isset($ids['voyageur'])) {
            $connexion->executeStatement('DELETE FROM utilisateur WHERE id = ?', [$ids['voyageur']]);
        }
    }
}
