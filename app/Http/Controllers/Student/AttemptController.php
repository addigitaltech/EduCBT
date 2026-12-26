<?php

namespace App\Http\Controllers\Student;

use App\Domain\Exams\Actions\AttemptRunner;
use App\Domain\Exams\Models\ExamAttempt;
use App\Domain\Exams\Support\ExamRuleViolation;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The live examination screens. SECURITY RULE: nothing in this class may read or mention the
 * answer key. Candidate-facing data comes only from the attempt's question snapshot and answers.
 * An architecture test reads this file and fails if that rule is broken.
 */
class AttemptController extends Controller
{
    use ResolvesStudent;

    public function __construct(private AttemptRunner $runner) {}

    /** Opening the page claims the attempt for this browser session (a session open elsewhere is replaced). */
    public function take(Request $request, ExamAttempt $attempt): View|RedirectResponse
    {
        $this->ownAttempt($request, $attempt);
        $attempt = $this->runner->claim($attempt, $request->session()->getId());

        if (! $attempt->isInProgress()) {
            return redirect()->route('student.attempts.complete', $attempt);
        }

        return view('student.exams.take', ['attempt' => $attempt->load('exam')]);
    }

    public function state(Request $request, ExamAttempt $attempt): JsonResponse
    {
        $this->ownAttempt($request, $attempt);

        return response()->json($this->runner->state($attempt));
    }

    public function answer(Request $request, ExamAttempt $attempt, string $question): JsonResponse
    {
        $this->ownAttempt($request, $attempt);

        $payload = $request->validate([
            'client_seq' => ['required', 'integer', 'min:1'],
            'selected_option_uuid' => ['sometimes', 'nullable', 'uuid'],
            'answer_text' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'is_flagged' => ['sometimes', 'boolean'],
        ]);

        return $this->guard(fn () => response()->json($this->runner->saveAnswer($attempt, $question, $payload, $request->session()->getId())));
    }

    public function event(Request $request, ExamAttempt $attempt): JsonResponse
    {
        $this->ownAttempt($request, $attempt);

        $data = $request->validate([
            'type' => ['required', 'string', 'max:32'],
            'client_event_id' => ['nullable', 'uuid'],
            'client_time' => ['nullable', 'date'],
            'payload' => ['nullable', 'array'],
        ]);

        return $this->guard(function () use ($attempt, $data, $request): JsonResponse {
            $this->runner->logEvent($attempt, $data['type'], $data['client_event_id'] ?? null, $data['client_time'] ?? null, $data['payload'] ?? null, $request->session()->getId());

            return response()->json(['ok' => true]);
        });
    }

    public function submit(Request $request, ExamAttempt $attempt): JsonResponse
    {
        $this->ownAttempt($request, $attempt);

        return $this->guard(function () use ($attempt, $request): JsonResponse {
            $done = $this->runner->submitByCandidate($attempt, $request->session()->getId());

            return response()->json(['ok' => true, 'status' => $done->status, 'redirect' => route('student.attempts.complete', $attempt)]);
        });
    }

    /** Pictures that belong to this attempt's own snapshot, and nothing else. */
    public function media(Request $request, ExamAttempt $attempt, string $uuid): BinaryFileResponse
    {
        $this->ownAttempt($request, $attempt);

        $file = $attempt->questions()->get()->flatMap(fn ($q) => $q->media_json ?? [])->firstWhere('uuid', $uuid);
        abort_if($file === null || ! Storage::disk('local')->exists($file['path']), 404);

        return response()->file(Storage::disk('local')->path($file['path']), [
            'Content-Type' => $file['mime_type'], 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=3600', 'Content-Disposition' => 'inline',
        ]);
    }

    private function guard(\Closure $step): JsonResponse
    {
        try {
            return $step();
        } catch (ExamRuleViolation $e) {
            $status = match ($e->reason) {
                'session_replaced', 'finished', 'expired' => 409,
                'unknown_question' => 404,
                'not_assigned' => 403,
                default => 422,
            };

            return response()->json(['message' => $e->getMessage(), 'reason' => $e->reason], $status);
        }
    }
}
