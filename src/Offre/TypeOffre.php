<?php

namespace App\Offre;

/**
 * Types d'offre proposés en administration : les packs, puis les types classiques.
 *
 * Le libellé est la valeur enregistrée dans OffreVoyage.type (colonne texte). La clé sert
 * dans les adresses (filtre ?pack=voyage-de-noces). Une offre a un seul type.
 * Les offres plus anciennes peuvent porter un type absent de cette liste : il reste affiché tel quel.
 */
final class TypeOffre
{
    public const VOYAGE_DE_NOCES = 'Voyage de noces';

    /**
     * clé => [libellé, icône, phrase de présentation, est un pack]
     * L'icône est le nom d'un dessin de templates/components/_icone_type.html.twig.
     */
    private const TYPES = [
        'vip' => ['VIP', 'couronne', 'Hébergements d\'exception, transferts privés et services sur mesure.', true],
        'reveillon' => ['Réveillon', 'etoile', 'Fêter la nouvelle année loin de chez soi, soirée du 31 décembre comprise.', true],
        'voyage-de-noces' => [self::VOYAGE_DE_NOCES, 'coeur', 'Des séjours pensés pour deux, au calme et dans des lieux d\'exception.', true],
        'famille' => ['Famille', 'famille', 'Des voyages adaptés aux enfants, avec des activités pour tous les âges.', true],
        'bien-etre' => ['Bien-être', 'feuille', 'Soins, spa et repos pour revenir reposé.', true],
        'aventure' => ['Aventure', 'boussole', 'Grands espaces, bivouacs et itinéraires hors des sentiers battus.', true],
        'sejour' => ['Séjour', 'soleil', 'Un hébergement sur place pour profiter de la destination à son rythme.', false],
        'circuit-culturel' => ['Circuit culturel', 'colonne', 'Monuments, musées et visites guidées d\'étape en étape.', false],
        'croisiere' => ['Croisière', 'bateau', 'Plusieurs escales, un seul hébergement à bord.', false],
        'city-break' => ['City break', 'immeuble', 'Quelques jours en ville pour découvrir l\'essentiel.', false],
    ];

    /**
     * Libellés de tous les types, packs d'abord.
     *
     * @return list<string>
     */
    public static function libelles(): array
    {
        return array_values(array_map(static fn (array $type): string => $type[0], self::TYPES));
    }

    /**
     * Packs, dans l'ordre d'affichage : clé => libellé.
     *
     * @return array<string, string>
     */
    public static function packs(): array
    {
        return self::filtrer(true);
    }

    /**
     * Types classiques (hors packs) : clé => libellé.
     *
     * @return array<string, string>
     */
    public static function classiques(): array
    {
        return self::filtrer(false);
    }

    public static function existe(?string $libelle): bool
    {
        return self::cleDe($libelle) !== null;
    }

    public static function estPack(?string $libelle): bool
    {
        $cle = self::cleDe($libelle);

        return $cle !== null && self::TYPES[$cle][3];
    }

    /**
     * Libellé du pack correspondant à une clé d'adresse, ou null si la clé n'est pas celle d'un pack.
     */
    public static function libelleDuPack(?string $cle): ?string
    {
        return $cle !== null && isset(self::TYPES[$cle]) && self::TYPES[$cle][3] ? self::TYPES[$cle][0] : null;
    }

    public static function cleDe(?string $libelle): ?string
    {
        foreach (self::TYPES as $cle => $type) {
            if ($type[0] === $libelle) {
                return $cle;
            }
        }

        return null;
    }

    /**
     * Nom de l'icône, ou null pour un type hors liste.
     */
    public static function icone(?string $libelle): ?string
    {
        $cle = self::cleDe($libelle);

        return $cle !== null ? self::TYPES[$cle][1] : null;
    }

    public static function presentation(?string $libelle): ?string
    {
        $cle = self::cleDe($libelle);

        return $cle !== null ? self::TYPES[$cle][2] : null;
    }

    /**
     * @return array<string, string>
     */
    private static function filtrer(bool $pack): array
    {
        $resultat = [];
        foreach (self::TYPES as $cle => $type) {
            if ($type[3] === $pack) {
                $resultat[$cle] = $type[0];
            }
        }

        return $resultat;
    }
}
