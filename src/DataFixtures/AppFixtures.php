<?php

namespace App\DataFixtures;

use App\Entity\Administrateur;
use App\Entity\Avis;
use App\Entity\Destination;
use App\Entity\Favori;
use App\Entity\OffreVoyage;
use App\Entity\Paiement;
use App\Entity\Reservation;
use App\Entity\Utilisateur;
use App\Entity\Voyageur;
use App\Enum\CategorieDestination;
use App\Enum\ModePaiement;
use App\Enum\StatutOffre;
use App\Enum\StatutPaiement;
use App\Enum\StatutReservation;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Données de démonstration, avec des dates relatives au jour du chargement.
 *
 * Comptes (mot de passe commun : Voyanta@2026) :
 * - admin@voyanta.test (Administrateur)
 * - amira@voyanta.test, youssef@voyanta.test, lina@voyanta.test (Voyageurs)
 *
 * Les places disponibles des offres tiennent déjà compte des réservations confirmées (RG08).
 */
final class AppFixtures extends Fixture
{
    public const MOT_DE_PASSE = 'Voyanta@2026';

    /**
     * Photos supplémentaires d'une destination (src/DataFixtures/images/destinations/),
     * après la photo principale <slug>.jpg.
     */
    private const PHOTOS_SUPPLEMENTAIRES = ['djerba' => ['djerba-2.jpg']];

    /**
     * Descriptions des offres de pack : ce qui est inclus y est écrit en toutes lettres.
     */
    private const DESCRIPTIONS_PACKS = [
        'santorin-vip' => "Six jours sur l'île de Santorin, avec un service sur mesure.\n\n"
            ."Inclus : suite avec vue sur la caldeira, transferts privés entre l'aéroport et l'hôtel, "
            ."croisière privée au coucher du soleil, dîner gastronomique le premier soir et un accompagnateur disponible pendant tout le séjour.",
        'paris-reveillon' => "Quatre nuits à Paris pour fêter la nouvelle année, du 29 décembre au 2 janvier.\n\n"
            ."Inclus : hôtel en centre-ville avec petit déjeuner, dîner du réveillon le 31 décembre, "
            ."croisière sur la Seine, transferts depuis la gare ou l'aéroport à l'arrivée et au départ.",
        'djerba-bien-etre' => "Sept jours de repos à Djerba, entre plage et soins.\n\n"
            ."Inclus : hôtel avec spa en pension complète, un soin par jour, accès libre au hammam et à la piscine, "
            ."séance de yoga chaque matin et transferts entre l'aéroport et l'hôtel.",
    ];

    private \DateTimeImmutable $aujourdhui;

    public function __construct(
        private readonly UserPasswordHasherInterface $hasher,
        #[Autowire('%app.dossier_uploads%')]
        private readonly string $dossierUploads,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $this->aujourdhui = new \DateTimeImmutable('today');
        $this->copierImagesDeDemonstration();

        $voyageurs = $this->chargerUtilisateurs($manager);
        $destinations = $this->chargerDestinations($manager);
        $offres = $this->chargerOffres($manager, $destinations);
        $this->chargerReservations($manager, $voyageurs, $offres);
        $this->chargerFavoris($manager, $voyageurs, $offres);

        $manager->flush();

        $this->calculerNotesMoyennes($destinations);
        $manager->flush();
    }

    /**
     * @return array<string, Voyageur>
     */
    private function chargerUtilisateurs(ObjectManager $manager): array
    {
        $admin = (new Administrateur())
            ->setPoste('Responsable de la plateforme');
        $this->remplirCompte($admin, 'Ben Salah', 'Karim', 'admin@voyanta.test', '+216 70 000 001');
        $manager->persist($admin);

        $voyageurs = [];
        foreach ([
            'amira' => ['Trabelsi', 'Amira', '+216 20 111 222', 'Plage, culture', '3000.00'],
            'youssef' => ['Mansour', 'Youssef', '+216 22 333 444', 'Montagne, randonnée', '2500.00'],
            'lina' => ['Haddad', 'Lina', null, 'Nature, aventure', null],
        ] as $cle => [$nom, $prenom, $telephone, $preferences, $budget]) {
            $voyageur = (new Voyageur())
                ->setPreferences($preferences)
                ->setBudgetMax($budget);
            $this->remplirCompte($voyageur, $nom, $prenom, $cle.'@voyanta.test', $telephone);
            $manager->persist($voyageur);
            $voyageurs[$cle] = $voyageur;
        }

        return $voyageurs;
    }

