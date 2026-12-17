<?php

namespace App\Http\Controllers\Central;

use App\Domain\Academics\Actions\ManageClasses;
use App\Domain\Academics\Actions\ManageSubjects;
use App\Domain\Academics\Models\EducationLevel;
use App\Domain\Academics\Models\Subject;
use App\Http\Controllers\Controller;
use App\Http\Requests\Central\LevelRequest;
use App\Http\Requests\Central\SubjectRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Central platform: the subjects and education levels that questions are filed under. */
class TaxonomyController extends Controller
{
    public function index(): View
    {
        return view('central.taxonomy', [
            'subjects' => Subject::query()->orderBy('name')->get(),
            'levels' => EducationLevel::query()->orderBy('sort_order')->get(),
        ]);
    }

    public function storeSubject(SubjectRequest $request, ManageSubjects $subjects): RedirectResponse
    {
        $subjects->save(null, $request->validated(), $request->user());

        return redirect()->route('taxonomy.index')->with('status', 'Subject added.');
    }

    public function updateSubject(SubjectRequest $request, Subject $subject, ManageSubjects $subjects): RedirectResponse
    {
        $subjects->save($subject, $request->validated(), $request->user());

        return redirect()->route('taxonomy.index')->with('status', 'Subject saved.');
    }

    public function subjectStatus(Request $request, Subject $subject, ManageSubjects $subjects): RedirectResponse
    {
        abort_unless($request->user()->can('taxonomy.manage'), 403);
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'archived'])]]);

        $subjects->setStatus($subject, $data['status'], $request->user());

        return redirect()->route('taxonomy.index')->with('status', $data['status'] === 'archived' ? 'Subject archived.' : 'Subject is active again.');
    }

    public function storeLevel(LevelRequest $request, ManageClasses $classes): RedirectResponse
    {
        $classes->createLevel($request->validated('level_name'), $request->user());

        return redirect()->route('taxonomy.index')->with('status', 'Level added.');
    }
}
