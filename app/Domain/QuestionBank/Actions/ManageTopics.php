<?php

namespace App\Domain\QuestionBank\Actions;

use App\Domain\Audit\AuditLogger;
use App\Domain\Identity\Models\User;
use App\Domain\QuestionBank\Models\Topic;
use App\Domain\QuestionBank\Support\QuestionRuleViolation;

/** Topics and the subtopics inside them, for one subject. Two levels only. */
final class ManageTopics
{
    public function __construct(private AuditLogger $audit) {}

    /** @param array{subject_id?: int|string, parent_id?: int|string|null, name: string} $data */
    public function save(?Topic $topic, array $data, User $actor): Topic
    {
        $name = trim((string) ($data['name'] ?? ''));

        if ($name === '' || mb_strlen($name) > 120) {
            throw new QuestionRuleViolation('Give the topic a name of up to 120 characters.');
        }

        $creating = $topic === null;
        $subjectId = $creating ? (int) ($data['subject_id'] ?? 0) : $topic->subject_id;
        $parentId = $creating ? (($data['parent_id'] ?? '') === '' ? null : (int) $data['parent_id']) : $topic->parent_id;

        if ($creating && $subjectId === 0) {
            throw new QuestionRuleViolation('Choose a subject.');
        }

        if ($parentId !== null) {
            $parent = Topic::query()->find($parentId);

            if ($parent === null || $parent->subject_id !== $subjectId || $parent->parent_id !== null) {
                throw new QuestionRuleViolation('A subtopic must sit directly inside a topic of the same subject.');
            }
        }

        $clash = Topic::query()
            ->where('subject_id', $subjectId)
            ->where('parent_key', $parentId ?? 0)
            ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
            ->when(! $creating, fn ($q) => $q->where('id', '!=', $topic->id))
            ->exists();

        if ($clash) {
            throw new QuestionRuleViolation('There is already a '.($parentId === null ? 'topic' : 'subtopic').' with this name here.');
        }

        $before = $creating ? null : $topic->only(['name']);
        $topic ??= new Topic([
            'subject_id' => $subjectId,
            'parent_id' => $parentId,
            'parent_key' => $parentId ?? 0,
            'status' => 'active',
            'sort_order' => ((int) Topic::query()->where('subject_id', $subjectId)->where('parent_key', $parentId ?? 0)->max('sort_order')) + 1,
        ]);
        $topic->name = $name;
        $topic->save();

        $this->audit->record($creating ? 'topic.created' : 'topic.updated', 'topic', $topic->uuid, $before, ['name' => $name, 'subject_id' => $subjectId, 'parent_id' => $parentId], $actor);

        return $topic;
    }

    public function setStatus(Topic $topic, string $status, User $actor): void
    {
        if (! in_array($status, ['active', 'archived'], true)) {
            throw new QuestionRuleViolation('Unknown status.');
        }

        $topic->forceFill(['status' => $status])->save();

        // Archiving a topic archives its subtopics.
        if ($topic->isTopLevel()) {
            Topic::query()->where('parent_id', $topic->id)->update(['status' => $status]);
        }

        $this->audit->record('topic.status_changed', 'topic', $topic->uuid, null, ['status' => $status], $actor);
    }
}
