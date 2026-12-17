<?php

namespace App\Http\Controllers\School;

use App\Domain\Academics\Actions\ApplyClassPreset;
use App\Domain\Academics\Actions\ManageClasses;
use App\Domain\Academics\Actions\ManageSessions;
use App\Domain\Academics\Actions\ManageSubjects;
use App\Domain\Academics\Actions\ManageTerms;
use App\Domain\Academics\AcademicPresets;
use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Models\SchoolClass;
use App\Domain\Academics\Models\Term;
use App\Domain\Audit\AuditLogger;
use App\Domain\School\Actions\SaveSchoolProfile;
use App\Domain\School\Models\SchoolProfile;
use App\Domain\School\Support\SetupWizard;
use App\Http\Controllers\Controller;
use App\Http\Requests\School\SchoolProfileRequest;
use App\Http\Requests\School\SetupAcademicRequest;
use App\Http\Requests\School\SetupClassesRequest;
use App\Http\Requests\School\SetupSubjectsRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** The guided school setup. Every step can be saved and resumed; optional steps can be skipped. */
class SetupController extends Controller
{
    public function __construct(private SetupWizard $wizard) {}

    public function index(): RedirectResponse
    {
        return redirect()->route('setup.show', $this->wizard->nextStep());
    }

    public function show(string $step): View
    {
        abort_unless(SetupWizard::isStep($step), 404);

        return view('school.setup.'.$step, [
            'step' => $step,
            'steps' => SetupWizard::STEPS,
            'statuses' => $this->wizard->statuses(),
            'requiredComplete' => $this->wizard->requiredComplete(),
            'profile' => SchoolProfile::currentOrNew(),
            'session' => AcademicSession::active(),
            'term' => Term::active(),
            'classes' => SchoolClass::query()->where('status', 'active')->orderBy('sort_order')->get(),
            'classPresets' => AcademicPresets::classStructures(),
            'subjectSets' => AcademicPresets::subjectSets(),
            'subjectCount' => \App\Domain\Academics\Models\Subject::query()->count(),
            'staffCount' => \App\Domain\School\Models\StaffProfile::query()->count(),
            'studentCount' => \App\Domain\School\Models\Student::query()->count(),
        ]);
    }

    public function saveProfile(SchoolProfileRequest $request, SaveSchoolProfile $save): RedirectResponse
    {
        $save->handle($request->validated(), $request->file('logo'), $request->boolean('remove_logo'), $request->user());

        return redirect()->route('setup.index')->with('status', 'School profile saved.');
    }

    public function saveAcademic(
        SetupAcademicRequest $request,
        ManageSessions $sessions,
        ManageTerms $terms,
    ): RedirectResponse {
        $data = $request->validated();
        $actor = $request->user();

        $termRows = collect($data['terms'])
            ->filter(fn (array $row) => ($row['name'] ?? '') !== '' || ($row['starts_on'] ?? '') !== '' || ($row['ends_on'] ?? '') !== '')
            ->values();

        if ($termRows->isEmpty()) {
            throw ValidationException::withMessages(['terms' => 'Add at least one term.']);
        }

        foreach ($termRows as $index => $row) {
            if (($row['name'] ?? '') === '' || ($row['starts_on'] ?? '') === '' || ($row['ends_on'] ?? '') === '' || $row['ends_on'] <= $row['starts_on']) {
                throw ValidationException::withMessages(['terms' => 'Term '.($index + 1).' needs a name, a start date and an end date that is after the start.']);
            }
        }

        if ((int) $data['current_term'] > $termRows->count()) {
            throw ValidationException::withMessages(['current_term' => 'Choose one of the terms you entered.']);
        }

        DB::transaction(function () use ($data, $termRows, $sessions, $terms, $actor): void {
            $session = $sessions->save(null, [
                'name' => $data['session_name'],
                'starts_on' => $data['session_starts_on'],
                'ends_on' => $data['session_ends_on'],
            ], $actor);

            $created = [];
            foreach ($termRows as $row) {
                $created[] = $terms->create($session, ['name' => $row['name'], 'starts_on' => $row['starts_on'], 'ends_on' => $row['ends_on']], $actor);
            }

            $sessions->activate($session, $actor);
            $terms->activate($created[(int) $data['current_term'] - 1], $actor);
        });

        return redirect()->route('setup.index')->with('status', 'Academic structure saved.');
    }

