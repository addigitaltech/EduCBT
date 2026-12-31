<?php

namespace App\Http\Controllers\School;

use App\Domain\Results\Actions\ResultWorkflow;
use App\Http\Controllers\Controller;
use App\Domain\Results\ResultQueries;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ClassResultController extends Controller
{
    public function __construct(private readonly ResultQueries $data) {}

    public function index(Request $request): View
    {
        $this->viewer($request);

        return view('school.results.classes', [
            'terms' => $this->data->names('terms'),
            'classes' => $this->data->names('classes'),
            'versions' => $this->data->versions(),
        ]);
    }

    public function compute(Request $request, ResultWorkflow $workflow): RedirectResponse
    {
        $data = $request->validate(['term_id' => 'required|exists:terms,id', 'class_id' => 'required|exists:classes,id']);
        try {
            $workflow->compute((int) $data['term_id'], (int) $data['class_id']);
        } catch (DomainException $e) {
            return back()->withErrors(['result' => $e->getMessage()]);
        }

        return back();
    }

    public function approve(Request $request, ResultWorkflow $workflow, int $version): RedirectResponse
    {
        $record = $this->data->version($version) ?? abort(404);
        try {
            if (! $this->data->isLatest($record)) {
                throw new DomainException('A newer version exists. Approve that one.');
            }
            $workflow->approve($version, $request->user()->id);
        } catch (DomainException $e) {
            return back()->withErrors(['result' => $e->getMessage()]);
        }

        return back();
    }

    public function remarks(int $version): View
    {
        $record = $this->data->version($version) ?? abort(404);
        abort_if($this->data->hasApproved($record), 409, 'Remarks are locked after approval.');

        return view('school.results.remarks', [
            'version' => $record,
            'students' => $this->data->cardStudents(array_keys(json_decode($record->rows, true))),
            'remarks' => $this->data->remarks($record->term_id),
            'traits' => ResultQueries::TRAITS,
        ]);
    }

    public function saveRemarks(Request $request, int $version): RedirectResponse
    {
        $record = $this->data->version($version) ?? abort(404);
        abort_if($this->data->hasApproved($record), 409, 'Remarks are locked after approval.');
        $rows = $request->validate([
            'rows' => 'required|array',
            'rows.*.teacher_remark' => 'nullable|string|max:255',
            'rows.*.principal_remark' => 'nullable|string|max:255',
            'rows.*.ratings.*' => 'nullable|integer|between:1,5',
        ])['rows'];
        abort_if(array_diff(array_keys($rows), array_keys(json_decode($record->rows, true))) !== [], 403);
        $this->data->saveRemarks($record->term_id, $rows);

        return back()->with('status', 'Remarks saved.');
    }

    /** Printable report cards, from an approved version only. */
    public function cards(Request $request, int $version): View
    {
        $this->viewer($request);
        $record = $this->data->version($version);
        abort_unless($record?->status === 'approved', 404);
        $rows = json_decode($record->rows, true);

        return view('school.results.cards', [
            'rows' => $rows,
            'remarks' => $this->data->remarks($record->term_id),
            'traits' => ResultQueries::TRAITS,
            'cumulative' => $this->data->cumulative($record),
            'students' => $this->data->cardStudents(array_keys($rows)),
            'subjects' => $this->data->names('subjects'),
            'components' => $this->data->components(),
            'term' => $this->data->names('terms')->get($record->term_id),
            'class' => $this->data->names('classes')->get($record->class_id),
        ]);
    }

    private function viewer(Request $request): void
    {
        abort_unless($request->user()->can('results.review') || $request->user()->can('results.approve'), 403);
    }
}
