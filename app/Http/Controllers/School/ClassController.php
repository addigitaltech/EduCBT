<?php

namespace App\Http\Controllers\School;

use App\Domain\Academics\Actions\ManageClasses;
use App\Domain\Academics\Models\ClassArm;
use App\Domain\Academics\Models\EducationLevel;
use App\Domain\Academics\Models\SchoolClass;
use App\Domain\Academics\Models\Subject;
use App\Http\Controllers\Controller;
use App\Http\Requests\School\ArmRequest;
use App\Http\Requests\School\ClassRequest;
use App\Http\Requests\School\ClassSubjectsRequest;
use App\Http\Requests\School\LevelRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ClassController extends Controller
{
    public function index(): View
    {
        return view('school.academics.classes', [
            'classes' => SchoolClass::query()->with(['level', 'arms'])->orderBy('sort_order')->get(),
            'levels' => EducationLevel::query()->orderBy('sort_order')->get(),
        ]);
    }

    public function store(ClassRequest $request, ManageClasses $classes): RedirectResponse
    {
        $class = $classes->saveClass(null, $request->validated(), $request->user());

        return redirect()->route('academics.classes.edit', $class)->with('status', 'Class added with one arm (A). Rename it or add more arms below.');
    }

    public function edit(SchoolClass $schoolClass): View
    {
        return view('school.academics.class-edit', [
            'class' => $schoolClass->load(['level', 'arms', 'subjects']),
            'levels' => EducationLevel::query()->orderBy('sort_order')->get(),
            'subjects' => Subject::query()->where('status', 'active')->orderBy('name')->get(),
            'taken' => $schoolClass->subjects->pluck('pivot.is_compulsory', 'id')->all(),
        ]);
    }

    public function update(ClassRequest $request, SchoolClass $schoolClass, ManageClasses $classes): RedirectResponse
    {
        $classes->saveClass($schoolClass, $request->validated(), $request->user());

        return redirect()->route('academics.classes.edit', $schoolClass)->with('status', 'Class saved.');
    }

    public function status(Request $request, SchoolClass $schoolClass, ManageClasses $classes): RedirectResponse
    {
        abort_unless($request->user()->can('academics.manage'), 403);
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'archived'])]]);

        $classes->setClassStatus($schoolClass, $data['status'], $request->user());

        return redirect()->route('academics.classes.edit', $schoolClass)->with('status', $data['status'] === 'archived' ? 'Class archived.' : 'Class is active again.');
    }

    public function storeArm(ArmRequest $request, SchoolClass $schoolClass, ManageClasses $classes): RedirectResponse
    {
        $classes->addArm($schoolClass, $request->validated('name'), $request->user());

        return redirect()->route('academics.classes.edit', $schoolClass)->with('status', 'Arm added.');
    }

    public function updateArm(ArmRequest $request, ClassArm $classArm, ManageClasses $classes): RedirectResponse
    {
        $classes->renameArm($classArm, $request->validated('name'), $request->user());

        return redirect()->route('academics.classes.edit', $classArm->schoolClass)->with('status', 'Arm renamed.');
    }

    public function destroyArm(Request $request, ClassArm $classArm, ManageClasses $classes): RedirectResponse
    {
        abort_unless($request->user()->can('academics.manage'), 403);
        $class = $classArm->schoolClass;

        $classes->removeArm($classArm, $request->user());

        return redirect()->route('academics.classes.edit', $class)->with('status', 'Arm deleted.');
    }

    public function storeLevel(LevelRequest $request, ManageClasses $classes): RedirectResponse
    {
        $classes->createLevel($request->validated('level_name'), $request->user());

        return redirect()->route('academics.classes')->with('status', 'Level added.');
    }

    public function updateSubjects(ClassSubjectsRequest $request, SchoolClass $schoolClass, ManageClasses $classes): RedirectResponse
    {
        $classes->syncSubjects(
            $schoolClass,
            (array) $request->input('subjects', []),
            (array) $request->input('compulsory', []),
            $request->user(),
        );

        return redirect()->route('academics.classes.edit', $schoolClass)->with('status', 'Subjects for this class saved.');
    }
}
