<?php

namespace App\Http\Controllers\School;

use App\Domain\Results\Actions\ResultWorkflow;
use App\Http\Controllers\Controller;
use DomainException;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ScoreSheetController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('results.enter') || $request->user()->can('results.review'), 403);

        return view('school.results.index', [
            'sheets' => $this->sheets($request)->orderByDesc('score_sheets.id')->paginate(30),
            'lists' => [
                'term_id' => DB::table('terms')->pluck('name', 'id'),
                'class_id' => DB::table('classes')->pluck('name', 'id'),
                'subject_id' => DB::table('subjects')->pluck('name', 'id'),
                'component_id' => DB::table('assessment_components')->pluck('name', 'id'),
            ],
        ]);
    }

    public function component(Request $request): RedirectResponse
    {
        DB::table('assessment_components')->insert($request->validate([
            'code' => 'required|alpha_dash|max:16|unique:assessment_components',
            'name' => 'required|max:80',
            'max_mark' => 'required|numeric|min:1|max:100',
        ]) + ['created_at' => now(), 'updated_at' => now()]);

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
        DB::table('score_sheets')->insertOrIgnore($data + ['created_at' => now(), 'updated_at' => now()]);

        return back();
    }

    public function show(Request $request, int $sheet): View
    {
        $record = $this->find($request, $sheet);

        return view('school.results.sheet', [
            'sheet' => $record,
            'students' => $this->students($record),
            'entries' => DB::table('score_entries')->where('sheet_id', $sheet)->get()->keyBy('enrolment_id'),
            'editable' => $request->user()->can('results.enter') && in_array($record->status, ['draft', 'returned'], true),
        ]);
    }

    public function update(Request $request, ResultWorkflow $workflow, int $sheet): RedirectResponse
    {
        abort_unless($request->user()->can('results.enter'), 403);
        $record = $this->find($request, $sheet);
        $rows = $request->validate([
            'rows' => 'required|array',
            'rows.*.score' => 'nullable|numeric',
            'rows.*.status' => 'required|in:entered,absent,excused',
        ])['rows'];

        try {
            DB::transaction(function () use ($request, $workflow, $record, $rows): void {
                abort_unless(in_array(DB::table('score_sheets')->lockForUpdate()->find($record->id)->status, ['draft', 'returned'], true), 409);
                foreach ($rows as $enrolment => $row) {
                    if ($row['status'] === 'entered' && ($row['score'] ?? null) === null) {
                        DB::table('score_entries')->where(['sheet_id' => $record->id, 'enrolment_id' => $enrolment])->delete();

                        continue;
                    }
                    $workflow->saveScore($record->id, (int) $enrolment, isset($row['score']) ? (float) $row['score'] : null, $row['status']);
                }
                if ($request->boolean('submit')) {
                    $workflow->submit($record->id, $request->user()->id);
                }
            });
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['rows' => $e->getMessage()]);
        }

        return back()->with('status', 'Scores saved.');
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

    /** Reviewers see every sheet; teachers see only their assigned class and subject. */
    private function sheets(Request $request): Builder
    {
        $query = DB::table('score_sheets')
            ->join('terms', 'terms.id', '=', 'score_sheets.term_id')
            ->join('classes', 'classes.id', '=', 'score_sheets.class_id')
            ->join('subjects', 'subjects.id', '=', 'score_sheets.subject_id')
            ->join('assessment_components', 'assessment_components.id', '=', 'score_sheets.component_id')
            ->select('score_sheets.*', 'terms.name as term', 'terms.session_id', 'classes.name as class', 'subjects.name as subject', 'assessment_components.name as component', 'assessment_components.max_mark');

        if (! $request->user()->can('results.review')) {
            $query->whereExists(fn (Builder $q) => $q->from('teaching_assignments')
                ->join('staff_profiles', 'staff_profiles.id', '=', 'teaching_assignments.staff_id')
                ->where('staff_profiles.user_id', $request->user()->id)
                ->where('kind', 'subject_teacher')
                ->whereColumn('teaching_assignments.session_id', 'terms.session_id')
                ->whereColumn('teaching_assignments.class_id', 'score_sheets.class_id')
                ->whereColumn('teaching_assignments.subject_id', 'score_sheets.subject_id'));
        }

        return $query;
    }

    private function find(Request $request, int $id): object
    {
        abort_unless($request->user()->can('results.enter') || $request->user()->can('results.review'), 403);

        return $this->sheets($request)->where('score_sheets.id', $id)->first() ?? abort(404);
    }

    private function students(object $sheet): \Illuminate\Support\Collection
    {
        return DB::table('student_enrollments as e')
            ->join('students as s', 's.id', '=', 'e.student_id')
            ->where(['e.class_id' => $sheet->class_id, 'e.session_id' => $sheet->session_id, 'e.status' => 'active'])
            ->orderBy('s.last_name')->orderBy('s.first_name')
            ->get(['e.id', 's.admission_no', 's.first_name', 's.last_name']);
    }
}
