<?php

namespace App\Http\Controllers\School;

use App\Domain\Results\Actions\ResultWorkflow;
use App\Http\Controllers\Controller;
use App\Domain\Results\ResultQueries;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ScoreSheetController extends Controller
{
    public function __construct(private readonly ResultQueries $data) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('results.enter') || $request->user()->can('results.review'), 403);

        return view('school.results.index', [
            'sheets' => $this->data->sheets($request->user())->orderByDesc('score_sheets.id')->paginate(30),
            'lists' => [
                'term_id' => $this->data->names('terms'),
                'class_id' => $this->data->names('classes'),
                'subject_id' => $this->data->names('subjects'),
                'component_id' => $this->data->names('assessment_components'),
            ],
        ]);
    }

    public function component(Request $request): RedirectResponse
    {
        $this->data->addComponent($request->validate([
            'code' => 'required|alpha_dash|max:16|unique:assessment_components',
            'name' => 'required|max:80',
            'max_mark' => 'required|numeric|min:1|max:100',
        ]));

        return back();
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'term_id' => 'required|exists:terms,id',
            'class_id' => 'required|exists:classes,id',
            'subject_id' => 'required|exists:subjects,id',
            'component_id' => 'required|exists:assessment_components,id',
        ]);
        $this->data->openSheet($data);

        return back();
    }

    public function show(Request $request, int $sheet): View
    {
        $record = $this->find($request, $sheet);

        return view('school.results.sheet', [
            'sheet' => $record,
            'students' => $this->data->studentsFor($record, $request->user()),
            'canSubmit' => ! $this->data->armLimited($record, $request->user()),
            'exams' => $this->data->examsFor($record),
            'entries' => $this->data->entries($sheet),
            'editable' => $request->user()->can('results.enter') && in_array($record->status, ['draft', 'returned'], true),
        ]);
    }

    public function update(Request $request, int $sheet): RedirectResponse
    {
        abort_unless($request->user()->can('results.enter'), 403);
        $record = $this->find($request, $sheet);
        $rows = $request->validate([
            'rows' => 'required|array',
            'rows.*.score' => 'nullable|numeric',
            'rows.*.status' => 'required|in:entered,absent,excused',
        ])['rows'];

        $allowed = $this->data->studentsFor($record, $request->user())->pluck('id')->all();
        abort_if(array_diff(array_keys($rows), $allowed) !== [], 403);
        abort_if($request->boolean('submit') && $this->data->armLimited($record, $request->user()), 403);

        try {
            $this->data->saveScores($record->id, $rows, $request->boolean('submit') ? $request->user()->id : null);
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['rows' => $e->getMessage()]);
        }

        return back()->with('status', 'Scores saved.');
    }

    public function import(Request $request, int $sheet): RedirectResponse
    {
        $record = $this->find($request, $sheet);
        $examId = (int) $request->validate(['exam_id' => 'required|integer'])['exam_id'];
        abort_unless($this->data->examsFor($record)->has($examId), 404);

        try {
            $count = $this->data->importExam($record, $examId, $request->user());
        } catch (DomainException $e) {
            return back()->withErrors(['exam_id' => $e->getMessage()]);
        }

        return back()->with('status', "Imported {$count['imported']} scores. {$count['skipped']} students had no completed result.");
    }

    public function review(Request $request, ResultWorkflow $workflow, int $sheet): RedirectResponse
    {
        $record = $this->find($request, $sheet);
        abort_if($record->submitted_by === $request->user()->id, 403, 'Someone else must review your sheet.');
        $reason = $request->validate(['reason' => 'nullable|required_if:decision,return|max:255', 'decision' => 'required|in:approve,return']);
        try {
            $workflow->review($sheet, $request->user()->id, $reason['decision'] === 'return' ? $reason['reason'] : null);
        } catch (DomainException $e) {
            return back()->withErrors(['reason' => $e->getMessage()]);
        }

        return back();
    }

    private function find(Request $request, int $id): object
    {
        abort_unless($request->user()->can('results.enter') || $request->user()->can('results.review'), 403);

        return $this->data->sheets($request->user())->where('score_sheets.id', $id)->first() ?? abort(404);
    }
}
