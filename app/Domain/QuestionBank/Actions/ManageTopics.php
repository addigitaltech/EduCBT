<?php

namespace App\Domain\QuestionBank\Actions;

use App\Domain\Audit\AuditLogger;
use App\Domain\Identity\Models\User;
use App\Domain\QuestionBank\Models\QuestionTopic;
use App\Domain\QuestionBank\Support\QuestionRuleViolation;
use App\Support\Profile\Profile;

/** Categories and the topics inside them, for one subject. Two levels only. */
final class ManageTopics
{
    public function __construct(private AuditLogger $audit) {}

    /** @param array{subject_id?: int|string, parent_id?: int|string|null, name: string} $data */
    public function save(?QuestionTopic $topic, array $data, User $actor): QuestionTopic
    {
        $this->assertWritable($topic);

        $name = trim((string) ($data['name'] ?? ''));

        if ($name === '' || mb_strlen($name) > 120) {
            throw new QuestionRuleViolation('Give the category or topic a name of up to 120 characters.');
        }

        $creating = $topic === null;
        $subjectId = $creating ? (int) ($data['subject_id'] ?? 0) : $topic->subject_id;
        $parentId = $creating
            ? (($data['parent_id'] ?? '') === '' ? null : (int) $data['parent_id'])
            : $topic->parent_id;

        if ($creating && $subjectId === 0) {
            throw new QuestionRuleViolation('Choose a subject.');
        }

        if ($parentId !== null) {
            $parent = QuestionTopic::query()->find($parentId);

            if ($parent === null || $parent->subject_id !== $subjectId || $parent->parent_id !== null) {
                throw new QuestionRuleViolation('A topic must sit directly inside a category of the same subject.');
            }
        }

        $clash = QuestionTopic::query()
            ->where('subject_id', $subjectId)
            ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
            ->when($parentId === null, fn ($q) => $q->whereNull('parent_id'), fn ($q) => $q->where('parent_id', $parentId))
            ->when(! $creating, fn ($q) => $q->where('id', '!=', $topic->id))
            ->exists();

        if ($clash) {
            throw new QuestionRuleViolation('There is already a '.($parentId === null ? 'category' : 'topic').' with this name here.');
        }

        $before = $creating ? null : $topic->only(['name']);
        $topic ??= new QuestionTopic([
            'subject_id' => $subjectId,
            'parent_id' => $parentId,
            'status' => 'active',
            'origin' => QuestionTopic::ORIGIN_LOCAL,
            'sort_order' => ((int) QuestionTopic::query()->where('subject_id', $subjectId)->where('parent_id', $parentId)->max('sort_order')) + 1,
        ]);
        $topic->name = $name;
        $topic->save();

        $this->audit->record($creating ? 'question_topic.created' : 'question_topic.updated', 'question_topic', $topic->uuid, $before, ['name' => $name, 'subject_id' => $subjectId, 'parent_id' => $parentId], $actor);

        return $topic;
    }

    public function setStatus(QuestionTopic $topic, string $status, User $actor): void
    {
        $this->assertWritable($topic);

        if (! in_array($status, ['active', 'archived'], true)) {
            throw new QuestionRuleViolation('Unknown status.');
        }

        $topic->forceFill(['status' => $status])->save();

        // Archiving a category archives the topics inside it.
        if ($topic->isCategory()) {
            QuestionTopic::query()->where('parent_id', $topic->id)->update(['status' => $status]);
        }

        $this->audit->record('question_topic.status_changed', 'question_topic', $topic->uuid, null, ['status' => $status], $actor);
    }

    private function assertWritable(?QuestionTopic $topic): void
    {
        if ($topic !== null && $topic->origin === QuestionTopic::ORIGIN_CENTRAL && Profile::current()->isSchool()) {
            throw new QuestionRuleViolation('Categories and topics from the central bank cannot be changed here.');
        }
    }
}
