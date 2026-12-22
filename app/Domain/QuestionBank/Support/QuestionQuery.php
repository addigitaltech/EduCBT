<?php

namespace App\Domain\QuestionBank\Support;

use App\Domain\Identity\Models\User;
use App\Domain\QuestionBank\Models\Question;
use App\Domain\QuestionBank\Models\QuestionVersion;
use App\Domain\QuestionBank\Models\Topic;
use App\Support\Sql\Like;
use Illuminate\Database\Eloquent\Builder;

/** One place that turns the filter form into a query, shared by the list and the export. */
final class QuestionQuery
{
    public function __construct(private QuestionAccess $access) {}

    /**
     * @param  array<string, mixed>  $filters  q, subject_id, topic_id, status, difficulty, type, origin, rights, category_id, mine
     * @return Builder<Question>
     */
    public function build(User $user, array $filters): Builder
    {
        $query = $this->access->scope(Question::query(), $user);
        $table = (new Question)->getTable();

        return $query
            ->when($filters['subject_id'] ?? null, fn (Builder $q, $id) => $q->where('subject_id', (int) $id))
            ->when($filters['topic_id'] ?? null, function (Builder $q, $id): void {
                // A topic also matches the subtopics inside it.
                $q->where(fn (Builder $w) => $w->where('topic_id', (int) $id)
                    ->orWhereIn('topic_id', Topic::query()->select('id')->where('parent_id', (int) $id)));
            })
            ->when($filters['status'] ?? null, fn (Builder $q, $status) => $q->where('status', (string) $status))
            ->when($filters['difficulty'] ?? null, fn (Builder $q, $d) => $q->where('difficulty', (string) $d))
            ->when($filters['type'] ?? null, fn (Builder $q, $t) => $q->where('question_type', (string) $t))
            ->when($filters['origin'] ?? null, fn (Builder $q, $o) => $o === 'local' ? $q->where('is_locked', false) : $q->where('is_locked', true))
            ->when($filters['rights'] ?? null, fn (Builder $q, $r) => $q->where('rights_status', (string) $r))
            ->when($filters['category_id'] ?? null, fn (Builder $q, $c) => $q->whereHas('mappings', fn (Builder $m) => $m->where('category_id', (int) $c)))
            ->when(! empty($filters['mine']), fn (Builder $q) => $q->where('created_by', $user->getKey()))
            ->when($filters['q'] ?? null, function (Builder $q, string $term) use ($table): void {
                // Content is stored escaped, so search for the escaped form of what was typed.
                $like = Like::contains(htmlspecialchars($term, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
                $q->whereIn('id', QuestionVersion::query()->select('question_id')
                    ->whereColumn('version_no', $table.'.current_version_no')
                    ->whereRaw("stem like ? escape '!'", [$like]));
            });
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    public static function filtersFrom(array $input): array
    {
        $filters = [];

        foreach (['q', 'subject_id', 'topic_id', 'status', 'difficulty', 'type', 'origin', 'rights', 'category_id'] as $key) {
            $value = $input[$key] ?? null;

            if (is_string($value) && trim($value) !== '') {
                $filters[$key] = trim($value);
            }
        }

        if (! empty($input['mine'])) {
            $filters['mine'] = '1';
        }

        return $filters;
    }
}
