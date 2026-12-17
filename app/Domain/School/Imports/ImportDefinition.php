<?php

namespace App\Domain\School\Imports;

use App\Domain\Identity\Models\User;

/** What an import kind needs: its columns, how to check a row, and how to save it. */
interface ImportDefinition
{
    public function kind(): string;

    public function label(): string;

    /** The permission needed to run this kind of import. */
    public function permission(): string;

    /**
     * field => [label, required, aliases (lower-case header names that map to it), example]
     *
     * @return array<string, array{label: string, required: bool, aliases: list<string>, example: string}>
     */
    public function columns(): array;

    /**
     * Checks one row (already mapped to field names).
     *
     * @param  array<string, string>  $row
     * @param  array<string, true>  $seen  keys already used earlier in the same file
     * @return array{errors: list<string>, duplicate: bool, row: array<string, string>, key: string|null}
     */
    public function validate(array $row, array $seen): array;

    /**
     * Saves one validated row and returns the new record's uuid.
     *
     * @param  array<string, string>  $row
     */
    public function commit(array $row, User $actor): string;
}
