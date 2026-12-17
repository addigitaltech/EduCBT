<?php

namespace App\Domain\School\Imports;

use RuntimeException;

/**
 * Reads a CSV file: handles a byte-order mark, comma/semicolon/tab separators
 * and quoted cells, and stops at a row limit so a huge file cannot exhaust memory.
 */
final class CsvReader
{
    /**
     * @return array{headers: list<string>, rows: list<list<string>>}
     */
    public function read(string $path, int $maxRows): array
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw new RuntimeException('The file could not be opened.');
        }

        try {
            $first = fgets($handle);

            if ($first === false) {
                throw new RuntimeException('The file is empty.');
            }

            $first = $this->stripBom($first);
            $separator = $this->detectSeparator($first);

            rewind($handle);
            $this->skipBom($handle);

            $headers = fgetcsv($handle, 0, $separator, '"', '\\');
            if ($headers === false || $headers === [null]) {
                throw new RuntimeException('The file has no header row.');
            }
            $headers = array_map(fn ($h) => trim((string) $h), $headers);

            $rows = [];
            while (($line = fgetcsv($handle, 0, $separator, '"', '\\')) !== false) {
                if ($line === [null] || implode('', array_map('trim', array_map('strval', $line))) === '') {
                    continue; // blank line
                }

                if (count($rows) >= $maxRows) {
                    throw new RuntimeException("The file has more than {$maxRows} rows. Split it into smaller files.");
                }

                $rows[] = array_map(fn ($cell) => trim((string) $cell), $line);
            }

            return ['headers' => $headers, 'rows' => $rows];
        } finally {
            fclose($handle);
        }
    }

    private function stripBom(string $text): string
    {
        return str_starts_with($text, "\xEF\xBB\xBF") ? substr($text, 3) : $text;
    }

    /** @param resource $handle */
    private function skipBom($handle): void
    {
        if (fread($handle, 3) !== "\xEF\xBB\xBF") {
            rewind($handle);
        }
    }

    private function detectSeparator(string $line): string
    {
        $counts = [',' => substr_count($line, ','), ';' => substr_count($line, ';'), "\t" => substr_count($line, "\t")];
        arsort($counts);

        return (string) array_key_first($counts);
    }
}
