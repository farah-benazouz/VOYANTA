<?php

/*
 * Annule une réservation dans un processus PHP séparé, avec sa propre connexion à la base de test.
 * Utilisé par AnnulationConcurrenteTest pour lancer deux annulations en même temps.
 *
 * Usage : php tests/Integration/bin/annuler_reservation.php <id de la réservation>
 */

use App\Entity\Reservation;
use App\Kernel;
use App\Service\ReservationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__, 3).'/vendor/autoload.php';

$_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'test';
(new Dotenv())->bootEnv(dirname(__DIR__, 3).'/.env');

$kernel = new Kernel('test', false);
$kernel->boot();
$conteneur = $kernel->getContainer()->get('test.service_container');

$reservation = $conteneur->get(EntityManagerInterface::class)->find(Reservation::class, (int) ($argv[1] ?? 0));
if ($reservation === null) {
    fwrite(STDERR, "Réservation introuvable.\n");
    exit(1);
}

try {
    $conteneur->get(ReservationService::class)->annuler($reservation);
} catch (Throwable $e) {
    fwrite(STDERR, $e::class.' : '.$e->getMessage()."\n");
    exit(1);
}

echo "OK\n";
