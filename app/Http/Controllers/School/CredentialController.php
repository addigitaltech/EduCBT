<?php

namespace App\Http\Controllers\School;

use App\Domain\Academics\Models\ClassArm;
use App\Domain\Academics\Models\SchoolClass;
use App\Domain\Audit\AuditLogger;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\User;
use App\Domain\School\Actions\CredentialIssuer;
use App\Domain\School\Models\Student;
use App\Domain\School\Models\StudentEnrollment;
use App\Http\Controllers\Controller;
use App\Http\Requests\School\CredentialsRequest;
use App\Support\Profile\Profile;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Bulk sign-in details. The list of new passwords is shown once, in the response
 * to the request, and cannot be shown again. Nothing here stores a password.
 */
class CredentialController extends Controller
{
    public function studentsForm(): View
    {
        return view('school.students.credentials', [
            'classes' => SchoolClass::query()->where('status', 'active')->with(['arms' => fn ($q) => $q->where('status', 'active')])->orderBy('sort_order')->get(),
        ]);
    }

    public function studentsIssue(CredentialsRequest $request, CredentialIssuer $issuer, AuditLogger $audit): Response|\Illuminate\Http\RedirectResponse
    {
        $data = $request->validated();
        $class = SchoolClass::query()->findOrFail($data['class_id']);

        $arm = null;
        if (($data['arm_id'] ?? null) !== null) {
            $arm = ClassArm::query()->where('id', $data['arm_id'])->where('class_id', $class->id)->firstOrFail();
        }

        if ($data['scope'] === 'all' && ! $request->boolean('confirm_reset')) {
            return back()->withErrors(['confirm_reset' => 'Tick the box to confirm that you want to replace existing passwords.'])->withInput();
        }

        $students = Student::query()
            ->where('status', Student::ACTIVE)
            ->whereHas('enrollments', function ($e) use ($class, $arm): void {
                $e->where('status', StudentEnrollment::CURRENT)->where('class_id', $class->id)
                    ->when($arm, fn ($q) => $q->where('arm_id', $arm->id));
            })
            ->when($data['scope'] === 'pending_only', fn ($q) => $q->whereHas('user', fn ($u) => $u->where('status', UserStatus::Pending->value)))
            ->with('user')
            ->orderBy('last_name')->orderBy('first_name')
            ->get();

        if ($students->isEmpty()) {
            return back()->withErrors(['class_id' => $data['scope'] === 'pending_only'
                ? 'Every student in this class already has sign-in details. Choose "Replace all passwords" if you need new ones.'
                : 'There are no active students in this class.'])->withInput();
        }

        $slips = $students->map(fn (Student $s) => $issuer->issueForStudent($s, $request->user(), $s->credentialEvents()->exists() ? 'reset' : 'issued'))->all();

        $audit->record('student.credentials_bulk', 'class', $class->uuid, null, ['students' => count($slips), 'scope' => $data['scope']], $request->user());

        return response()->view('school.students.credential-slips', [
            'slips' => $slips,
            'title' => $class->name.($arm ? ' '.$arm->name : ''),
            'back' => route('students.credentials.form'),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function staffIssue(Request $request, CredentialIssuer $issuer, AuditLogger $audit): Response|\Illuminate\Http\RedirectResponse
    {
        abort_unless($request->user()->can('staff.manage'), 403);

        $pending = User::query()
            ->where('user_type', UserType::staffFor(Profile::current()))
            ->where('status', UserStatus::Pending->value)
            ->orderBy('name')
            ->get();

        if ($pending->isEmpty()) {
            return redirect()->route('staff.index')->with('status', 'No staff are waiting for sign-in details.');
        }

        $slips = $pending->map(fn (User $u) => $issuer->issueForStaff($u, $request->user()))->all();
        $audit->record('staff.credentials_bulk', 'user', null, null, ['staff' => count($slips)], $request->user());

        return response()->view('school.students.credential-slips', [
            'slips' => $slips,
            'title' => 'New staff',
            'back' => route('staff.index'),
            'staff' => true,
        ])->header('Cache-Control', 'no-store, private');
    }
}
