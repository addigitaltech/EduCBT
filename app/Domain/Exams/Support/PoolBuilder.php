<?php

namespace App\Domain\Exams\Support;

use App\Domain\Exams\Models\Examination;
use App\Domain\QuestionBank\Models\Question;
use App\Domain\QuestionBank\Models\QuestionVersion;
use App\Domain\QuestionBank\Models\Topic;

/** Works out which bank questions an exam may use. Only approved, not retired questions of the exam's subject and level qualify. */
final class PoolBuilder
{
    /**
     * @param  array<int, int>  $quotaTopicIds  topics that carry a quota (a quota on a topic includes its subtopics)
     * @return list<array{id: int, question_id: int, topic: int, difficulty: string}> id is the approved question version id
     */
    public function eligible(Examination $exam, array $quotaTopicIds = []): array
    {
        $levelId = $exam->schoolClass?->education_level_id;

        $questions = Question::query()
            ->where('subject_id', $exam->subject_id)
            ->whereNotNull('published_version_no')
            ->where('status', '!=', Question::RETIRED)
            ->when($levelId !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('education_level_id')->orWhere('education_level_id', $levelId)))
            ->get(['id', 'topic_id', 'difficulty', 'published_version_no']);

        if ($questions->isEmpty()) {
            return [];
        }

        $versions = QuestionVersion::query()->whereIn('question_id', $questions->pluck('id'))->where('status', QuestionVersion::APPROVED)->get(['id', 'question_id', 'version_no'])
            ->groupBy('question_id');
        $parents = Topic::query()->whereIn('id', $questions->pluck('topic_id')->filter())->pluck('parent_id', 'id');

        $rows = [];
        foreach ($questions as $question) {
            $version = $versions->get($question->id)?->firstWhere('version_no', $question->published_version_no);

            if ($version === null) {
                continue;
            }

            $topic = (int) $question->topic_id;
            $quotaTopic = 0;

            if ($quotaTopicIds !== []) {
                $quotaTopic = in_array($topic, $quotaTopicIds, true) ? $topic : (in_array((int) ($parents[$topic] ?? 0), $quotaTopicIds, true) ? (int) $parents[$topic] : -1);

                if ($quotaTopic === -1) {
                    continue;
                }
            }

            $rows[] = ['id' => $version->id, 'question_id' => $question->id, 'topic' => $quotaTopic, 'difficulty' => $question->difficulty];
        }

        return $rows;
    }

    /**
     * Describes already-chosen (frozen) question versions the same way, for drawing.
     *
     * @param  list<int>  $versionIds
     * @param  array<int, int>  $quotaTopicIds
     * @return list<array{id: int, question_id: int, topic: int, difficulty: string}>
     */
    public function describe(array $versionIds, array $quotaTopicIds = []): array
    {
        $versions = QuestionVersion::query()->with('question:id,topic_id,difficulty')->whereIn('id', $versionIds)->get(['id', 'question_id']);
        $parents = Topic::query()->whereIn('id', $versions->pluck('question.topic_id')->filter())->pluck('parent_id', 'id');

        $rows = [];
        foreach ($versions as $version) {
            $topic = (int) $version->question->topic_id;
            $quotaTopic = 0;

            if ($quotaTopicIds !== []) {
                $quotaTopic = in_array($topic, $quotaTopicIds, true) ? $topic : (in_array((int) ($parents[$topic] ?? 0), $quotaTopicIds, true) ? (int) $parents[$topic] : -1);

                if ($quotaTopic === -1) {
                    continue;
                }
            }

            $rows[] = ['id' => $version->id, 'question_id' => $version->question_id, 'topic' => $quotaTopic, 'difficulty' => $version->question->difficulty];
        }

        return $rows;
    }
}
