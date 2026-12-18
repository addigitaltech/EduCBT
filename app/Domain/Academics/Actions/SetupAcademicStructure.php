<?php

namespace App\Domain\Academics\Actions;

use App\Domain\Identity\Models\User;
use Illuminate\Support\Facades\DB;

/** Setup wizard: saves a session with its terms and makes them current, all or nothing. */
final class SetupAcademicStructure
{
    public function __construct(private ManageSessions $sessions, private ManageTerms $terms) {}

    /**
     * @param  array<string, mixed>  $data  session_name, session_starts_on, session_ends_on, current_term (1-based)
     * @param  list<array{name: string, starts_on: string, ends_on: string}>  $termRows
     */
    public function handle(array $data, array $termRows, User $actor): void
    {
        DB::transaction(function () use ($data, $termRows, $actor): void {
            $session = $this->sessions->save(null, [
                'name' => $data['session_name'],
                'starts_on' => $data['session_starts_on'],
                'ends_on' => $data['session_ends_on'],
            ], $actor);

            $created = [];
            foreach ($termRows as $row) {
                $created[] = $this->terms->create($session, ['name' => $row['name'], 'starts_on' => $row['starts_on'], 'ends_on' => $row['ends_on']], $actor);
            }

            $this->sessions->activate($session, $actor);
            $this->terms->activate($created[(int) $data['current_term'] - 1], $actor);
        });
    }
}
