<?php

namespace App\Http\Controllers\QuestionBank;

use App\Domain\Academics\Models\EducationLevel;
use App\Domain\Academics\Models\Subject;
use App\Domain\QuestionBank\Actions\ExportQuestions;
use App\Domain\QuestionBank\Actions\ForkQuestion;
use App\Domain\QuestionBank\Actions\QuestionWorkflow;
use App\Domain\QuestionBank\Actions\SaveQuestion;
use App\Domain\QuestionBank\Models\Question;
use App\Domain\QuestionBank\Models\QuestionTopic;
use App\Domain\QuestionBank\Models\QuestionVersion;
use App\Domain\QuestionBank\Support\QuestionAccess;
use App\Domain\QuestionBank\Support\QuestionQuery;
use App\Domain\QuestionBank\Support\QuestionRuleViolation;
use App\Http\Controllers\Controller;
use App\Http\Requests\QuestionBank\QuestionRequest;
use App\Support\Profile\Profile;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class QuestionController extends Controller
{
    public function __construct(private QuestionAccess $access, private QuestionQuery $queries) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $filters = QuestionQuery::filtersFrom($request->query());

        $questions = $this->queries->build($user, $filters)
            ->with(['subject', 'topic.parent', 'currentVersion', 'creator:id,name'])
            ->latest('updated_at')->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('questions.index', [
            'questions' => $questions,
            'filters' => $filters,
            'subjects' => Subject::query()->orderBy('name')->get(),
            'topics' => QuestionTopic::query()->with('parent')->orderBy('subject_id')->orderBy('parent_id')->orderBy('sort_order')->get(),
        ]);
    }

    public function export(Request $request, ExportQuestions $export): StreamedResponse
    {
        $user = $request->user();
        $filters = QuestionQuery::filtersFrom($request->query());

        return Response::streamDownload(function () use ($export, $user, $filters): void {
            $out = fopen('php://output', 'w');
            $export->write($user, $filters, $out);
            fclose($out);
        }, 'questions-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function create(Request $request): View
    {
        return view('questions.form', $this->formData($request) + [
            'question' => null,
            'version' => null,
            'defaults' => ['rights_status' => Profile::current()->isSchool() ? 'owned' : 'unknown', 'difficulty' => 'medium'],
        ]);
    }

    public function store(QuestionRequest $request, SaveQuestion $save): RedirectResponse
    {
        try {
            $question = $save->create($request->content(), $request->user(), $request->uploads());
        } catch (QuestionRuleViolation $e) {
            return back()->withInput()->withErrors(['question' => $e->getMessage()]);
        }

        return redirect()->route('questions.show', $question)->with('status', 'Question saved as a draft. Send it for review when it is ready.');
    }

    public function show(Request $request, Question $question): View
    {
        $user = $request->user();
        abort_unless($this->access->canView($user, $question), 403);

        $question->load(['subject', 'topic.parent', 'level', 'creator:id,name', 'approver:id,name', 'reviews.actor:id,name']);
        $current = QuestionVersion::query()->with(['options', 'answerKey', 'media'])->find($question->current_version_id);
        $approved = $question->approved_version_id !== null && $question->approved_version_id !== $question->current_version_id
            ? QuestionVersion::query()->with(['options', 'answerKey', 'media'])->find($question->approved_version_id)
            : null;

        return view('questions.show', [
            'question' => $question,
            'current' => $current,
            'approved' => $approved,
            'versions' => $question->versions()->get(['id', 'version_number', 'created_at', 'created_by']),
            'canEdit' => $this->access->canEdit($user, $question),
            'canManage' => $this->access->canManage($user, $question),
            'canFork' => $this->access->canFork($user, $question),
            'canReview' => $user->can('questions.review') && $question->status === Question::IN_REVIEW,
            'ownApprovalBlocked' => $question->created_by === $user->getKey() && ! $user->can('questions.approve_own'),
        ]);
    }

    public function edit(Request $request, Question $question): View|RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->access->canView($user, $question) && $this->access->canManage($user, $question), 403);

        if (! $this->access->canEdit($user, $question)) {
            return redirect()->route('questions.show', $question)->withErrors(['question' => 'This question cannot be changed right now. '.($question->status === Question::IN_REVIEW ? 'Take it out of review first.' : 'Restore it first.')]);
        }

        $version = QuestionVersion::query()->with(['options', 'answerKey', 'media'])->findOrFail($question->current_version_id);

        return view('questions.form', $this->formData($request) + ['question' => $question, 'version' => $version, 'defaults' => []]);
    }

    public function update(QuestionRequest $request, Question $question, SaveQuestion $save): RedirectResponse
    {
        abort_unless($this->access->canView($request->user(), $question), 403);

        try {
            $save->update($question, $request->content(), $request->user(), $request->uploads(), $request->removals());
        } catch (QuestionRuleViolation $e) {
            return back()->withInput()->withErrors(['question' => $e->getMessage()]);
        }

        $question->refresh();

        return redirect()->route('questions.show', $question)->with('status', $question->status === Question::DRAFT && $question->approved_version_id !== null
            ? 'Saved as a new version. The previously approved version stays in use until this one is approved.'
            : 'Question saved.');
    }

    public function submit(Request $request, Question $question, QuestionWorkflow $workflow): RedirectResponse
    {
        $this->authorizeManage($request, $question);

        return $this->run($question, fn () => $workflow->submit($question, $request->user(), $request->input('note')), 'Sent for review.');
    }

    public function withdraw(Request $request, Question $question, QuestionWorkflow $workflow): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->access->canView($user, $question) && ($this->access->canManage($user, $question) || $user->can('questions.review')), 403);

        return $this->run($question, fn () => $workflow->withdraw($question, $user), 'Taken out of review. You can edit it again.');
    }

    public function approve(Request $request, Question $question, QuestionWorkflow $workflow): RedirectResponse
    {
        abort_unless($this->access->canView($request->user(), $question), 403);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:2000']]);

        return $this->run($question, fn () => $workflow->approve($question, $request->user(), $data['note'] ?? null), 'Question approved.');
    }

    public function requestChanges(Request $request, Question $question, QuestionWorkflow $workflow): RedirectResponse
    {
        abort_unless($this->access->canView($request->user(), $question), 403);
        $data = $request->validate(['note' => ['required', 'string', 'max:2000']], ['note.required' => 'Say what needs to change, so the author knows what to fix.']);

        return $this->run($question, fn () => $workflow->requestChanges($question, $request->user(), $data['note']), 'Sent back to the author.');
    }

    public function archive(Request $request, Question $question, QuestionWorkflow $workflow): RedirectResponse
    {
        $this->authorizeManage($request, $question);

        return $this->run($question, fn () => $workflow->archive($question, $request->user()), 'Question archived.');
    }

    public function restore(Request $request, Question $question, QuestionWorkflow $workflow): RedirectResponse
    {
        $this->authorizeManage($request, $question);

        return $this->run($question, fn () => $workflow->restore($question, $request->user()), 'Question restored.');
    }

    public function fork(Request $request, Question $question, ForkQuestion $fork): RedirectResponse
    {
        abort_unless($this->access->canFork($request->user(), $question), 403);

        try {
            $copy = $fork->fork($question, $request->user());
        } catch (QuestionRuleViolation $e) {
            return redirect()->route('questions.show', $question)->withErrors(['question' => $e->getMessage()]);
        }

        return redirect()->route('questions.edit', $copy)->with('status', 'This is your own copy. The central question is unchanged.');
    }

    private function authorizeManage(Request $request, Question $question): void
    {
        $user = $request->user();

        abort_unless($this->access->canView($user, $question) && $this->access->canManage($user, $question), 403);
    }

    private function run(Question $question, Closure $step, string $done): RedirectResponse
    {
        try {
            $step();
        } catch (QuestionRuleViolation $e) {
            return redirect()->route('questions.show', $question)->withErrors(['question' => $e->getMessage()]);
        }

        return redirect()->route('questions.show', $question)->with('status', $done);
    }

    /** @return array<string, mixed> */
    private function formData(Request $request): array
    {
        $writable = $this->access->writableSubjectIds($request->user());

        return [
            'subjects' => Subject::query()->where('status', 'active')->when($writable !== null, fn ($q) => $q->whereIn('id', $writable))->orderBy('name')->get(),
            'topics' => QuestionTopic::query()->with('parent')->where('status', 'active')->orderBy('subject_id')->orderBy('parent_id')->orderBy('sort_order')->get(),
            'levels' => EducationLevel::query()->where('status', 'active')->orderBy('sort_order')->get(),
        ];
    }
}
