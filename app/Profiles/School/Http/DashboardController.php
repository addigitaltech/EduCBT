<?php

namespace App\Profiles\School\Http;

use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Models\Term;
use App\Domain\Identity\Enums\UserType;
use App\Domain\School\Models\SchoolProfile;
use App\Domain\School\Models\StaffProfile;
use App\Domain\School\Models\Student;
use App\Domain\School\Support\SetupWizard;
use App\Domain\System\Support\HealthChecker;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, HealthChecker $checker, SetupWizard $wizard): View|RedirectResponse
    {
        $user = $request->user();

        // Students go straight to their examinations.
        if ($user->user_type === UserType::Student) {
            return redirect()->route('student.exams');
        }

        $checks = $checker->run();
        $profile = SchoolProfile::current();

        return view('dashboard', [
            'heading' => 'School dashboard',
            'intro' => $profile?->name ?: 'Set up your school to get started.',
            'overall' => $checker->overall($checks),
            'school' => [
                'session' => AcademicSession::active(),
                'term' => Term::active(),
                'students' => $user->can('students.view_all') || $user->can('students.manage') ? Student::query()->where('status', Student::ACTIVE)->count() : null,
                'staff' => $user->can('staff.view') || $user->can('staff.manage') ? StaffProfile::query()->count() : null,
            ],
            'setupIncomplete' => $user->can('school.profile.manage') && ! $wizard->isComplete(),
            'setupNext' => $wizard->nextStep(),
        ]);
    }
}
