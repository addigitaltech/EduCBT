<?php

namespace App\Http\Controllers\School;

use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Models\ClassArm;
use App\Domain\Academics\Models\SchoolClass;
use App\Domain\Academics\Models\Subject;
use App\Domain\Academics\Models\Term;
use App\Domain\Exams\Actions\ExamControl;
use App\Domain\Exams\Actions\ExamReadiness;
use App\Domain\Exams\Actions\ManageExamCandidates;
use App\Domain\Exams\Actions\ManageExamSelection;
use App\Domain\Exams\Actions\PublishExamination;
use App\Domain\Exams\Actions\SaveExamination;
use App\Domain\Exams\Models\ExamAssignment;
use App\Domain\Exams\Models\ExamAttempt;
use App\Domain\Exams\Models\ExamQuestion;
use App\Domain\Exams\Models\ExamResult;
use App\Domain\Exams\Models\Examination;
use App\Domain\Exams\Support\ExamRuleViolation;
use App\Domain\QuestionBank\Models\ExaminationCategory;
use App\Domain\QuestionBank\Models\Question;
use App\Domain\QuestionBank\Models\Topic;
use App\Domain\School\Models\Student;
use App\Http\Controllers\Controller;
use App\Http\Requests\Exams\ExaminationRequest;
use App\Support\CsvCell;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The examination officer's side: setup, publishing, monitoring and results. */
class ExamController extends Controller
{
    public const STEPS = ['details' => 'Details', 'questions' => 'Questions', 'candidates' => 'Students', 'review' => 'Review and publish'];

    public function index(Request $request): View
    {
        $view = in_array($request->query('view'), ['upcoming', 'ongoing', 'completed', 'draft', 'archived', 'all'], true) ? $request->query('view') : 'ongoing';
        $now = now();
        $query = Examination::query()->with(['category', 'schoolClass', 'subject'])->withCount(['assignments', 'attempts']);

        match ($view) {
            'draft' => $query->where('status', Examination::DRAFT),
            'archived' => $query->where('status', Examination::ARCHIVED),
            'upcoming' => $query->where('status', Examination::PUBLISHED)->where('opens_at', '>', $now),
            'ongoing' => $query->where('status', Examination::PUBLISHED)->where(fn ($q) => $q->whereNull('opens_at')->orWhere('opens_at', '<=', $now))->where(fn ($q) => $q->whereNull('closes_at')->orWhere('closes_at', '>=', $now)),
            'completed' => $query->where(fn ($q) => $q->where('status', Examination::ENDED)->orWhere(fn ($w) => $w->where('status', Examination::PUBLISHED)->where('closes_at', '<', $now))),
            default => null,
        };

        return view('exams.index', ['exams' => $query->latest('updated_at')->paginate(20)->withQueryString(), 'view' => $view]);
    }

    public function create(): View
    {
        return view('exams.details', $this->detailsData() + ['exam' => null]);
    }

    public function store(ExaminationRequest $request, SaveExamination $save): RedirectResponse
    {
        try {
            $exam = $save->handle(null, $request->content(), $request->user());
        } catch (ExamRuleViolation $e) {
            return back()->withInput()->withErrors(['exam' => $e->getMessage()]);
        }

        return redirect()->route('exams.setup', [$exam, 'questions'])->with('status', 'Examination saved as a draft. Now choose the questions.');
    }

    public function update(ExaminationRequest $request, Examination $exam, SaveExamination $save): RedirectResponse
    {
        try {
            $save->handle($exam, $request->content(), $request->user());
        } catch (ExamRuleViolation $e) {
            return back()->withInput()->withErrors(['exam' => $e->getMessage()]);
        }

        return redirect()->route('exams.setup', [$exam, 'questions'])->with('status', 'Details saved.');
    }

