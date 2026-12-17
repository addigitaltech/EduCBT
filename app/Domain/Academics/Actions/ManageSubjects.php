<?php

namespace App\Domain\Academics\Actions;

use App\Domain\Academics\Models\Subject;
use App\Domain\Audit\AuditLogger;
use App\Domain\Identity\Models\User;
use Illuminate\Support\Str;

final class ManageSubjects
{
    public function __construct(private AuditLogger $audit) {}

    /** @param array{name: string, code?: string|null} $data */
    public function save(?Subject $subject, array $data, User $actor): Subject
    {
        $before = $subject?->only(['name', 'code']);
        $creating = $subject === null;

        $subject ??= new Subject(['status' => 'active']);
        $subject->fill([
            'name' => $data['name'],
            'code' => ($data['code'] ?? null) !== null && $data['code'] !== '' ? Str::upper($data['code']) : null,
        ])->save();

        $this->audit->record(
            $creating ? 'subject.created' : 'subject.updated',
            'subject',
            $subject->uuid,
            $before,
            ['name' => $subject->name, 'code' => $subject->code],
            $actor,
        );

        return $subject;
    }

    public function setStatus(Subject $subject, string $status, User $actor): void
    {
        $subject->forceFill(['status' => $status])->save();
        $this->audit->record('subject.status_changed', 'subject', $subject->uuid, null, ['status' => $status], $actor);
    }

    /** Adds the names that do not exist yet; existing subjects are left alone. Returns how many were added. */
    public function addMany(array $names, User $actor): int
    {
        $added = 0;

        foreach ($names as $name) {
            $name = trim((string) $name);

            if ($name === '' || Subject::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->exists()) {
                continue;
            }

            $this->save(null, ['name' => $name], $actor);
            $added++;
        }

        return $added;
    }
}
