<?php

use App\Domain\Access\Models\Permission;
use App\Domain\Access\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\School\Actions\ManageStaff;
use App\Support\Profile\Profile;

beforeEach(fn () => skipUnlessSchool());

/** A teacher (students.view only) assigned to one class and arm. */
function teacherFor(\App\Domain\Academics\Models\ClassArm $arm, ?\App\Domain\Academics\Models\Subject $subject = null): User
{
    $teacher = userWith(['students.view']);
    app(ManageStaff::class)->assign($teacher, [
        'class_id' => $arm->class_id,
        'arm_id' => $arm->id,
        'subject_id' => $subject?->id ?? makeSubject('Subj '.uniqid())->id,
        'kind' => 'subject_teacher',
    ], adminUser());

    return $teacher;
}

it('shows a teacher only the students in the classes they are assigned to', function (): void {
    activeSession();
    $jss1 = makeClass('JSS 1', ['A', 'B']);
    $jss2 = makeClass('JSS 2', ['A']);

    $mine = makeStudent(['last_name' => 'Mine']);
    $sameClassOtherArm = makeStudent(['last_name' => 'OtherArm']);
    $otherClass = makeStudent(['last_name' => 'OtherClass']);
    $unenrolled = makeStudent(['last_name' => 'Nowhere']);
    enrolStudent($mine, $jss1->arms[0]);
    enrolStudent($sameClassOtherArm, $jss1->arms[1]);
    enrolStudent($otherClass, $jss2->arms[0]);

    $teacher = teacherFor($jss1->arms[0]);

    $this->actingAs($teacher)->get('/students')->assertOk()
        ->assertSee('Mine')->assertDontSee('OtherArm')->assertDontSee('OtherClass')->assertDontSee('Nowhere');

    $this->get(route('students.show', $mine))->assertOk();
    $this->get(route('students.show', $sameClassOtherArm))->assertForbidden();
    $this->get(route('students.show', $otherClass))->assertForbidden();
    $this->get(route('students.show', $unenrolled))->assertForbidden();
});

it('lets an all-class assignment see every arm of that class', function (): void {
    activeSession();
    $jss1 = makeClass('JSS 1', ['A', 'B']);
    $a = makeStudent(['last_name' => 'InArmA']);
    $b = makeStudent(['last_name' => 'InArmB']);
    enrolStudent($a, $jss1->arms[0]);
    enrolStudent($b, $jss1->arms[1]);

    $teacher = userWith(['students.view']);
    app(ManageStaff::class)->assign($teacher, ['class_id' => $jss1->id, 'arm_id' => null, 'subject_id' => null, 'kind' => 'class_teacher'], adminUser());

    $this->actingAs($teacher)->get('/students')->assertSee('InArmA')->assertSee('InArmB');
});

it('shows a teacher with no assignment nobody, and nothing without a current session', function (): void {
    activeSession();
    $class = makeClass();
    enrolStudent(makeStudent(['last_name' => 'Hidden']), $class->arms[0]);

    $this->actingAs(userWith(['students.view']))->get('/students')->assertOk()->assertDontSee('Hidden');

    $teacher = teacherFor($class->arms[0]);
    \App\Domain\Academics\Models\AcademicSession::query()->update(['status' => 'closed', 'active_flag' => null]);

    $this->actingAs($teacher)->get('/students')->assertOk()->assertDontSee('Hidden');
});

it('shows people with view-all, and managers, every student', function (): void {
    activeSession();
    $class = makeClass();
    $student = makeStudent(['last_name' => 'Visible']);
    enrolStudent($student, $class->arms[0]);

    $this->actingAs(userWith(['students.view', 'students.view_all']))->get('/students')->assertSee('Visible');
    $this->actingAs(userWith(['students.view', 'students.manage']))->get(route('students.show', $student))->assertOk();
});

it('applies the same scope to search, filters and the export', function (): void {
    activeSession();
    $jss1 = makeClass('JSS 1', ['A']);
    $jss2 = makeClass('JSS 2', ['A']);
    enrolStudent(makeStudent(['last_name' => 'Ours']), $jss1->arms[0]);
    enrolStudent(makeStudent(['last_name' => 'Theirs']), $jss2->arms[0]);
    $teacher = teacherFor($jss1->arms[0]);

    $this->actingAs($teacher)->get('/students?q=Thei')->assertDontSee('Theirs');
    $this->get('/students?class_id='.$jss2->id)->assertDontSee('Theirs');

    $csv = $this->get('/students/export')->assertOk()->streamedContent();
    expect($csv)->toContain('Ours')->not->toContain('Theirs');
});

it('protects the export from spreadsheet formula injection', function (): void {
    activeSession();
    $class = makeClass();
    enrolStudent(makeStudent(['first_name' => '=HYPERLINK("http://evil")', 'last_name' => 'Cell']), $class->arms[0]);

    $csv = $this->actingAs(adminUser())->get('/students/export')->streamedContent();

    expect($csv)->toContain("'=HYPERLINK");
});

it('keeps students out of staff areas and shows them a simple home', function (): void {
    $student = makeStudent(['admission_no' => 'ADM/777']);
    $student->user->forceFill(['status' => 'active'])->save();

    $this->actingAs($student->user->fresh());

    $this->get('/')->assertRedirect(route('student.exams'));
    foreach (['/students', '/staff', '/academics/sessions', '/settings/users', '/settings/school', '/setup/profile', '/imports/students/create', '/students/credentials'] as $uri) {
        $this->get($uri)->assertForbidden();
    }
});
