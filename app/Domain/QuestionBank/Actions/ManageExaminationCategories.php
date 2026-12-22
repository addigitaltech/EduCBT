<?php

namespace App\Domain\QuestionBank\Actions;

use App\Domain\Audit\AuditLogger;
use App\Domain\Identity\Models\User;
use App\Domain\QuestionBank\Models\ExaminationCategory;
use App\Domain\QuestionBank\Support\QuestionRuleViolation;

/** WAEC, NECO, JAMB, BECE, Common Entrance, Internal ... data, never constants in code. */
final class ManageExaminationCategories
{
    public function __construct(private AuditLogger $audit) {}

    /** @param array{name: string, code?: string|null, description?: string|null} $data */
    public function save(?ExaminationCategory $category, array $data, User $actor): ExaminationCategory
    {
        $name = trim((string) ($data['name'] ?? ''));
        $code = trim((string) ($data['code'] ?? ''));
        $code = $code === '' ? null : mb_strtoupper(mb_substr($code, 0, 24));

        if ($name === '' || mb_strlen($name) > 120) {
            throw new QuestionRuleViolation('Give the examination category a name of up to 120 characters.');
        }

        $taken = fn (string $column, string $value) => ExaminationCategory::query()
            ->whereRaw("lower({$column}) = ?", [mb_strtolower($value)])
            ->when($category !== null, fn ($q) => $q->where('id', '!=', $category->id))
            ->exists();

        if ($taken('name', $name)) {
            throw new QuestionRuleViolation('There is already an examination category with this name.');
        }

        if ($code !== null && $taken('code', $code)) {
            throw new QuestionRuleViolation('There is already an examination category with this code.');
        }

        $creating = $category === null;
        $before = $creating ? null : $category->only(['name', 'code']);
        $category ??= new ExaminationCategory(['status' => 'active', 'sort_order' => ((int) ExaminationCategory::query()->max('sort_order')) + 1]);
        $category->fill([
            'name' => $name,
            'code' => $code,
            'description' => ($data['description'] ?? '') === '' ? null : mb_substr(trim((string) $data['description']), 0, 255),
        ])->save();

        $this->audit->record($creating ? 'examination_category.created' : 'examination_category.updated', 'examination_category', $category->uuid, $before, ['name' => $name, 'code' => $code], $actor);

        return $category;
    }

    public function setStatus(ExaminationCategory $category, string $status, User $actor): void
    {
        if (! in_array($status, ['active', 'archived'], true)) {
            throw new QuestionRuleViolation('Unknown status.');
        }

        $category->forceFill(['status' => $status])->save();
        $this->audit->record('examination_category.status_changed', 'examination_category', $category->uuid, null, ['status' => $status], $actor);
    }
}
