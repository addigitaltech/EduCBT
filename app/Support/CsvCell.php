<?php

namespace App\Support;

/** Stops spreadsheet programs from running a cell that starts with a formula character. */
final class CsvCell
{
    public static function safe(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
