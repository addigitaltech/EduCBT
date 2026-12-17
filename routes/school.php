<?php

use App\Http\Controllers\School\AcademicsController;
use App\Http\Controllers\School\ClassController;
use App\Http\Controllers\School\CredentialController;
use App\Http\Controllers\School\ImportController;
use App\Http\Controllers\School\SchoolProfileController;
use App\Http\Controllers\School\SetupController;
use App\Http\Controllers\School\StaffController;
use App\Http\Controllers\School\StudentController;
use App\Http\Controllers\School\SubjectController;
use App\Profiles\School\Http\DashboardController;
use Illuminate\Support\Facades\Route;

// Routes that exist ONLY in the school profile.
Route::middleware(['auth', 'account.active', 'password.changed'])->group(function (): void {
    Route::get('/', DashboardController::class)->name('dashboard');

    // ---- Guided setup -------------------------------------------------------
    Route::middleware('can:school.profile.manage')->prefix('setup')->group(function (): void {
        Route::get('/', [SetupController::class, 'index'])->name('setup.index');
        Route::post('/finish', [SetupController::class, 'finish'])->name('setup.finish');
        Route::get('/{step}', [SetupController::class, 'show'])->name('setup.show');
        Route::post('/profile', [SetupController::class, 'saveProfile'])->name('setup.profile.save');
        Route::post('/academic', [SetupController::class, 'saveAcademic'])->name('setup.academic.save');
        Route::post('/classes', [SetupController::class, 'saveClasses'])->name('setup.classes.save');
        Route::post('/subjects', [SetupController::class, 'saveSubjects'])->name('setup.subjects.save');
        Route::post('/{step}/skip', [SetupController::class, 'skip'])->name('setup.skip');
    });

    Route::get('/settings/school', [SchoolProfileController::class, 'edit'])->middleware('can:school.profile.manage')->name('settings.school');
    Route::put('/settings/school', [SchoolProfileController::class, 'update'])->middleware('can:school.profile.manage')->name('settings.school.update');

    // ---- Academics ----------------------------------------------------------
    Route::prefix('academics')->group(function (): void {
        Route::get('/', [AcademicsController::class, 'index'])->middleware('can:academics.view')->name('academics.index');

        Route::middleware('can:academics.view')->group(function (): void {
            Route::get('/sessions', [AcademicsController::class, 'sessions'])->name('academics.sessions');
            Route::get('/classes', [ClassController::class, 'index'])->name('academics.classes');
            Route::get('/classes/{schoolClass}', [ClassController::class, 'edit'])->name('academics.classes.edit');
            Route::get('/subjects', [SubjectController::class, 'index'])->name('academics.subjects');
        });

        Route::middleware('can:academics.manage')->group(function (): void {
            Route::post('/sessions', [AcademicsController::class, 'storeSession'])->name('academics.sessions.store');
            Route::put('/sessions/{academicSession}', [AcademicsController::class, 'updateSession'])->name('academics.sessions.update');
            Route::post('/sessions/{academicSession}/activate', [AcademicsController::class, 'activateSession'])->name('academics.sessions.activate');
            Route::post('/sessions/{academicSession}/close', [AcademicsController::class, 'closeSession'])->name('academics.sessions.close');
            Route::delete('/sessions/{academicSession}', [AcademicsController::class, 'destroySession'])->name('academics.sessions.destroy');
            Route::post('/sessions/{academicSession}/terms', [AcademicsController::class, 'storeTerm'])->name('academics.terms.store');
            Route::put('/terms/{term}', [AcademicsController::class, 'updateTerm'])->name('academics.terms.update');
            Route::post('/terms/{term}/activate', [AcademicsController::class, 'activateTerm'])->name('academics.terms.activate');
            Route::delete('/terms/{term}', [AcademicsController::class, 'destroyTerm'])->name('academics.terms.destroy');

            Route::post('/classes', [ClassController::class, 'store'])->name('academics.classes.store');
            Route::put('/classes/{schoolClass}', [ClassController::class, 'update'])->name('academics.classes.update');
            Route::post('/classes/{schoolClass}/status', [ClassController::class, 'status'])->name('academics.classes.status');
            Route::put('/classes/{schoolClass}/subjects', [ClassController::class, 'updateSubjects'])->name('academics.classes.subjects');
            Route::post('/classes/{schoolClass}/arms', [ClassController::class, 'storeArm'])->name('academics.arms.store');
            Route::put('/arms/{classArm}', [ClassController::class, 'updateArm'])->name('academics.arms.update');
            Route::delete('/arms/{classArm}', [ClassController::class, 'destroyArm'])->name('academics.arms.destroy');
            Route::post('/levels', [ClassController::class, 'storeLevel'])->name('academics.levels.store');

            Route::post('/subjects', [SubjectController::class, 'store'])->name('academics.subjects.store');
            Route::put('/subjects/{subject}', [SubjectController::class, 'update'])->name('academics.subjects.update');
            Route::post('/subjects/{subject}/status', [SubjectController::class, 'status'])->name('academics.subjects.status');
        });
    });

    // ---- Students -----------------------------------------------------------
    Route::prefix('students')->group(function (): void {
        Route::get('/', [StudentController::class, 'index'])->middleware('can:students.view')->name('students.index');
        Route::get('/export', [StudentController::class, 'export'])->middleware('can:students.view')->name('students.export');
        Route::get('/create', [StudentController::class, 'create'])->middleware('can:students.manage')->name('students.create');
        Route::post('/', [StudentController::class, 'store'])->middleware('can:students.manage')->name('students.store');

        Route::get('/credentials', [CredentialController::class, 'studentsForm'])->middleware('can:students.credentials')->name('students.credentials.form');
        Route::post('/credentials', [CredentialController::class, 'studentsIssue'])->middleware('can:students.credentials')->name('students.credentials.issue');

        Route::get('/{student}', [StudentController::class, 'show'])->middleware('can:students.view')->name('students.show');
        Route::get('/{student}/edit', [StudentController::class, 'edit'])->middleware('can:students.manage')->name('students.edit');
        Route::put('/{student}', [StudentController::class, 'update'])->middleware('can:students.manage')->name('students.update');
        Route::post('/{student}/enrol', [StudentController::class, 'enrol'])->middleware('can:students.manage')->name('students.enrol');
        Route::post('/{student}/enrolment/end', [StudentController::class, 'endEnrolment'])->middleware('can:students.manage')->name('students.enrolment.end');
        Route::post('/{student}/status', [StudentController::class, 'status'])->middleware('can:students.manage')->name('students.status');
        Route::post('/{student}/credentials', [StudentController::class, 'credentials'])->middleware('can:students.credentials')->name('students.credentials');
        Route::post('/{student}/guardians', [StudentController::class, 'addGuardian'])->middleware('can:students.manage')->name('students.guardians.add');
        Route::delete('/{student}/guardians/{guardian}', [StudentController::class, 'removeGuardian'])->middleware('can:students.manage')->name('students.guardians.remove');
    });

    // ---- Staff --------------------------------------------------------------
    Route::prefix('staff')->group(function (): void {
        Route::get('/', [StaffController::class, 'index'])->middleware('can:staff.view')->name('staff.index');
        Route::get('/create', [StaffController::class, 'create'])->middleware('can:staff.manage')->name('staff.create');
        Route::post('/', [StaffController::class, 'store'])->middleware('can:staff.manage')->name('staff.store');
        Route::post('/credentials', [CredentialController::class, 'staffIssue'])->middleware('can:staff.manage')->name('staff.credentials');

        Route::get('/{user}', [StaffController::class, 'show'])->middleware('can:staff.view')->name('staff.show');
        Route::put('/{user}', [StaffController::class, 'update'])->middleware('can:staff.manage')->name('staff.update');
        Route::post('/{user}/assignments', [StaffController::class, 'assign'])->middleware('can:teaching.manage')->name('staff.assign');
        Route::delete('/{user}/assignments/{assignment}', [StaffController::class, 'unassign'])->middleware('can:teaching.manage')->name('staff.unassign');
    });

    // ---- Imports (permission depends on the kind; checked in the controller and form requests) ----
    Route::prefix('imports')->group(function (): void {
        Route::get('/batch/{batch}', [ImportController::class, 'show'])->name('imports.show');
        Route::post('/batch/{batch}/mapping', [ImportController::class, 'mapping'])->name('imports.mapping');
        Route::post('/batch/{batch}/commit', [ImportController::class, 'commit'])->name('imports.commit');
        Route::get('/batch/{batch}/problems', [ImportController::class, 'errors'])->name('imports.errors');
        Route::delete('/batch/{batch}', [ImportController::class, 'cancel'])->name('imports.cancel');

        Route::get('/{kind}/create', [ImportController::class, 'create'])->whereIn('kind', ['students', 'staff', 'questions'])->name('imports.create');
        Route::get('/{kind}/template', [ImportController::class, 'template'])->whereIn('kind', ['students', 'staff', 'questions'])->name('imports.template');
        Route::post('/{kind}', [ImportController::class, 'store'])->whereIn('kind', ['students', 'staff', 'questions'])->name('imports.store');
    });
});