    private function remplirCompte(Utilisateur $compte, string $nom, string $prenom, string $email, ?string $telephone): void
    {
        $compte->setNom($nom)
            ->setPrenom($prenom)
            ->setEmail($email)
            ->setTelephone($telephone)
            ->setMotDePasse($this->hasher->hashPassword($compte, self::MOT_DE_PASSE));
    }

    /**
     * @return array<string, Destination>
     */
    private function chargerDestinations(ObjectManager $manager): array
    {
        $donnees = [
            'djerba' => ['Djerba', 'Houmt Souk', 'Tunisie', CategorieDestination::PLAGE, '33.8076, 10.8451', 'L\'île des rêves : plages de sable fin, villages blancs et patrimoine millénaire.'],
            'chamonix' => ['Chamonix-Mont-Blanc', 'Chamonix', 'France', CategorieDestination::MONTAGNE, '45.9237, 6.8694', 'Au pied du Mont-Blanc, un terrain de jeu exceptionnel été comme hiver.'],
            'paris' => ['Paris', 'Paris', 'France', CategorieDestination::VILLE, '48.8566, 2.3522', 'Musées, quais de Seine et bistrots : la ville lumière à votre rythme.'],
            'rome' => ['Rome', 'Rome', 'Italie', CategorieDestination::CULTURE, '41.9028, 12.4964', 'Colisée, Forum et places baroques : trois mille ans d\'histoire à ciel ouvert.'],
            'santorin' => ['Santorin', 'Fira', 'Grèce', CategorieDestination::PLAGE, '36.3932, 25.4615', 'Falaises volcaniques, maisons blanches et couchers de soleil sur la caldeira.'],
            'douz' => ['Douz', 'Douz', 'Tunisie', CategorieDestination::AVENTURE, '33.4567, 9.0203', 'La porte du Sahara : dunes, méharées et nuits étoilées sous la tente.'],
            'reykjavik' => ['Islande', 'Reykjavik', 'Islande', CategorieDestination::NATURE, '64.1466, -21.9426', 'Geysers, glaciers et aurores boréales sur une terre de feu et de glace.'],
            'kyoto' => ['Kyoto', 'Kyoto', 'Japon', CategorieDestination::CULTURE, '35.0116, 135.7681', 'Temples, jardins zen et ruelles de Gion : le Japon des traditions.'],
        ];

        $destinations = [];
        foreach ($donnees as $slug => [$nom, $ville, $pays, $categorie, $localisation, $description]) {
            $destination = (new Destination())
                ->setNom($nom)
                ->setVille($ville)
                ->setPays($pays)
                ->setCategorie($categorie)
                ->setLocalisation($localisation)
                ->setDescription($description)
                ->setImages([$slug.'.jpg', ...(self::PHOTOS_SUPPLEMENTAIRES[$slug] ?? [])]);
            $manager->persist($destination);
            $destinations[$slug] = $destination;
        }

        return $destinations;
    }

