<?php

namespace App\Domain\Results;

final class Grading
{
    private const BANDS = [70 => 'A', 60 => 'B', 50 => 'C', 45 => 'D', 40 => 'E', 0 => 'F'];

    public static function grade(float $percent): string
    {
        foreach (self::BANDS as $min => $grade) {
            if ($percent >= $min) {
                return $grade;
            }
        }

        return 'F';
    }

    /**
     * Competition ranking: tied averages share a position.
     *
     * @param  array<int, float>  $averages
     * @return array<int, int>
     */
    public static function positions(array $averages): array
    {
        return array_map(fn (float $mine): int => 1 + count(array_filter($averages, fn (float $other): bool => $other > $mine)), $averages);
    }
}
