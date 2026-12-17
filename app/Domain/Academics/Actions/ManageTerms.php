<?php

namespace App\Domain\Academics\Actions;

use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Models\Term;
use App\Domain\Audit\AuditLogger;
use App\Domain\Identity\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ManageTerms
{
    public function __construct(private AuditLogger $audit) {}

    /** @param array{name: string, starts_on: string, ends_on: string} $data */
    public function create(AcademicSession $session, array $data, User $actor): Term
    {
        $this->assertSessionOpen($session);
        $this->assertInsideSession($session, $data);

        return DB::transaction(function () use ($session, $data, $actor): Term {
            $sequence = ((int) Term::query()->where('session_id', $session->id)->max('sequence')) + 1;

            $term = Term::query()->create([
                'session_id' => $session->id,
                'name' => $data['name'],
                'sequence' => $sequence,
                'starts_on' => $data['starts_on'],
                'ends_on' => $data['ends_on'],
                'status' => Term::UPCOMING,
            ]);

            $this->audit->record('term.created', 'term', $term->uuid, null, ['session' => $session->name, 'name' => $term->name], $actor);

            return $term;
        });
    }

    /** @param array{name: string, starts_on: string, ends_on: string} $data */
    public function update(Term $term, array $data, User $actor): Term
    {
        $session = $term->session;
        $this->assertSessionOpen($session);
        $this->assertInsideSession($session, $data);

        $before = ['name' => $term->name, 'starts_on' => $term->starts_on->toDateString(), 'ends_on' => $term->ends_on->toDateString()];
        $term->fill($data)->save();

        $this->audit->record('term.updated', 'term', $term->uuid, $before, ['name' => $term->name, 'starts_on' => $term->starts_on->toDateString(), 'ends_on' => $term->ends_on->toDateString()], $actor);

        return $term;
    }

    public function activate(Term $term, User $actor): void
    {
        $session = $term->session;

        if (! $session->isActive()) {
            throw ValidationException::withMessages(['term' => 'Make the session current before making one of its terms current.']);
        }

        if ($term->status === Term::CLOSED) {
            throw ValidationException::withMessages(['term' => 'A closed term cannot be reopened.']);
        }

        DB::transaction(function () use ($term, $actor): void {
            Term::query()->where('active_flag', 1)->update(['status' => Term::CLOSED, 'active_flag' => null]);

            $term->forceFill(['status' => Term::ACTIVE, 'active_flag' => 1])->save();
            $this->audit->record('term.activated', 'term', $term->uuid, null, ['name' => $term->name], $actor);
        });
    }

    public function delete(Term $term, User $actor): void
    {
        if ($term->status !== Term::UPCOMING) {
            throw ValidationException::withMessages(['term' => 'Only an upcoming term can be deleted.']);
        }

        try {
            DB::transaction(function () use ($term, $actor): void {
                $this->audit->record('term.deleted', 'term', $term->uuid, ['name' => $term->name], null, $actor);
                $term->delete();
            });
        } catch (QueryException) {
            throw ValidationException::withMessages(['term' => 'This term is already in use and cannot be deleted.']);
        }
    }

    private function assertSessionOpen(AcademicSession $session): void
    {
        if ($session->isClosed()) {
            throw ValidationException::withMessages(['name' => 'Terms of a closed session cannot be changed.']);
        }
    }

    /** @param array{starts_on: string, ends_on: string} $data */
    private function assertInsideSession(AcademicSession $session, array $data): void
    {
        if ($data['starts_on'] < $session->starts_on->toDateString() || $data['ends_on'] > $session->ends_on->toDateString()) {
            throw ValidationException::withMessages([
                'starts_on' => 'The term must fall inside its session ('.$session->starts_on->format('d M Y').' to '.$session->ends_on->format('d M Y').').',
            ]);
        }
    }
}
