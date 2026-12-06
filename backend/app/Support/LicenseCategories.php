<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Driving licence category compatibility (EU-style hierarchy).
 * A held category also covers every category it implies, e.g. CE covers C,
 * C1, C1E, BE and B.
 */
final class LicenseCategories
{
    public const ALL = ['A', 'A1', 'A2', 'B', 'BE', 'C1', 'C1E', 'C', 'CE', 'D1', 'D1E', 'D', 'DE'];

    private const IMPLIES = [
        'A' => ['A2', 'A1'],
        'A2' => ['A1'],
        'BE' => ['B'],
        'C1' => ['B'],
        'C1E' => ['C1', 'BE', 'B'],
        'C' => ['C1', 'B'],
        'CE' => ['C', 'C1', 'C1E', 'BE', 'B'],
        'D1' => ['B'],
        'D1E' => ['D1', 'BE', 'B'],
        'D' => ['D1', 'B'],
        'DE' => ['D', 'D1', 'D1E', 'BE', 'B'],
    ];

    /**
     * @param  list<string>  $held
     * @return list<string>
     */
    public static function effective(array $held): array
    {
        $all = [];
        foreach ($held as $category) {
            $all[] = $category;
            array_push($all, ...(self::IMPLIES[$category] ?? []));
        }

        return array_values(array_unique($all));
    }

    /** @param  list<string>  $held */
    public static function covers(array $held, ?string $required): bool
    {
        return $required === null || in_array($required, self::effective($held), true);
    }
}
