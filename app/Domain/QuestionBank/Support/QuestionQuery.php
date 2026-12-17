<?php

namespace App\Domain\QuestionBank\Support;

use App\Domain\Identity\Models\User;
use App\Domain\QuestionBank\Models\Question;
use App\Support\Sql\Like;
use Illuminate\Database\Eloquent\Builder;

/** One place that turns the filter form into a query, shared by the list and the export. */
final class QuestionQuery
{
    public function __construct(private QuestionAccess $access) {}

    /**
     * @param  array<string, mixed>  $filters  q, subject_id, topic_id, status, difficulty, origin, rights, mine
     * @return Builder<Question>
     */
    public function build(User $user, array $filters): Builder
    {
        $query = $this->access->scope(Question::query(), $user);

        return $query
            ->when($filters['subject_id'] ?? null, fn (Builder $q, $id) => $q->where('subject_id', (int) $id))
            ->when($filters['topic_id'] ?? null, function (Builder $q, $id): void {
                // A category also matches the topics inside it.
                $q->where(fn (Builder $w) => $w->where('topic_id', (int) $id)
                    ->orWhereIn('topic_id', fn ($sub) => $sub->select('id')->from('question_topics')->where('parent_id', (int) $id)));
            })
            ->when($filters['status'] ?? null, fn (Builder $q, $status) => $q->where('status', (string) $status))
            ->when($filters['difficulty'] ?? null, fn (Builder $q, $d) => $q->where('difficulty', (string) $d))
            ->when($filters['origin'] ?? null, fn (Builder $q, $o) => $q->where('origin', (string) $o))
            ->when($filters['rights'] ?? null, fn (Builder $q, $r) => $q->where('rights_status', (string) $r))
            ->when(! empty($filters['mine']), fn (Builder $q) => $q->where('created_by', $user->getKey()))
            ->when($filters['q'] ?? null, function (Builder $q, string $term): void {
                $like = Like::contains($term);
                $q->whereHas('currentVersion', fn (Builder $v) => $v->whereRaw("stem like ? escape '!'", [$like]));
            });
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    public static function filtersFrom(array $input): array
    {
        $filters = [];

        foreach (['q', 'subject_id', 'topic_id', 'status', 'difficulty', 'origin', 'rights'] as $key) {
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
