<?php

namespace App\Http\Controllers\QuestionBank;

use App\Domain\Academics\Models\Subject;
use App\Domain\QuestionBank\Actions\ManageTopics;
use App\Domain\QuestionBank\Models\QuestionTopic;
use App\Domain\QuestionBank\Support\QuestionRuleViolation;
use App\Http\Controllers\Controller;
use App\Http\Requests\QuestionBank\TopicRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TopicController extends Controller
{
    public function index(): View
    {
        return view('questions.topics', [
            'subjects' => Subject::query()->orderBy('name')->get(),
            'categories' => QuestionTopic::query()
                ->whereNull('parent_id')
                ->with(['children' => fn ($q) => $q->withCount('questions')])
                ->withCount('questions')
                ->orderBy('sort_order')->orderBy('name')
                ->get()
                ->groupBy('subject_id'),
        ]);
    }

    public function store(TopicRequest $request, ManageTopics $topics): RedirectResponse
    {
        return $this->attempt(fn () => $topics->save(null, $request->validated(), $request->user()), 'Added.');
    }

    public function update(TopicRequest $request, QuestionTopic $topic, ManageTopics $topics): RedirectResponse
    {
        return $this->attempt(fn () => $topics->save($topic, $request->validated(), $request->user()), 'Saved.');
    }

    public function status(Request $request, QuestionTopic $topic, ManageTopics $topics): RedirectResponse
    {
        abort_unless($request->user()->can('topics.manage'), 403);
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'archived'])]]);

        return $this->attempt(fn () => $topics->setStatus($topic, $data['status'], $request->user()), $data['status'] === 'archived' ? 'Archived.' : 'Active again.');
    }

    private function attempt(callable $step, string $done): RedirectResponse
    {
        try {
            $step();
        } catch (QuestionRuleViolation $e) {
            return redirect()->route('topics.index')->withInput()->withErrors(['topic' => $e->getMessage()]);
        }

        return redirect()->route('topics.index')->with('status', $done);
    }
}
