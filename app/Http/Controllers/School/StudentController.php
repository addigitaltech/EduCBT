<?php

namespace App\Http\Controllers\School;

use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Models\ClassArm;
use App\Domain\Academics\Models\SchoolClass;
use App\Domain\School\Actions\ManageEnrollments;
use App\Domain\School\Actions\ManageGuardians;
use App\Domain\School\Actions\ManageStudents;
use App\Domain\School\Models\Guardian;
use App\Domain\School\Models\Student;
use App\Domain\School\Models\StudentEnrollment;
use App\Domain\School\Support\StudentAccess;
use App\Http\Controllers\Controller;
use App\Http\Requests\School\EndEnrolmentRequest;
use App\Http\Requests\School\EnrolRequest;
use App\Http\Requests\School\GuardianRequest;
use App\Http\Requests\School\StudentRequest;
use App\Http\Requests\School\StudentStatusRequest;
use App\Support\Sql\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StudentController extends Controller
{
    public function __construct(private StudentAccess $access) {}

    public function index(Request $request): View
    {
        $filters = $this->filters($request);

        $students = $this->query($request, $filters)
            ->with(['currentEnrollment.schoolClass', 'currentEnrollment.arm', 'user:id,status'])
            ->orderBy('last_name')->orderBy('first_name')
            ->paginate(20)
            ->withQueryString();

        return view('school.students.index', [
            'students' => $students,
            'filters' => $filters,
            'classes' => SchoolClass::query()->where('status', 'active')->orderBy('sort_order')->get(),
            'session' => AcademicSession::active(),
        ]);
    }

    public function create(): View
    {
        return view('school.students.create');
    }

    public function store(StudentRequest $request, ManageStudents $students): RedirectResponse
    {
        $student = $students->create($request->validated(), $request->user());

        return redirect()->route('students.show', $student)
            ->with('status', 'Student added. Enrol them in a class, then issue their sign-in details.');
    }

    public function show(Request $request, Student $student): View
    {
        $this->authorizeView($request, $student);
        $tab = in_array($request->query('tab'), ['overview', 'enrolment', 'account'], true) ? $request->query('tab') : 'overview';

        return view('school.students.show', [
            'student' => $student->load(['user', 'guardians', 'currentEnrollment.schoolClass', 'currentEnrollment.arm']),
            'tab' => $tab,
            'history' => $student->enrollments()->with(['session', 'schoolClass', 'arm'])->get(),
            'classes' => SchoolClass::query()->where('status', 'active')->with(['arms' => fn ($q) => $q->where('status', 'active')])->orderBy('sort_order')->get(),
            'session' => AcademicSession::active(),
            'credentialEvents' => $student->credentialEvents()->limit(10)->get(),
        ]);
    }

    public function edit(Student $student): View
    {
        return view('school.students.edit', ['student' => $student]);
    }

    public function update(StudentRequest $request, Student $student, ManageStudents $students): RedirectResponse
    {
        $students->update($student, $request->validated(), $request->user());

        return redirect()->route('students.show', $student)->with('status', 'Student saved.');
    }

    public function enrol(EnrolRequest $request, Student $student, ManageEnrollments $enrollments): RedirectResponse
    {
        $arm = ClassArm::query()->with('schoolClass')->findOrFail($request->validated('arm_id'));

        $enrollments->enrol($student, $arm, $request->user());

        return redirect()->route('students.show', [$student, 'tab' => 'enrolment'])
            ->with('status', 'Enrolment saved: '.$arm->schoolClass->name.' '.$arm->name.'.');
    }

    public function endEnrolment(EndEnrolmentRequest $request, Student $student, ManageEnrollments $enrollments): RedirectResponse
    {
        $enrollments->end($student, $request->validated('reason'), $request->user());

        return redirect()->route('students.show', [$student, 'tab' => 'enrolment'])->with('status', 'Enrolment ended. The history is kept.');
    }

    public function status(StudentStatusRequest $request, Student $student, ManageStudents $students): RedirectResponse
    {
        $students->setStatus($student, $request->validated('status'), $request->user());

        return redirect()->route('students.show', $student)->with('status', 'Status changed to '.$student->fresh()->statusLabel().'.');
    }

    public function credentials(Request $request, Student $student, ManageStudents $students): \Illuminate\Http\Response
    {
        abort_unless($request->user()->can('students.credentials'), 403);

        $slip = $students->issueCredentials($student, $request->user(), $student->credentialEvents()->exists());

        // The password is shown once, in this response only. It is not stored and cannot be shown again.
        return response()->view('school.students.credential-slips', ['slips' => [$slip], 'title' => $student->fullName(), 'back' => route('students.show', $student)])
            ->header('Cache-Control', 'no-store, private');
    }

    public function addGuardian(GuardianRequest $request, Student $student, ManageGuardians $guardians): RedirectResponse
    {
        $guardians->add($student, $request->validated() + ['is_primary' => $request->boolean('is_primary')], $request->user());

        return redirect()->route('students.show', $student)->with('status', 'Guardian added.');
    }

    public function removeGuardian(Request $request, Student $student, Guardian $guardian, ManageGuardians $guardians): RedirectResponse
    {
        abort_unless($request->user()->can('students.manage'), 403);

        $guardians->remove($student, $guardian, $request->user());

        return redirect()->route('students.show', $student)->with('status', 'Guardian removed from this student.');
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $this->filters($request);
        $query = $this->query($request, $filters)->with(['currentEnrollment.schoolClass', 'currentEnrollment.arm'])->orderBy('last_name')->orderBy('first_name');

        return Response::streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Admission number', 'Last name', 'First name', 'Other names', 'Gender', 'Class', 'Arm', 'Status'], ',', '"', '\\');

            $query->chunk(200, function ($chunk) use ($out): void {
                foreach ($chunk as $student) {
                    fputcsv($out, array_map(fn ($v) => $this->safeCell((string) $v), [
                        $student->admission_no, $student->last_name, $student->first_name, $student->other_names, $student->gender,
                        $student->currentEnrollment?->schoolClass->name, $student->currentEnrollment?->arm->name, $student->statusLabel(),
                    ]), ',', '"', '\\');
                }
            });

            fclose($out);
        }, 'students.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }

    /** @return array{q?: string, class_id?: string, status?: string} */
    private function filters(Request $request): array
    {
        return $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'class_id' => ['nullable', 'integer'],
            'arm_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(array_keys(Student::STATUSES))],
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Student>
     */
    private function query(Request $request, array $filters): Builder
    {
        $query = $this->access->scope(Student::query(), $request->user());

        return $query
            ->when($filters['q'] ?? null, function (Builder $q, string $term): void {
                $like = Like::contains($term);
                $q->where(fn (Builder $w) => $w
                    ->whereRaw("admission_no like ? escape '!'", [$like])
                    ->orWhereRaw("first_name like ? escape '!'", [$like])
                    ->orWhereRaw("last_name like ? escape '!'", [$like]));
            })
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->when($filters['class_id'] ?? null, fn (Builder $q, $classId) => $q->whereHas('enrollments', function (Builder $e) use ($classId, $filters): void {
                $e->where('status', StudentEnrollment::CURRENT)->where('class_id', $classId)
                    ->when($filters['arm_id'] ?? null, fn (Builder $a, $armId) => $a->where('arm_id', $armId));
            }));
    }

    private function authorizeView(Request $request, Student $student): void
    {
        $user = $request->user();

        abort_unless($user->can('students.manage') || $this->access->canView($user, $student), 403);
    }

    private function safeCell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
