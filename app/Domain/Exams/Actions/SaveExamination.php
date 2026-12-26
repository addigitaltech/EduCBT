<?php

namespace App\Domain\Exams\Actions;

use App\Domain\Academics\Models\SchoolClass;
use App\Domain\Academics\Models\Subject;
use App\Domain\Academics\Models\Term;
use App\Domain\Audit\AuditLogger;
use App\Domain\Exams\Models\Examination;
use App\Domain\Exams\Support\ExamRuleViolation;
use App\Domain\Identity\Models\User;
use App\Domain\QuestionBank\Models\ExaminationCategory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/** Creates and changes an examination while it is still a draft. A published examination is changed only through the officer controls. */
final class SaveExamination
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  title, category_id, session_id, term_id, class_id, subject_id, instructions, selection_method,
     *                                      duration_minutes, opens_at, closes_at (school-local date-times), hard_close, pass_mark,
     *                                      randomize_questions, randomize_options, access_code, clear_access_code, auto_submit_on_expiry, feedback_policy
     */
    public function handle(?Examination $exam, array $data, User $actor): Examination
    {
        if ($exam !== null && ! $exam->isDraft()) {
            throw new ExamRuleViolation('Only a draft examination can be changed. A published examination is changed with the officer controls.');
        }

        $clean = $this->clean($data);

        return DB::transaction(function () use ($exam, $clean, $actor, $data): Examination {
            $creating = $exam === null;
            $methodChanged = ! $creating && $exam->selection_method !== $clean['selection_method'];
            $exam ??= new Examination(['status' => Examination::DRAFT, 'created_by' => $actor->id]);

            $access = $exam->access_code_hash;
            if (! empty($data['clear_access_code'])) {
                $access = null;
            } elseif (trim((string) ($data['access_code'] ?? '')) !== '') {
                $access = Hash::make(trim((string) $data['access_code']));
            }

            $exam->fill($clean + ['access_code_hash' => $access, 'rules_json' => $exam->rules_json ?? ['schema' => 1, 'warning_minutes' => [5, 1]]])->save();

            if ($methodChanged) {
                // A different way of choosing questions starts from a clean slate.
                $exam->questions()->delete();
                $exam->blueprint?->delete();
            }

            $this->audit->record($creating ? 'exam.created' : 'exam.updated', 'examination', $exam->uuid, null, [
                'title' => $exam->title, 'selection_method' => $exam->selection_method, 'subject_id' => $exam->subject_id, 'class_id' => $exam->class_id,
            ], $actor);

            return $exam->refresh();
        });
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function clean(array $data): array
    {
        $title = trim((string) ($data['title'] ?? ''));

        if ($title === '' || mb_strlen($title) > 180) {
            throw new ExamRuleViolation('Give the examination a title of up to 180 characters.');
        }

        $category = ExaminationCategory::query()->find($data['category_id'] ?? null);
        $term = Term::query()->find($data['term_id'] ?? null);
        $class = SchoolClass::query()->find($data['class_id'] ?? null);
        $subject = Subject::query()->find($data['subject_id'] ?? null);

        if ($category === null || $category->status !== 'active') {
            throw new ExamRuleViolation('Choose an examination category.');
        }

        if ($term === null || (int) ($data['session_id'] ?? 0) !== $term->session_id) {
            throw new ExamRuleViolation('Choose a term that belongs to the chosen session.');
        }

        if ($class === null || $class->status !== 'active') {
            throw new ExamRuleViolation('Choose an active class.');
        }

        if ($subject === null || $subject->status !== 'active') {
            throw new ExamRuleViolation('Choose an active subject.');
        }

        $method = (string) ($data['selection_method'] ?? '');

        if (! array_key_exists($method, Examination::METHODS)) {
            throw new ExamRuleViolation('Choose how the questions will be selected.');
        }

        $duration = (int) ($data['duration_minutes'] ?? 0);

        if ($duration < 1 || $duration > 600) {
            throw new ExamRuleViolation('The duration must be between 1 and 600 minutes.');
        }

        $opens = $this->local($data['opens_at'] ?? null, 'opening');
        $closes = $this->local($data['closes_at'] ?? null, 'closing');

        if ($opens !== null && $closes !== null && ! $closes->gt($opens)) {
            throw new ExamRuleViolation('The closing time must be after the opening time.');
        }

        $hard = (bool) ($data['hard_close'] ?? false);

        if ($hard && $closes === null) {
            throw new ExamRuleViolation('A hard close needs a closing time.');
        }

        if ($closes !== null && $closes->lt($opens ?? now()->subYears(50))) {
            throw new ExamRuleViolation('The closing time must be after the opening time.');
        }

        $pass = ($data['pass_mark'] ?? '') === '' ? null : $data['pass_mark'];

        if ($pass !== null && (! is_numeric($pass) || (float) $pass < 0 || (float) $pass > 100)) {
            throw new ExamRuleViolation('The pass mark is a percentage between 0 and 100.');
        }

        $feedback = (string) ($data['feedback_policy'] ?? 'none');

        if (! array_key_exists($feedback, Examination::FEEDBACK)) {
            throw new ExamRuleViolation('Choose what students see after the exam.');
        }

        return [
            'title' => $title,
            'category_id' => $category->id,
            'session_id' => $term->session_id,
            'term_id' => $term->id,
            'class_id' => $class->id,
            'subject_id' => $subject->id,
            'instructions' => ($data['instructions'] ?? '') === '' ? null : mb_substr(trim((string) $data['instructions']), 0, 5000),
            'selection_method' => $method,
            'duration_minutes' => $duration,
            'opens_at' => $opens,
            'closes_at' => $closes,
            'hard_close' => $hard,
            'pass_mark' => $pass === null ? null : round((float) $pass, 2),
            'randomize_questions' => (bool) ($data['randomize_questions'] ?? false),
            'randomize_options' => (bool) ($data['randomize_options'] ?? false),
            'auto_submit_on_expiry' => (bool) ($data['auto_submit_on_expiry'] ?? true),
            'feedback_policy' => $feedback,
        ];
    }

    /** School-local text such as "2027-02-03T09:00" becomes a UTC time. */
    private function local(mixed $value, string $label): ?Carbon
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        try {
            return Carbon::parse((string) $value, config('profile.display_timezone', 'UTC'))->utc();
        } catch (\Throwable) {
            throw new ExamRuleViolation('The '.$label.' time is not a valid date and time.');
        }
    }
}
