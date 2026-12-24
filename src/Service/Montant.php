<?php

namespace App\Service;

/**
 * Calculs monétaires en centimes entiers : aucun nombre à virgule flottante.
 * Les montants sont stockés en base comme des chaînes décimales à 2 chiffres ("1290.50").
 */
final class Montant
{
    private function __construct()
    {
    }

    /**
     * "1290.5" ou "1290.50" vers 129050.
     */
    public static function enCentimes(?string $montant): int
    {
        $montant = trim((string) $montant);
        if (!preg_match('/^(-)?(\d+)(?:\.(\d{1,2}))?$/', $montant, $m)) {
            throw new \InvalidArgumentException(sprintf('Montant invalide : « %s ».', $montant));
        }

        $centimes = (int) $m[2] * 100 + (int) str_pad($m[3] ?? '0', 2, '0');

        return $m[1] === '-' ? -$centimes : $centimes;
    }

    /**
     * 129050 vers "1290.50".
     */
    public static function depuisCentimes(int $centimes): string
    {
        $signe = $centimes < 0 ? '-' : '';
        $centimes = abs($centimes);

        return sprintf('%s%d.%02d', $signe, intdiv($centimes, 100), $centimes % 100);
    }

    /**
     * Prix unitaire x quantité (RG06).
     */
    public static function multiplier(?string $prixUnitaire, int $quantite): string
    {
        return self::depuisCentimes(self::enCentimes($prixUnitaire) * $quantite);
    }

    /**
     * @param iterable<?string> $montants
     */
    public static function somme(iterable $montants): string
    {
        $total = 0;
        foreach ($montants as $montant) {
            $total += self::enCentimes($montant);
        }

        return self::depuisCentimes($total);
    }
}