    public function setup(Request $request, Examination $exam, string $step): View|RedirectResponse
    {
        abort_unless(array_key_exists($step, self::STEPS), 404);

        if (! $exam->isDraft() && $step !== 'review') {
            return redirect()->route('exams.show', $exam);
        }

        $data = ['exam' => $exam->load(['category', 'schoolClass', 'subject', 'term']), 'steps' => self::STEPS, 'step' => $step];

        return match ($step) {
            'details' => view('exams.details', $this->detailsData() + $data),
            'questions' => view('exams.questions', $data + $this->questionsData($request, $exam)),
            'candidates' => view('exams.candidates', $data + $this->candidatesData($request, $exam)),
            default => view('exams.review', $data + ['problems' => app(ExamReadiness::class)->problems($exam)]),
        };
    }

    public function addQuestions(Request $request, Examination $exam, ManageExamSelection $selection): RedirectResponse
    {
        $data = $request->validate(['question_ids' => ['required', 'array', 'min:1'], 'question_ids.*' => ['integer']], ['question_ids.required' => 'Tick at least one question.']);

        return $this->run(fn () => $selection->addQuestions($exam, $data['question_ids'], $request->user()), [$exam, 'questions'], 'Questions added.');
    }

    public function removeQuestion(Request $request, Examination $exam, ExamQuestion $row, ManageExamSelection $selection): RedirectResponse
    {
        abort_unless($row->exam_id === $exam->id, 404);

        return $this->run(fn () => $selection->removeQuestion($exam, $row, $request->user()), [$exam, 'questions'], 'Question removed.');
    }

    public function setMarks(Request $request, Examination $exam, ExamQuestion $row, ManageExamSelection $selection): RedirectResponse
    {
        abort_unless($row->exam_id === $exam->id, 404);

        return $this->run(fn () => $selection->setMarks($exam, $row, $request->input('marks_override'), $request->user()), [$exam, 'questions'], 'Marks saved.');
    }