    public function saveClasses(
        SetupClassesRequest $request,
        ApplyClassPreset $preset,
        ManageClasses $classes,
    ): RedirectResponse {
        $data = $request->validated();
        $actor = $request->user();
        $added = 0;

        $armNames = collect(preg_split('/[,\n]+/', (string) ($data['arm_names'] ?? '')) ?: [])
            ->map(fn ($a) => trim($a))->filter()->unique()->values();

        DB::transaction(function () use ($data, $preset, $classes, $actor, $armNames, &$added): void {
            $before = SchoolClass::query()->pluck('id')->all();

            if (($data['preset'] ?? '') !== '') {
                $added += $preset->handle($data['preset'], $actor);
            }

            $names = collect(preg_split('/\n+/', (string) ($data['class_names'] ?? '')) ?: [])->map(fn ($n) => trim($n))->filter();
            foreach ($names as $name) {
                if (! SchoolClass::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->exists()) {
                    $classes->saveClass(null, ['name' => $name], $actor);
                    $added++;
                }
            }

            // Use the arm names the school chose for the classes created just now.
            if ($armNames->isNotEmpty()) {
                foreach (SchoolClass::query()->whereNotIn('id', $before)->get() as $class) {
                    foreach ($armNames as $armName) {
                        if (! $class->arms()->where('name', $armName)->exists()) {
                            $classes->addArm($class, $armName, $actor);
                        }
                    }

                    $default = $class->arms()->where('name', ManageClasses::DEFAULT_ARM)->first();
                    if ($default !== null && ! $armNames->contains(ManageClasses::DEFAULT_ARM)) {
                        $classes->removeArm($default, $actor);
                    }
                }
            }
        });

        if ($added === 0 && ! SchoolClass::query()->exists()) {
            throw ValidationException::withMessages(['class_names' => 'Choose a class structure or type at least one class name.']);
        }

        return redirect()->route('setup.index')->with('status', $added > 0 ? "{$added} class(es) added." : 'Classes unchanged.');
    }

    public function saveSubjects(SetupSubjectsRequest $request, ManageSubjects $subjects): RedirectResponse
    {
        $data = $request->validated();
        $names = [];

        foreach ($data['sets'] ?? [] as $key) {
            $names = array_merge($names, AcademicPresets::subjectSets()[$key]['subjects'] ?? []);
        }

        $names = array_merge($names, preg_split('/[\n,]+/', (string) ($data['subject_names'] ?? '')) ?: []);

        $added = $subjects->addMany($names, $request->user());

        if ($added === 0 && ! \App\Domain\Academics\Models\Subject::query()->exists()) {
            throw ValidationException::withMessages(['subject_names' => 'Choose a subject list or type at least one subject.']);
        }

        return redirect()->route('setup.index')->with('status', "{$added} subject(s) added.");
    }

    public function skip(string $step): RedirectResponse
    {
        $this->wizard->skip($step);

        return redirect()->route('setup.index');
    }

    public function finish(Request $request, AuditLogger $audit): RedirectResponse
    {
        if (! $this->wizard->requiredComplete()) {
            return redirect()->route('setup.show', $this->wizard->nextStep())
                ->withErrors(['setup' => 'Finish the required steps first.']);
        }

        $this->wizard->finish();
        $audit->record('school.setup_completed', 'school_profile', null, null, null, $request->user());

        return redirect()->route('dashboard')->with('status', 'School setup is complete.');
    }
}
