<?php

namespace App\Http\Controllers\School;

use App\Domain\Results\Actions\ResultWorkflow;
use App\Http\Controllers\Controller;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ClassResultController extends Controller
{
    public function index(Request $request): View
    {
        $this->viewer($request);

        return view('school.results.classes', [
            'terms' => DB::table('terms')->pluck('name', 'id'),
            'classes' => DB::table('classes')->pluck('name', 'id'),
            'versions' => DB::table('result_versions')->orderByDesc('id')->paginate(30),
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
        $record = DB::table('result_versions')->find($version) ?? abort(404);
        $latest = DB::table('result_versions')->where(['term_id' => $record->term_id, 'class_id' => $record->class_id])->max('version_no');
        try {
            if ((int) $latest !== (int) $record->version_no) {
                throw new DomainException('A newer version exists. Approve that one.');
            }
            $workflow->approve($version, $request->user()->id);
        } catch (DomainException $e) {
            return back()->withErrors(['result' => $e->getMessage()]);
        }

        return back();
    }

    /** Printable report cards, from an approved version only. */
    public function cards(Request $request, int $version): View
    {
        $this->viewer($request);
        $record = DB::table('result_versions')->where('status', 'approved')->find($version) ?? abort(404);
        $rows = json_decode($record->rows, true);

        return view('school.results.cards', [
            'rows' => $rows,
            'students' => DB::table('student_enrollments as e')->join('students as s', 's.id', '=', 'e.student_id')
                ->whereIn('e.id', array_keys($rows))->orderBy('s.last_name')
                ->get(['e.id', 's.admission_no', 's.first_name', 's.last_name']),
            'subjects' => DB::table('subjects')->pluck('name', 'id'),
            'components' => DB::table('assessment_components')->orderBy('id')->pluck('name', 'code'),
            'term' => DB::table('terms')->where('id', $record->term_id)->value('name'),
            'class' => DB::table('classes')->where('id', $record->class_id)->value('name'),
        ]);
    }

    private function viewer(Request $request): void
    {
        abort_unless($request->user()->can('results.review') || $request->user()->can('results.approve'), 403);
    }
}
