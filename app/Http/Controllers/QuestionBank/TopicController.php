<?php

namespace App\Http\Controllers\QuestionBank;

use App\Domain\Academics\Models\Subject;
use App\Domain\QuestionBank\Actions\ManageTopics;
use App\Domain\QuestionBank\Models\ExaminationCategory;
use App\Domain\QuestionBank\Models\Topic;
use App\Domain\QuestionBank\Actions\ManageExaminationCategories;
use App\Http\Requests\QuestionBank\ExaminationCategoryRequest;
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
            'examCategories' => ExaminationCategory::query()->orderBy('sort_order')->get(),
            'categories' => Topic::query()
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

    public function update(TopicRequest $request, Topic $topic, ManageTopics $topics): RedirectResponse
    {
        return $this->attempt(fn () => $topics->save($topic, $request->validated(), $request->user()), 'Saved.');
    }

    public function status(Request $request, Topic $topic, ManageTopics $topics): RedirectResponse
    {
        abort_unless($request->user()->can('topics.manage'), 403);
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'archived'])]]);

        return $this->attempt(fn () => $topics->setStatus($topic, $data['status'], $request->user()), $data['status'] === 'archived' ? 'Archived.' : 'Active again.');
    }

    public function storeCategory(ExaminationCategoryRequest $request, ManageExaminationCategories $categories): RedirectResponse
    {
        return $this->attempt(fn () => $categories->save(null, $request->validated(), $request->user()), 'Examination category added.');
    }

    public function updateCategory(ExaminationCategoryRequest $request, ExaminationCategory $category, ManageExaminationCategories $categories): RedirectResponse
    {
        return $this->attempt(fn () => $categories->save($category, $request->validated(), $request->user()), 'Saved.');
    }

    public function categoryStatus(Request $request, ExaminationCategory $category, ManageExaminationCategories $categories): RedirectResponse
    {
        abort_unless($request->user()->can('topics.manage'), 403);
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'archived'])]]);

        return $this->attempt(fn () => $categories->setStatus($category, $data['status'], $request->user()), $data['status'] === 'archived' ? 'Archived.' : 'Active again.');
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
