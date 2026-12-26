<?php

namespace App\Domain\Exams\Actions;

use App\Domain\Audit\AuditLogger;
use App\Domain\Exams\Models\ExamBlueprint;
use App\Domain\Exams\Models\Examination;
use App\Domain\Exams\Models\ExamQuestion;
use App\Domain\Exams\Support\ExamRuleViolation;
use App\Domain\Identity\Models\User;
use App\Domain\QuestionBank\Models\Question;
use App\Domain\QuestionBank\Models\QuestionVersion;
use App\Domain\QuestionBank\Models\Topic;
use Illuminate\Support\Facades\DB;

/** Step 2 of the exam setup: which questions, or how many from where. Draft examinations only. */
final class ManageExamSelection
{
    public function __construct(private AuditLogger $audit) {}

    /** Manual selection: adds approved questions of the exam's subject. @param list<int> $questionIds @return int how many were added */
    public function addQuestions(Examination $exam, array $questionIds, User $actor): int
    {
        $this->assertDraft($exam);

        if ($exam->selection_method !== Examination::MANUAL) {
            throw new ExamRuleViolation('This examination draws its questions automatically. Questions are not picked one by one.');
        }

        $added = 0;

        foreach (Question::query()->whereIn('id', $questionIds)->get() as $question) {
            if ($question->subject_id !== $exam->subject_id) {
                throw new ExamRuleViolation('Every question must belong to the examination\'s subject.');
            }

            $version = $this->approvedVersion($question);

            if ($version === null) {
                throw new ExamRuleViolation('Only approved questions can be used in an examination.');
            }

            if (! $exam->questions()->where('question_version_id', $version->id)->exists()) {
                $exam->questions()->create([
                    'question_version_id' => $version->id,
                    'is_fixed' => true,
                    'position' => ((int) $exam->questions()->max('position')) + 1,
                ]);
                $added++;
            }
        }

        $this->audit->record('exam.questions_added', 'examination', $exam->uuid, null, ['added' => $added], $actor);

        return $added;
    }

    public function removeQuestion(Examination $exam, ExamQuestion $row, User $actor): void
    {
        $this->assertDraft($exam);
        $row->delete();
        $this->audit->record('exam.question_removed', 'examination', $exam->uuid, null, null, $actor);
    }

    public function setMarks(Examination $exam, ExamQuestion $row, mixed $marks, User $actor): void
    {
        $this->assertDraft($exam);

        if ($marks !== null && $marks !== '' && (! is_numeric($marks) || (float) $marks <= 0 || (float) $marks > 1000)) {
            throw new ExamRuleViolation('Marks must be a number above 0 and up to 1000.');
        }

        $row->forceFill(['marks_override' => ($marks === null || $marks === '') ? null : round((float) $marks, 2)])->save();
        $this->audit->record('exam.question_marks_set', 'examination', $exam->uuid, null, null, $actor);
    }

    /**
     * Topic quota and automatic selection: how many questions in total, optionally how many per topic and per difficulty.
     *
     * @param  array{total_questions: int|string, topics?: array<int|string, int|string|null>, difficulties?: array<string, int|string|null>, notes?: string|null}  $data
     */
    public function saveBlueprint(Examination $exam, array $data, User $actor): ExamBlueprint
    {
        $this->assertDraft($exam);

        if ($exam->selection_method === Examination::MANUAL) {
            throw new ExamRuleViolation('This examination uses questions you choose yourself.');
        }

        $total = (int) ($data['total_questions'] ?? 0);

        if ($total < 1 || $total > 500) {
            throw new ExamRuleViolation('The number of questions must be between 1 and 500.');
        }

        $topics = [];
        foreach ((array) ($data['topics'] ?? []) as $topicId => $count) {
            if ((int) $count > 0) {
                $topics[(int) $topicId] = (int) $count;
            }
        }

        $difficulties = [];
        foreach ((array) ($data['difficulties'] ?? []) as $difficulty => $count) {
            if ((int) $count > 0) {
                if (! array_key_exists($difficulty, Question::DIFFICULTIES)) {
                    throw new ExamRuleViolation('Unknown difficulty.');
                }
                $difficulties[$difficulty] = (int) $count;
            }
        }

        if ($exam->selection_method === Examination::AUTOMATIC) {
            $topics = [];
        }

        if ($exam->selection_method === Examination::TOPIC_QUOTA) {
            if ($topics === []) {
                throw new ExamRuleViolation('Say how many questions to draw from each topic.');
            }

            if (array_sum($topics) !== $total) {
                throw new ExamRuleViolation('The topic counts add up to '.array_sum($topics).', but the examination has '.$total.' questions. They must match.');
            }

            $found = Topic::query()->whereIn('id', array_keys($topics))->where('subject_id', $exam->subject_id)->get();

            if ($found->count() !== count($topics)) {
                throw new ExamRuleViolation('Every topic must belong to the examination\'s subject.');
            }

            foreach ($found as $topic) {
                if ($topic->parent_id !== null && isset($topics[$topic->parent_id])) {
                    throw new ExamRuleViolation('Choose either a topic or its subtopics, not both: "'.$topic->name.'" is already inside a topic that has a count.');
                }
            }
        }

        if ($difficulties !== [] && array_sum($difficulties) !== $total) {
            throw new ExamRuleViolation('The difficulty counts add up to '.array_sum($difficulties).', but the examination has '.$total.' questions. They must match.');
        }

        return DB::transaction(function () use ($exam, $total, $topics, $difficulties, $data, $actor): ExamBlueprint {
            $blueprint = ExamBlueprint::query()->updateOrCreate(['exam_id' => $exam->id], [
                'total_questions' => $total,
                'notes' => ($data['notes'] ?? '') === '' ? null : mb_substr(trim((string) $data['notes']), 0, 2000),
            ]);

            $blueprint->topics()->delete();
            $blueprint->difficulties()->delete();

            foreach ($topics as $topicId => $count) {
                $blueprint->topics()->create(['topic_id' => $topicId, 'question_count' => $count]);
            }

            foreach ($difficulties as $difficulty => $count) {
                $blueprint->difficulties()->create(['difficulty' => $difficulty, 'question_count' => $count]);
            }

            $this->audit->record('exam.blueprint_saved', 'examination', $exam->uuid, null, ['total' => $total, 'topics' => $topics, 'difficulties' => $difficulties], $actor);

            return $blueprint->refresh();
        });
    }

    public function approvedVersion(Question $question): ?QuestionVersion
    {
        if ($question->published_version_no === null || $question->status === Question::RETIRED) {
            return null;
        }

        return QuestionVersion::query()->where('question_id', $question->id)->where('version_no', $question->published_version_no)->where('status', QuestionVersion::APPROVED)->first();
    }

    private function assertDraft(Examination $exam): void
    {
        if (! $exam->isDraft()) {
            throw new ExamRuleViolation('Only a draft examination can be changed.');
        }
    }
}
