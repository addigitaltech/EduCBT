<?php

namespace App\Domain\School\Imports;

use App\Domain\Audit\AuditLogger;
use App\Domain\Identity\Models\User;
use App\Domain\School\Jobs\CommitImportBatch;
use App\Domain\School\Models\ImportBatch;
use App\Domain\School\Models\ImportRow;
use App\Domain\Settings\SettingsService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * The import workflow: upload, map columns, validate (preview), commit, report.
 * Files live on the private disk and are removed after the retention period.
 */
final class ImportService
{
    public function __construct(
        private SettingsService $settings,
        private AuditLogger $audit,
        private CsvReader $reader,
    ) {}

    public function start(string $kind, UploadedFile $file, User $actor): ImportBatch
    {
        $definition = ImportRegistry::make($kind);
        $max = (int) $this->settings->get('imports', 'max_rows');
        $path = $file->storeAs('imports', Str::uuid().'.csv', 'local');

        try {
            $parsed = $this->reader->read(Storage::disk('local')->path($path), $max);
        } catch (RuntimeException $e) {
            Storage::disk('local')->delete($path);

            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        if ($parsed['rows'] === []) {
            Storage::disk('local')->delete($path);

            throw ValidationException::withMessages(['file' => 'The file has a header row but no data rows.']);
        }

        $batch = ImportBatch::query()->create([
            'kind' => $kind,
            'file_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'stored_path' => $path,
            'status' => ImportBatch::UPLOADED,
            'total_rows' => count($parsed['rows']),
            'mapping_json' => [
                'headers' => $parsed['headers'],
                'mapping' => $this->autoMap($definition, $parsed['headers']),
            ],
            'created_by' => $actor->getKey(),
        ]);

        $this->audit->record('import.uploaded', 'import_batch', $batch->uuid, null, ['kind' => $kind, 'file' => $batch->file_name, 'rows' => $batch->total_rows], $actor);

        return $batch;
    }

    /**
     * Saves the column mapping, then checks every row and stores the result for the preview.
     *
     * @param  array<string, int|string|null>  $mapping  field => header position (or empty for none)
     */
    public function mapAndValidate(ImportBatch $batch, array $mapping, User $actor): ImportBatch
    {
        $this->assertStatus($batch, [ImportBatch::UPLOADED, ImportBatch::VALIDATED]);

        $definition = ImportRegistry::make($batch->kind);
        $headers = $batch->mapping_json['headers'] ?? [];

        $clean = [];
        foreach ($definition->columns() as $field => $column) {
            $index = $mapping[$field] ?? null;
            $index = ($index === '' || $index === null) ? null : (int) $index;

            if ($index !== null && ! array_key_exists($index, $headers)) {
                throw ValidationException::withMessages(["mapping.{$field}" => 'Choose one of the columns from your file.']);
            }

            if ($column['required'] && $index === null) {
                throw ValidationException::withMessages(["mapping.{$field}" => "Choose the column that holds: {$column['label']}."]);
            }

            $clean[$field] = $index;
        }

        $parsed = $this->reader->read(Storage::disk('local')->path((string) $batch->stored_path), (int) $this->settings->get('imports', 'max_rows'));

        DB::transaction(function () use ($batch, $definition, $clean, $parsed, $headers, $actor): void {
            ImportRow::query()->where('batch_id', $batch->id)->delete();

            $seen = [];
            $valid = $errors = $duplicates = 0;

            foreach ($parsed['rows'] as $position => $cells) {
                $row = [];
                foreach ($clean as $field => $index) {
                    $row[$field] = $index === null ? '' : (string) ($cells[$index] ?? '');
                }

                $result = $definition->validate($row, $seen);

                if ($result['key'] !== null) {
                    $seen[$result['key']] = true;
                }

                $status = $result['errors'] !== [] ? ImportRow::ERROR : ($result['duplicate'] ? ImportRow::DUPLICATE : ImportRow::VALID);

                $status === ImportRow::ERROR ? $errors++ : ($status === ImportRow::DUPLICATE ? $duplicates++ : $valid++);

                ImportRow::query()->create([
                    'batch_id' => $batch->id,
                    'row_number' => $position + 2, // row 1 is the header
                    'raw_json' => $result['row'],
                    'status' => $status,
                    'errors_json' => $result['errors'] === [] ? ($status === ImportRow::DUPLICATE ? ['Already exists, so it will be skipped.'] : null) : $result['errors'],
                ]);
            }

            $batch->forceFill([
                'status' => ImportBatch::VALIDATED,
                'mapping_json' => ['headers' => $headers, 'mapping' => $clean],
                'total_rows' => count($parsed['rows']),
                'valid_rows' => $valid,
                'error_rows' => $errors,
                'duplicate_rows' => $duplicates,
            ])->save();

            $this->audit->record('import.validated', 'import_batch', $batch->uuid, null, [
                'valid' => $valid, 'errors' => $errors, 'duplicates' => $duplicates,
            ], $actor);
        });

        return $batch->refresh();
    }

    public function queueCommit(ImportBatch $batch, string $mode, User $actor): void
    {
        $this->assertStatus($batch, [ImportBatch::VALIDATED]);

        if (! in_array($mode, [ImportBatch::ALL_OR_NOTHING, ImportBatch::VALID_ONLY], true)) {
            throw ValidationException::withMessages(['commit_mode' => 'Choose how to import.']);
        }

        if ($batch->valid_rows === 0) {
            throw ValidationException::withMessages(['commit_mode' => 'There are no valid rows to import.']);
        }

        $batch->forceFill(['commit_mode' => $mode])->save();
        $this->audit->record('import.commit_requested', 'import_batch', $batch->uuid, null, ['mode' => $mode], $actor);

        CommitImportBatch::dispatch($batch->id, $actor->getKey());
    }

    /** Runs the commit. Safe to call twice: a finished batch is left alone. */
    public function commit(ImportBatch $batch, User $actor): void
    {
        if ($batch->status !== ImportBatch::VALIDATED) {
            return;
        }

        $definition = ImportRegistry::make($batch->kind);

        if ($batch->commit_mode === ImportBatch::ALL_OR_NOTHING && $batch->error_rows > 0) {
            $batch->forceFill([
                'status' => ImportBatch::FAILED,
                'failure_reason' => "{$batch->error_rows} row(s) have errors, so nothing was imported. Fix the file and upload it again, or import only the valid rows.",
            ])->save();
            $this->audit->record('import.failed', 'import_batch', $batch->uuid, null, ['reason' => 'rows_with_errors'], $actor);

            return;
        }

        $committed = 0;

        try {
            if ($batch->commit_mode === ImportBatch::ALL_OR_NOTHING) {
                DB::transaction(function () use ($batch, $definition, $actor, &$committed): void {
                    foreach ($batch->rows()->where('status', ImportRow::VALID)->get() as $row) {
                        $this->commitRow($definition, $row, $actor);
                        $committed++;
                    }
                });
            } else {
                foreach ($batch->rows()->where('status', ImportRow::VALID)->get() as $row) {
                    try {
                        DB::transaction(fn () => $this->commitRow($definition, $row, $actor));
                        $committed++;
                    } catch (Throwable $e) {
                        report($e);
                        $row->forceFill([
                            'status' => ImportRow::ERROR,
                            'errors_json' => ['This row could not be saved. Check it and import it again.'],
                        ])->save();
                    }
                }
            }
        } catch (Throwable $e) {
            report($e);
            $batch->forceFill([
                'status' => ImportBatch::FAILED,
                'committed_rows' => 0,
                'failure_reason' => 'Something went wrong while saving, so nothing was imported. Try again, or contact technical support.',
            ])->save();
            $this->audit->record('import.failed', 'import_batch', $batch->uuid, null, ['reason' => 'exception'], $actor);

            return;
        }

        $remaining = $batch->rows()->where('status', ImportRow::ERROR)->count();

        $batch->forceFill([
            'status' => ImportBatch::COMMITTED,
            'committed_rows' => $committed,
            'error_rows' => $remaining,
            'committed_at' => now(),
        ])->save();

        $this->audit->record('import.committed', 'import_batch', $batch->uuid, null, [
            'kind' => $batch->kind,
            'imported' => $committed,
            'skipped_existing' => $batch->duplicate_rows,
            'rejected' => $remaining,
        ], $actor);
    }

    public function cancel(ImportBatch $batch, User $actor): void
    {
        $this->assertStatus($batch, [ImportBatch::UPLOADED, ImportBatch::VALIDATED]);

        $batch->forceFill(['status' => ImportBatch::CANCELLED])->save();
        $this->purgeFile($batch);
        $this->audit->record('import.cancelled', 'import_batch', $batch->uuid, null, null, $actor);
    }

    /**
     * Rows that were not imported (errors and already-existing records), with the reason, for download.
     *
     * @return list<list<string>>
     */
    public function errorReport(ImportBatch $batch): array
    {
        $definition = ImportRegistry::make($batch->kind);
        $fields = array_keys($definition->columns());

        $lines = [array_merge(['Row', 'Result', 'Reason'], array_map(fn ($f) => $definition->columns()[$f]['label'], $fields))];

        foreach ($batch->rows()->whereIn('status', [ImportRow::ERROR, ImportRow::DUPLICATE])->get() as $row) {
            $values = array_map(fn ($f) => $this->safeCell((string) ($row->raw_json[$f] ?? '')), $fields);
            $lines[] = array_merge(
                [(string) $row->row_number, $row->status === ImportRow::ERROR ? 'Not imported' : 'Already exists', implode(' ', $row->errors_json ?? [])],
                $values,
            );
        }

        return $lines;
    }

    /** @return list<string> */
    public function templateHeaders(string $kind): array
    {
        return array_map(fn ($c) => $c['label'], array_values(ImportRegistry::make($kind)->columns()));
    }

    /** @return list<string> */
    public function templateExample(string $kind): array
    {
        return array_map(fn ($c) => $c['example'], array_values(ImportRegistry::make($kind)->columns()));
    }

    /** Removes uploaded files and personal row data older than the retention period. */
    public function prune(): int
    {
        $days = (int) $this->settings->get('imports', 'retention_days');
        $cutoff = now()->subDays($days);
        $count = 0;

        $batches = ImportBatch::query()
            ->whereIn('status', [ImportBatch::COMMITTED, ImportBatch::FAILED, ImportBatch::CANCELLED, ImportBatch::UPLOADED, ImportBatch::VALIDATED])
            ->where('updated_at', '<', $cutoff)
            ->get();

        foreach ($batches as $batch) {
            $this->purgeFile($batch);
            ImportRow::query()->where('batch_id', $batch->id)->whereNotNull('raw_json')->update(['raw_json' => null]);
            $count++;
        }

        return $count;
    }

    /**
     * @param  list<string>  $headers
     * @return array<string, int|null>
     */
    private function autoMap(ImportDefinition $definition, array $headers): array
    {
        $normalised = array_map(fn ($h) => mb_strtolower(trim($h)), $headers);
        $mapping = [];

        foreach ($definition->columns() as $field => $column) {
            $aliases = array_merge([mb_strtolower($column['label']), $field], $column['aliases']);
            $found = null;

            foreach ($normalised as $index => $header) {
                if (in_array($header, $aliases, true)) {
                    $found = $index;
                    break;
                }
            }

            $mapping[$field] = $found;
        }

        return $mapping;
    }

    private function commitRow(ImportDefinition $definition, ImportRow $row, User $actor): void
    {
        $uuid = $definition->commit($row->raw_json ?? [], $actor);
        $row->forceFill(['status' => ImportRow::COMMITTED, 'entity_uuid' => $uuid])->save();
    }

    /** @param list<string> $allowed */
    private function assertStatus(ImportBatch $batch, array $allowed): void
    {
        if (! in_array($batch->status, $allowed, true)) {
            throw ValidationException::withMessages(['batch' => 'This import has already been finished or cancelled.']);
        }
    }

    private function purgeFile(ImportBatch $batch): void
    {
        if ($batch->stored_path !== null) {
            Storage::disk('local')->delete($batch->stored_path);
            $batch->forceFill(['stored_path' => null])->save();
        }
    }

    /** Stops spreadsheet programs from running a cell that starts with a formula character. */
    private function safeCell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
