<?php

namespace App\Domain\Exams\Actions;

use App\Domain\Audit\AuditLogger;
use App\Domain\Exams\Models\Examination;
use App\Domain\Exams\Support\ExamRuleViolation;
use App\Domain\Exams\Support\PoolBuilder;
use App\Domain\Identity\Models\User;
use App\Domain\QuestionBank\Models\Question;
use Illuminate\Support\Facades\DB;

/**
 * Publishing fixes the question versions (and, for drawn exams, the pool), creates the candidate
 * assignments and makes the exam visible to students. After this the exam definition is frozen.
 */
final class PublishExamination
{
    public function __construct(private ExamReadiness $readiness, private ManageExamCandidates $candidates, private ManageExamSelection $selection, private PoolBuilder $pools, private AuditLogger $audit) {}

    public function handle(Examination $exam, User $actor): Examination
    {
        if (! $exam->isDraft()) {
            throw new ExamRuleViolation('This examination is already published.');
        }

        $problems = $this->readiness->problems($exam);

        if ($problems !== []) {
            throw new ExamRuleViolation('The examination is not ready: '.implode(' ', $problems));
        }

        return DB::transaction(function () use ($exam, $actor): Examination {
            if ($exam->selection_method === Examination::MANUAL) {
                // Pin each chosen question to the version that is approved right now.
                foreach ($exam->questions()->with('version.question')->get() as $row) {
                    $row->forceFill(['question_version_id' => $this->selection->approvedVersion($row->version->question)->id])->save();
                }
            } else {
                $quotaTopics = $exam->blueprint->topics()->pluck('topic_id')->map(fn ($id) => (int) $id)->all();
                $exam->questions()->delete();

                foreach ($this->pools->eligible($exam, $quotaTopics) as $row) {
                    $exam->questions()->create(['question_version_id' => $row['id'], 'is_fixed' => false]);
                }
            }

            $assigned = $this->candidates->materialise($exam);

            $exam->forceFill(['status' => Examination::PUBLISHED, 'published_at' => now()])->save();

            $this->audit->record('exam.published', 'examination', $exam->uuid, ['status' => Examination::DRAFT], [
                'status' => Examination::PUBLISHED, 'questions' => $exam->questions()->count(), 'candidates' => $assigned,
            ], $actor);

            return $exam->refresh();
        });
    }
}