    public function saveBlueprint(Request $request, Examination $exam, ManageExamSelection $selection): RedirectResponse
    {
        $data = $request->validate([
            'total_questions' => ['required', 'integer', 'between:1,500'],
            'topics' => ['nullable', 'array'], 'topics.*' => ['nullable', 'integer', 'min:0', 'max:500'],
            'difficulties' => ['nullable', 'array'], 'difficulties.*' => ['nullable', 'integer', 'min:0', 'max:500'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        return $this->run(fn () => $selection->saveBlueprint($exam, $data, $request->user()), [$exam, 'candidates'], 'Saved. Now choose who sits the examination.', [$exam, 'questions']);
    }

    public function saveCandidates(Request $request, Examination $exam, ManageExamCandidates $candidates): RedirectResponse
    {
        $data = $request->validate([
            'mode' => ['required', 'in:class_arm,individual'],
            'arm_ids' => ['nullable', 'array'], 'arm_ids.*' => ['integer'],
            'student_ids' => ['nullable', 'array'], 'student_ids.*' => ['integer'],
        ]);

        return $this->run(fn () => $candidates->saveSelection($exam, $data, $request->user()), [$exam, 'review'], 'Students saved. Check everything, then publish.', [$exam, 'candidates']);
    }

    public function publish(Request $request, Examination $exam, PublishExamination $publish): RedirectResponse
    {
        try {
            $publish->handle($exam, $request->user());
        } catch (ExamRuleViolation $e) {
            return redirect()->route('exams.setup', [$exam, 'review'])->withErrors(['exam' => $e->getMessage()]);
        }

        return redirect()->route('exams.show', $exam)->with('status', 'Published. Assigned students can now see it.');
    }

    public function destroy(Request $request, Examination $exam, ExamControl $control): RedirectResponse
    {
        try {
            $control->discardDraft($exam, $request->user());
        } catch (ExamRuleViolation $e) {
            return back()->withErrors(['exam' => $e->getMessage()]);
        }

        return redirect()->route('exams.index', ['view' => 'draft'])->with('status', 'Draft deleted.');
    }

    /** Overview and live monitoring of a published examination. */
    public function show(Request $request, Examination $exam): View|RedirectResponse
    {
        if ($exam->isDraft()) {
            return redirect()->route('exams.setup', [$exam, 'details']);
        }

        $assignments = $exam->assignments()->with(['student', 'enrolment.schoolClass', 'enrolment.arm', 'attempt.result'])->get()->sortBy(fn ($a) => $a->student->last_name.$a->student->first_name)->values();
        $counts = ['assigned' => $assignments->count(), 'not_started' => 0, 'in_progress' => 0, 'submitted' => 0, 'void' => 0];

        foreach ($assignments as $assignment) {
            $attempt = $assignment->attempt;
            match (true) {
                $attempt === null => $counts['not_started']++,
                $attempt->status === ExamAttempt::IN_PROGRESS => $counts['in_progress']++,
                $attempt->status === ExamAttempt::VOID => $counts['void']++,
                default => $counts['submitted']++,
            };
        }

        return view('exams.show', [
            'exam' => $exam->load(['category', 'schoolClass', 'subject', 'term']),
            'assignments' => $assignments,
            'counts' => $counts,
            'questionCount' => $exam->questions()->count(),
            'students' => $request->user()->can('exams.monitor') && $exam->status === Examination::PUBLISHED
                ? Student::query()->where('status', Student::ACTIVE)->whereNotIn('id', $assignments->pluck('student_id'))->whereHas('enrollments', fn ($q) => $q->where('status', 'current'))->orderBy('last_name')->orderBy('first_name')->limit(300)->get()
                : collect(),
        ]);
    }

    public function extend(Request $request, Examination $exam, ExamAssignment $assignment, ExamControl $control): RedirectResponse
    {
        abort_unless($assignment->exam_id === $exam->id, 404);
        $data = $request->validate(['minutes' => ['required', 'integer', 'between:1,240']]);

        return $this->run(fn () => $control->extendTime($assignment, (int) $data['minutes'], $request->user()), [$exam, null], 'Extra time given.');
    }

    public function endAttempt(Request $request, Examination $exam, ExamAttempt $attempt, ExamControl $control): RedirectResponse
    {
        abort_unless($attempt->exam_id === $exam->id, 404);

        return $this->run(fn () => $control->endAttempt($attempt, $request->user()), [$exam, null], 'The attempt was ended and handed in.');
    }

    public function voidAttempt(Request $request, Examination $exam, ExamAttempt $attempt, ExamControl $control): RedirectResponse
    {
        abort_unless($attempt->exam_id === $exam->id, 404);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Say why the attempt is voided.']);

        return $this->run(fn () => $control->voidAttempt($attempt, $data['reason'], $request->user()), [$exam, null], 'The attempt was voided.');
    }

    public function end(Request $request, Examination $exam, ExamControl $control): RedirectResponse
    {
        return $this->run(fn () => $control->endExam($exam, $request->user()), [$exam, null], 'The examination has ended. Attempts in progress were handed in.');
    }

    public function archive(Request $request, Examination $exam, ExamControl $control): RedirectResponse
    {
        return $this->run(fn () => $control->archive($exam, $request->user()), [$exam, null], 'Archived.');
    }

    public function addCandidate(Request $request, Examination $exam, ExamControl $control): RedirectResponse
    {
        $data = $request->validate(['student_id' => ['required', 'integer', 'exists:students,id']], ['student_id.required' => 'Choose a student.']);

        return $this->run(fn () => $control->addLateCandidate($exam, Student::query()->findOrFail($data['student_id']), $request->user()), [$exam, null], 'Student added.');
    }

    public function results(Request $request, Examination $exam): View
    {
        $rows = ExamAttempt::query()->with(['student', 'result', 'assignment.enrolment.schoolClass', 'assignment.enrolment.arm'])->where('exam_id', $exam->id)
            ->whereIn('status', [ExamAttempt::SUBMITTED, ExamAttempt::AUTO_SUBMITTED, ExamAttempt::ENDED_BY_OFFICER, ExamAttempt::VOID])->get()
            ->sortBy(fn ($a) => $a->student->last_name.$a->student->first_name)->values();

        return view('exams.results', ['exam' => $exam->load(['category', 'schoolClass', 'subject']), 'rows' => $rows]);
    }

    public function exportResults(Request $request, Examination $exam): StreamedResponse
    {
        $rows = ExamAttempt::query()->with(['student', 'result'])->where('exam_id', $exam->id)->get()->sortBy(fn ($a) => $a->student->last_name.$a->student->first_name);

        return Response::streamDownload(function () use ($rows, $exam): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Admission number', 'Last name', 'First name', 'Status', 'Objective score', 'Total score', 'Total marks', 'Percentage', 'Passed', 'Marking'], ',', '"', '\\');

            foreach ($rows as $attempt) {
                $r = $attempt->result;
                fputcsv($out, array_map(fn ($v) => CsvCell::safe((string) $v), [
                    $attempt->student->admission_no, $attempt->student->last_name, $attempt->student->first_name, $attempt->status,
                    $r?->objective_score, $r?->total_score, $attempt->total_marks, $r?->percentage,
                    $r?->passed === null ? '' : ($r->passed ? 'yes' : 'no'), $attempt->marking_status,
                ]), ',', '"', '\\');
            }

            fclose($out);
        }, 'results-'.str($exam->title)->slug().'-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @param  array{0: Examination, 1: ?string}  $to  where to go when it worked
     * @param  array{0: Examination, 1: ?string}|null  $back  where to go when a rule was broken (defaults to $to)
     */
    private function run(Closure $step, array $to, string $done, ?array $back = null): RedirectResponse
    {
        $go = fn (array $t) => $t[1] === null ? redirect()->route('exams.show', $t[0]) : redirect()->route('exams.setup', [$t[0], $t[1]]);

        try {
            $step();
        } catch (ExamRuleViolation $e) {
            return $go($back ?? $to)->withErrors(['exam' => $e->getMessage()]);
        }

        return $go($to)->with('status', $done);
    }

    /** @return array<string, mixed> */
    private function detailsData(): array
    {
        $session = AcademicSession::active();

        return [
            'steps' => self::STEPS, 'step' => 'details',
            'categories' => ExaminationCategory::query()->where('status', 'active')->orderBy('sort_order')->get(),
            'sessions' => AcademicSession::query()->orderByDesc('starts_on')->get(),
            'terms' => Term::query()->orderBy('starts_on')->get(),
            'classes' => SchoolClass::query()->where('status', 'active')->orderBy('sort_order')->get(),
            'subjects' => Subject::query()->where('status', 'active')->orderBy('name')->get(),
            'activeSession' => $session, 'activeTerm' => Term::active(),
        ];
    }

    /** @return array<string, mixed> */
    private function questionsData(Request $request, Examination $exam): array
    {
        $data = ['chosen' => $exam->questions()->with('version.question')->get(), 'topics' => Topic::query()->where('subject_id', $exam->subject_id)->where('status', 'active')->with('parent')->orderBy('parent_key')->orderBy('sort_order')->get()];

        if ($exam->selection_method === Examination::MANUAL) {
            $taken = $exam->questions()->with('version')->get()->pluck('version.question_id')->all();
            $data['available'] = Question::query()->with(['topic', 'currentVersion'])->where('subject_id', $exam->subject_id)->whereNotNull('published_version_no')->where('status', '!=', Question::RETIRED)
                ->whereNotIn('id', $taken)
                ->when($request->query('q'), fn ($q, $term) => $q->whereIn('id', \App\Domain\QuestionBank\Models\QuestionVersion::query()->select('question_id')->whereColumn('version_no', (new Question)->getTable().'.published_version_no')->whereRaw("stem like ? escape '!'", [\App\Support\Sql\Like::contains(htmlspecialchars((string) $term, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'))])))
                ->when($request->query('topic_id'), fn ($q, $id) => $q->where('topic_id', (int) $id))
                ->orderBy('id')->paginate(25)->withQueryString();
        } else {
            $data['blueprint'] = $exam->blueprint()->with(['topics', 'difficulties'])->first();
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function candidatesData(Request $request, Examination $exam): array
    {
        $resolved = app(ManageExamCandidates::class)->resolve($exam);

        return [
            'arms' => ClassArm::query()->where('class_id', $exam->class_id)->orderBy('name')->get(),
            'selection' => $exam->assignment_selection ?? ['mode' => 'class_arm', 'arm_ids' => []],
            'resolved' => $resolved,
            'students' => Student::query()->where('status', Student::ACTIVE)->whereHas('enrollments', fn ($q) => $q->where('status', 'current'))->orderBy('last_name')->orderBy('first_name')->limit(500)->get(),
        ];
    }
}
