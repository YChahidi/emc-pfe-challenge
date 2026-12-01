<?php

declare(strict_types=1);

namespace App\Controller\Admin;

/** Convertit nos enums (qui ont une méthode libelle()) en choix EasyAdmin « libellé => case ». */
final class ChoixEnum
{
    /**
     * @param class-string<\BackedEnum> $enum
     *
     * @return array<string, \BackedEnum>
     */
    public static function de(string $enum): array
    {
        $choix = [];
        foreach ($enum::cases() as $case) {
            $choix[$case->libelle()] = $case;
        }

        return $choix;
    }

    /**
     * Couleur de badge selon la valeur, pour ChoiceField::renderAsBadges().
     *
     * @param array<string, string> $couleurs valeur de l'enum => couleur (success, warning, danger, info, secondary…)
     */
    public static function badges(array $couleurs): \Closure
    {
        return static fn (mixed $valeur): string => $couleurs[$valeur instanceof \BackedEnum ? $valeur->value : (string) $valeur] ?? 'secondary';
    }
}
