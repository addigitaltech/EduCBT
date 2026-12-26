<?php

namespace App\Http\Controllers\Student;

use App\Domain\Exams\Actions\AttemptRunner;
use App\Domain\Exams\Models\ExamAssignment;
use App\Domain\Exams\Models\Examination;
use App\Domain\Exams\Support\ExamRuleViolation;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** A student's list of examinations, the instructions page and the start button. */
class ExamController extends Controller
{
    use ResolvesStudent;

    public function index(Request $request): View
    {
        $student = $this->student($request);

        $assignments = ExamAssignment::query()->with(['exam.subject', 'exam.category', 'attempt'])->where('student_id', $student->id)->where('status', 'assigned')
            ->whereHas('exam', fn ($q) => $q->whereIn('status', [Examination::PUBLISHED, Examination::ENDED, Examination::ARCHIVED]))
            ->get()->sortByDesc(fn ($a) => $a->exam->opens_at ?? $a->exam->published_at)->values();

        return view('student.exams.index', ['student' => $student, 'assignments' => $assignments]);
    }

    public function show(Request $request, Examination $exam): View
    {
        $student = $this->student($request);
        $assignment = ExamAssignment::query()->with('attempt')->where('exam_id', $exam->id)->where('student_id', $student->id)->where('status', 'assigned')->firstOrFail();
        abort_if($exam->isDraft(), 404);

        return view('student.exams.show', ['exam' => $exam->load(['subject', 'category']), 'assignment' => $assignment, 'attempt' => $assignment->attempt]);
    }

    public function start(Request $request, Examination $exam, AttemptRunner $runner): RedirectResponse
    {
        $student = $this->student($request);
        $data = $request->validate(['access_code' => ['nullable', 'string', 'max:40']]);

        try {
            $attempt = $runner->start($exam, $student, $data['access_code'] ?? null, $request->session()->getId());
        } catch (ExamRuleViolation $e) {
            return redirect()->route('student.exams.show', $exam)->withErrors(['exam' => $e->getMessage()]);
        }

        return redirect()->route('student.attempts.take', $attempt);
    }
}
