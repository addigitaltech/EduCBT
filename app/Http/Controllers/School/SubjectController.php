<?php

namespace App\Http\Controllers\School;

use App\Domain\Academics\Actions\ManageSubjects;
use App\Domain\Academics\Models\Subject;
use App\Http\Controllers\Controller;
use App\Http\Requests\School\SubjectRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SubjectController extends Controller
{
    public function index(): View
    {
        return view('school.academics.subjects', [
            'subjects' => Subject::query()->withCount('classes')->orderBy('name')->get(),
        ]);
    }

    public function store(SubjectRequest $request, ManageSubjects $subjects): RedirectResponse
    {
        $subjects->save(null, $request->validated(), $request->user());

        return redirect()->route('academics.subjects')->with('status', 'Subject added.');
    }

    public function update(SubjectRequest $request, Subject $subject, ManageSubjects $subjects): RedirectResponse
    {
        $subjects->save($subject, $request->validated(), $request->user());

        return redirect()->route('academics.subjects')->with('status', 'Subject saved.');
    }

    public function status(Request $request, Subject $subject, ManageSubjects $subjects): RedirectResponse
    {
        abort_unless($request->user()->can('academics.manage'), 403);
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'archived'])]]);

        $subjects->setStatus($subject, $data['status'], $request->user());

        return redirect()->route('academics.subjects')->with('status', $data['status'] === 'archived' ? 'Subject archived.' : 'Subject is active again.');
    }
}