    /**
     * @param array<string, Destination> $destinations
     *
     * @return array<string, OffreVoyage>
     */
    private function chargerOffres(ObjectManager $manager, array $destinations): array
    {
        $publiee = StatutOffre::PUBLIEE;

        // Réveillon : prochain 29 décembre situé à au moins 7 jours, retour le 2 janvier suivant.
        $departReveillon = $this->prochainDepartReveillon();
        $reveillon = (int) $this->aujourdhui->diff($departReveillon)->days;
        $retourReveillon = $departReveillon->setDate((int) $departReveillon->format('Y') + 1, 1, 2);
        $dureeReveillon = (int) $departReveillon->diff($retourReveillon)->days;

        // clé => [titre, destination, type, prix, départ (jours depuis aujourd'hui), durée (jours), places, statut, image, disponible]
        $donnees = [
            // Publiées, à venir
            'djerba-escapade' => ['Escapade à Djerba', 'djerba', 'Séjour', '890.00', 20, 7, 22, $publiee, 'djerba-escapade.jpg', true],
            'cyclades' => ['Croisière dans les Cyclades', 'santorin', 'Croisière', '2450.00', 45, 8, 16, $publiee, 'croisiere-cyclades.jpg', true],
            'mont-blanc' => ['Trek du Mont-Blanc', 'chamonix', 'Randonnée', '1350.00', 60, 6, 12, $publiee, 'trek-mont-blanc.jpg', true],
            'paris-weekend' => ['Week-end à Paris', 'paris', 'City break', '690.00', 12, 3, 30, $publiee, null, true],
            'rome-antique' => ['Rome antique', 'rome', 'Circuit culturel', '1190.00', 35, 5, 20, $publiee, null, true],
            'sahara' => ['Bivouac dans le Sahara', 'douz', 'Aventure', '980.00', 28, 4, 9, $publiee, 'bivouac-sahara.jpg', true],
            'aurores' => ['Aurores boréales en Islande', 'reykjavik', 'Nature', '2890.00', 75, 7, 14, $publiee, null, true],
            'kyoto-temples' => ['Kyoto et ses temples', 'kyoto', 'Circuit culturel', '3200.00', 90, 10, 18, $publiee, null, true],
            'santorin-duo' => ['Santorin en amoureux', 'santorin', 'Voyage de noces', '1690.00', 50, 5, 8, $publiee, null, true],
            'ski-chamonix' => ['Ski à Chamonix', 'chamonix', 'Sport d\'hiver', '1490.00', 40, 7, 20, $publiee, null, true],
            'djerba-famille' => ['Djerba en famille', 'djerba', 'Famille', '1290.00', 100, 10, 25, $publiee, null, true],
            'paris-gourmand' => ['Paris gourmand', 'paris', 'Gastronomie', '840.00', 65, 4, 12, $publiee, null, true],
            // Packs (description détaillée dans DESCRIPTIONS_PACKS)
            'santorin-vip' => ['Santorin VIP', 'santorin', 'VIP', '3890.00', 55, 6, 6, $publiee, null, true],
            'paris-reveillon' => ['Réveillon à Paris', 'paris', 'Réveillon', '1590.00', $reveillon, $dureeReveillon, 20, $publiee, null, true],
            'djerba-bien-etre' => ['Bien-être à Djerba', 'djerba', 'Bien-être', '1190.00', 33, 7, 14, $publiee, null, true],
            // Publiées mais complètes
            'rome-express' => ['Rome express', 'rome', 'City break', '590.00', 18, 3, 0, $publiee, null, true],
            'festival-sahara' => ['Festival international du Sahara', 'douz', 'Festival', '760.00', 22, 4, 0, $publiee, null, true],
            // Publiées mais passées (voyages terminés)
            'djerba-printemps' => ['Djerba au printemps', 'djerba', 'Séjour', '820.00', -40, 7, 4, $publiee, null, true],
            'paris-lumiere' => ['Paris lumière', 'paris', 'City break', '650.00', -25, 3, 6, $publiee, null, true],
            'islande-ete' => ['L\'Islande en été', 'reykjavik', 'Nature', '2490.00', -60, 8, 2, $publiee, null, true],
            // Brouillons
            'kyoto-automne' => ['Kyoto en automne', 'kyoto', 'Circuit culturel', '3450.00', 120, 12, 15, StatutOffre::BROUILLON, null, true],
            'islande-rando' => ['Randonnée sur les volcans d\'Islande', 'reykjavik', 'Randonnée', '2690.00', 110, 9, 10, StatutOffre::BROUILLON, null, true],
            // Archivée
            'santorin-hiver' => ['Santorin hors saison', 'santorin', 'Séjour', '990.00', 30, 5, 10, StatutOffre::ARCHIVEE, null, false],
        ];

        $offres = [];
        foreach ($donnees as $cle => [$titre, $destination, $type, $prix, $depart, $duree, $places, $statut, $image, $disponible]) {
            $dateDepart = $this->jour($depart);
            $offre = (new OffreVoyage())
                ->setTitre($titre)
                ->setType($type)
                ->setDescription(self::DESCRIPTIONS_PACKS[$cle] ?? sprintf(
                    '%s : %d jours à %s (%s). Hébergement, transferts sur place et accompagnement inclus.',
                    $titre,
                    $duree,
                    $destinations[$destination]->getVille(),
                    $destinations[$destination]->getPays(),
                ))
                ->setPrix($prix)
                ->setDateDepart($dateDepart)
                ->setDateRetour($dateDepart->modify(sprintf('+%d days', $duree)))
                ->setPlacesDisponibles($places)
                ->setStatut($statut)
                ->setImage($image)
                ->setDisponibilite($disponible);
            // addOffre() renseigne aussi la collection inverse, utilisée par calculerNotesMoyennes().
            $destinations[$destination]->addOffre($offre);
            $manager->persist($offre);
            $offres[$cle] = $offre;
        }

        return $offres;
    }

