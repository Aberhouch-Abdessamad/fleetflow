<?php

declare(strict_types=1);

namespace App\Support;

/** Small geodesic helpers (metres, WGS-84 approximations). */
final class Geo
{
    private const EARTH_RADIUS_M = 6_371_000;

    public static function distance(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * self::EARTH_RADIUS_M * asin(min(1.0, sqrt($a)));
    }

    /**
     * Shortest distance from a point to a polyline (list of [lat, lng]).
     * Uses an equirectangular projection, accurate enough for route deviation.
     *
     * @param  list<array{0: float, 1: float}>  $line
     */
    public static function distanceToPolyline(float $lat, float $lng, array $line): ?float
    {
        if (count($line) === 0) {
            return null;
        }
        if (count($line) === 1) {
            return self::distance($lat, $lng, $line[0][0], $line[0][1]);
        }

        $best = INF;
        for ($i = 0; $i < count($line) - 1; $i++) {
            $best = min($best, self::distanceToSegment($lat, $lng, $line[$i], $line[$i + 1]));
        }

        return $best;
    }

    /** @param  array{0: float, 1: float}  $a @param  array{0: float, 1: float}  $b */
    private static function distanceToSegment(float $lat, float $lng, array $a, array $b): float
    {
        $refLat = deg2rad($lat);
        $toXY = fn (float $pLat, float $pLng) => [deg2rad($pLng) * cos($refLat) * self::EARTH_RADIUS_M, deg2rad($pLat) * self::EARTH_RADIUS_M];

        [$px, $py] = $toXY($lat, $lng);
        [$ax, $ay] = $toXY($a[0], $a[1]);
        [$bx, $by] = $toXY($b[0], $b[1]);

        $dx = $bx - $ax;
        $dy = $by - $ay;
        $len2 = $dx * $dx + $dy * $dy;
        $t = $len2 > 0 ? max(0, min(1, (($px - $ax) * $dx + ($py - $ay) * $dy) / $len2)) : 0;

        return hypot($px - ($ax + $t * $dx), $py - ($ay + $t * $dy));
    }

    /** Point a fraction of the way along a polyline (for the labelled demo simulator). @param list<array{0: float, 1: float}> $line @return array{0: float, 1: float} */
    public static function along(array $line, float $fraction): array
    {
        $fraction = max(0.0, min(1.0, $fraction));
        $lengths = [];
        $total = 0.0;
        for ($i = 0; $i < count($line) - 1; $i++) {
            $lengths[$i] = self::distance($line[$i][0], $line[$i][1], $line[$i + 1][0], $line[$i + 1][1]);
            $total += $lengths[$i];
        }
        if ($total == 0.0) {
            return $line[0];
        }

        $target = $total * $fraction;
        foreach ($lengths as $i => $len) {
            if ($target <= $len) {
                $t = $len > 0 ? $target / $len : 0;

                return [$line[$i][0] + ($line[$i + 1][0] - $line[$i][0]) * $t, $line[$i][1] + ($line[$i + 1][1] - $line[$i][1]) * $t];
            }
            $target -= $len;
        }

        return $line[count($line) - 1];
    }
}
