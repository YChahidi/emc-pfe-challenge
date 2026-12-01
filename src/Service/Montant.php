<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Calculs monétaires en centimes entiers : les montants DECIMAL arrivent de Doctrine en chaînes,
 * et on évite les float (erreurs d'arrondi).
 */
final class Montant
{
    /** « 12.50 » ou « 12,5 » → 1250 */
    public static function enCentimes(string $montant): int
    {
        $normalise = str_replace([',', ' '], ['.', ''], trim($montant));
        if (!preg_match('/^\d+(\.\d{1,2})?$/', $normalise)) {
            throw new \InvalidArgumentException(\sprintf('Montant invalide : « %s ».', $montant));
        }
        [$entier, $decimales] = array_pad(explode('.', $normalise), 2, '0');

        return (int) $entier * 100 + (int) str_pad($decimales, 2, '0');
    }

    /** 1250 → « 12.50 » (format DECIMAL stocké en base) */
    public static function depuisCentimes(int $centimes): string
    {
        return \sprintf('%d.%02d', intdiv($centimes, 100), $centimes % 100);
    }

    /** « 12.50 » → « 12,50 » (affichage français) */
    public static function affichage(string $montant): string
    {
        return str_replace('.', ',', self::depuisCentimes(self::enCentimes($montant)));
    }
}