    /**
     * @param array<string, Voyageur>    $voyageurs
     * @param array<string, OffreVoyage> $offres
     */
    private function chargerReservations(ObjectManager $manager, array $voyageurs, array $offres): void
    {
        $confirmee = StatutReservation::CONFIRMEE;
        $enAttente = StatutReservation::EN_ATTENTE;
        $annulee = StatutReservation::ANNULEE;

        // Voyages terminés : réservations confirmées et payées, admissibles à un avis (RG11).
        $r1 = $this->reserver($manager, $voyageurs['amira'], $offres['djerba-printemps'], 2, $confirmee, -70);
        $r2 = $this->reserver($manager, $voyageurs['youssef'], $offres['paris-lumiere'], 1, $confirmee, -50);
        $r3 = $this->reserver($manager, $voyageurs['lina'], $offres['islande-ete'], 2, $confirmee, -95);
        $this->payer($manager, [$r1], ModePaiement::CARTE, StatutPaiement::PAYE);
        $this->payer($manager, [$r2], ModePaiement::PAYPAL, StatutPaiement::PAYE);
        $this->payer($manager, [$r3], ModePaiement::VIREMENT, StatutPaiement::PAYE);

        $this->donnerAvis($manager, $r1, 5, 'Séjour parfait : hôtel au calme, plage magnifique et excursion à Houmt Souk très réussie.', true);
        $this->donnerAvis($manager, $r2, 4, 'Très bon week-end, programme bien pensé. Hôtel un peu bruyant le samedi soir.', false);
        $this->donnerAvis($manager, $r3, 4, 'Paysages incroyables et guide passionné. Prévoir de bons vêtements de pluie.', true);

        // Un paiement qui couvre deux réservations du même voyageur.
        $r4 = $this->reserver($manager, $voyageurs['amira'], $offres['djerba-escapade'], 2, $confirmee, -6);
        $r5 = $this->reserver($manager, $voyageurs['amira'], $offres['sahara'], 1, $confirmee, -6);
        $this->payer($manager, [$r4, $r5], ModePaiement::CARTE, StatutPaiement::PAYE);

        // Confirmée et payée sur une offre désormais complète.
        $r6 = $this->reserver($manager, $voyageurs['lina'], $offres['rome-express'], 3, $confirmee, -10);
        $this->payer($manager, [$r6], ModePaiement::PAYPAL, StatutPaiement::PAYE);

        // En attente : sans paiement, puis avec un paiement échoué.
        $this->reserver($manager, $voyageurs['youssef'], $offres['cyclades'], 2, $enAttente, -1);
        $r8 = $this->reserver($manager, $voyageurs['lina'], $offres['rome-antique'], 1, $enAttente, -2);
        $this->payer($manager, [$r8], ModePaiement::CARTE, StatutPaiement::ECHOUE);

        // Annulées : l'une avait été payée puis remboursée, l'autre n'avait pas été payée.
        $r9 = $this->reserver($manager, $voyageurs['youssef'], $offres['paris-weekend'], 2, $annulee, -15);
        $this->payer($manager, [$r9], ModePaiement::VIREMENT, StatutPaiement::REMBOURSE);
        $this->reserver($manager, $voyageurs['amira'], $offres['aurores'], 1, $annulee, -20);
    }

    private function reserver(ObjectManager $manager, Voyageur $voyageur, OffreVoyage $offre, int $nombre, StatutReservation $statut, int $joursDepuisAujourdhui): Reservation
    {
        // Une réservation est toujours faite avant le départ.
        $date = $this->jour($joursDepuisAujourdhui)->setTime(10, 30);
        if ($date >= $offre->getDateDepart()) {
            $date = $offre->getDateDepart()->modify('-20 days')->setTime(10, 30);
        }

        $reservation = (new Reservation())
            ->setNombreVoyageurs($nombre)
            ->setMontantTotal(self::multiplier($offre->getPrix(), $nombre)) // RG06
            ->setStatut($statut)
            ->setDateReservation($date);
        $voyageur->addReservation($reservation);
        $offre->addReservation($reservation);
        $manager->persist($reservation);

        return $reservation;
    }

