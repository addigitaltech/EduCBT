<?php

namespace App\Http\Controllers\Student;

use App\Domain\Exams\Actions\FeedbackBuilder;
use App\Domain\Exams\Models\ExamAttempt;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** After an attempt is handed in: what the student may see, decided by the examination's feedback policy. */
class CompletionController extends Controller
{
    use ResolvesStudent;

    public function __invoke(Request $request, ExamAttempt $attempt, FeedbackBuilder $feedback): View|RedirectResponse
    {
        $this->ownAttempt($request, $attempt);

        if ($attempt->isInProgress()) {
            return redirect()->route('student.attempts.take', $attempt);
        }

        return view('student.exams.complete', ['attempt' => $attempt->load('exam.subject'), 'feedback' => $feedback->for($attempt)]);
    }
}