    /**
     * @param list<Reservation> $reservations
     */
    private function payer(ObjectManager $manager, array $reservations, ModePaiement $mode, StatutPaiement $statut): Paiement
    {
        $centimes = 0;
        foreach ($reservations as $reservation) {
            $centimes += self::enCentimes($reservation->getMontantTotal());
        }

        $paiement = (new Paiement())
            ->setModePaiement($mode)
            ->setStatut($statut)
            ->setMontant(self::depuisCentimes($centimes));

        // datePaiement seulement si le paiement a abouti (y compris s'il a été remboursé ensuite).
        if (\in_array($statut, [StatutPaiement::PAYE, StatutPaiement::REMBOURSE], true)) {
            $paiement->setDatePaiement($reservations[0]->getDateReservation()->modify('+1 hour'));
        }

        foreach ($reservations as $reservation) {
            $paiement->addReservation($reservation);
        }
        $manager->persist($paiement);

        return $paiement;
    }

    private function donnerAvis(ObjectManager $manager, Reservation $reservation, int $note, string $commentaire, bool $approuve): void
    {
        $avis = (new Avis())
            ->setNote($note)
            ->setCommentaire($commentaire)
            ->setApprouve($approuve)
            ->setCreatedAt($reservation->getOffreVoyage()->getDateRetour()->modify('+2 days')->setTime(18, 0))
            ->setReservation($reservation);
        $manager->persist($avis);
    }

    /**
     * @param array<string, Voyageur>    $voyageurs
     * @param array<string, OffreVoyage> $offres
     */
    private function chargerFavoris(ObjectManager $manager, array $voyageurs, array $offres): void
    {
        foreach ([
            ['amira', 'cyclades', -3],
            ['amira', 'kyoto-temples', -8],
            ['youssef', 'mont-blanc', -4],
            ['youssef', 'aurores', -12],
            ['lina', 'santorin-duo', -1],
        ] as [$voyageur, $offre, $jours]) {
            $favori = (new Favori())->setDateAjout($this->jour($jours)->setTime(9, 0));
            $voyageurs[$voyageur]->addFavori($favori);
            $offres[$offre]->addFavori($favori);
            $manager->persist($favori);
        }
    }

    /**
     * Note d'une destination = moyenne des avis approuvés de toutes ses offres.
     * Calcul fait ici pour les données de démonstration ; dans l'application, il relèvera d'un service.
     *
     * @param array<string, Destination> $destinations
     */
    private function calculerNotesMoyennes(array $destinations): void
    {
        foreach ($destinations as $destination) {
            $notes = [];
            foreach ($destination->getOffres() as $offre) {
                foreach ($offre->getReservations() as $reservation) {
                    $avis = $reservation->getAvis();
                    if ($avis !== null && $avis->isApprouve()) {
                        $notes[] = $avis->getNote();
                    }
                }
            }

            $destination->setNoteMoyenne($notes === [] ? null : round(array_sum($notes) / \count($notes), 1));
        }
    }

    /**
     * Copie les illustrations de démonstration (versionnées dans src/DataFixtures/images/)
     * vers le dossier des fichiers envoyés, qui n'est pas versionné.
     */
    private function copierImagesDeDemonstration(): void
    {
        $filesystem = new Filesystem();
        foreach (['destinations', 'offres'] as $dossier) {
            $filesystem->mirror(__DIR__.'/images/'.$dossier, $this->dossierUploads.'/'.$dossier);
        }
    }

    /**
     * Prochain 29 décembre situé à au moins 7 jours du chargement.
     */
    private function prochainDepartReveillon(): \DateTimeImmutable
    {
        $annee = (int) $this->aujourdhui->format('Y');
        $depart = $this->aujourdhui->setDate($annee, 12, 29);
        if ($depart < $this->aujourdhui->modify('+7 days')) {
            $depart = $depart->setDate($annee + 1, 12, 29);
        }

        return $depart;
    }

    private function jour(int $jours): \DateTimeImmutable
    {
        return $this->aujourdhui->modify(sprintf('%+d days', $jours));
    }

    private static function multiplier(string $prix, int $nombre): string
    {
        return self::depuisCentimes(self::enCentimes($prix) * $nombre);
    }

    private static function enCentimes(string $montant): int
    {
        return (int) round((float) $montant * 100);
    }

    private static function depuisCentimes(int $centimes): string
    {
        return number_format($centimes / 100, 2, '.', '');
    }
}
