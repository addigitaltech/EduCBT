<?php

use App\Domain\Academics\Models\ClassArm;
use App\Domain\Academics\Models\EducationLevel;
use App\Domain\Academics\Models\SchoolClass;
use App\Domain\Academics\Models\Subject;

beforeEach(fn () => skipUnlessSchool());

it('creates a class with one default arm and blocks a duplicate name in any letter case', function (): void {
    $admin = adminUser();

    $this->actingAs($admin)->post('/academics/classes', ['name' => 'JSS 1'])->assertRedirect();
    $class = SchoolClass::query()->firstOrFail();

    expect($class->arms()->pluck('name')->all())->toBe(['A']);

    $this->post('/academics/classes', ['name' => 'jss 1'])->assertSessionHasErrors('name');
    $this->put(route('academics.classes.update', $class), ['name' => 'JSS One'])->assertRedirect();
    expect($class->fresh()->name)->toBe('JSS One');
});

it('adds, renames and removes arms with sensible limits', function (): void {
    $admin = adminUser();
    $class = makeClass('JSS 1', ['A']);
    $arm = $class->arms->first();

    $this->actingAs($admin)->post(route('academics.arms.store', $class), ['name' => 'B'])->assertRedirect();
    $this->post(route('academics.arms.store', $class), ['name' => 'B'])->assertSessionHasErrors('name');
    $this->put(route('academics.arms.update', $arm), ['name' => 'B'])->assertSessionHasErrors('name');
    $this->put(route('academics.arms.update', $arm), ['name' => 'Gold'])->assertRedirect();

    $b = ClassArm::query()->where('class_id', $class->id)->where('name', 'B')->firstOrFail();
    $this->delete(route('academics.arms.destroy', $b))->assertRedirect();
    expect($class->arms()->count())->toBe(1);

    $this->delete(route('academics.arms.destroy', $arm->fresh()))->assertSessionHasErrors('arm');
});

it('keeps an arm that students have been enrolled in', function (): void {
    $admin = adminUser();
    activeSession();
    $class = makeClass('JSS 1', ['A', 'B']);
    $arm = $class->arms->first();
    enrolStudent(makeStudent(), $arm);

    $this->actingAs($admin)->delete(route('academics.arms.destroy', $arm))->assertSessionHasErrors('arm');
    expect(ClassArm::query()->whereKey($arm->id)->exists())->toBeTrue();
});

it('will not archive a class that still has students enrolled', function (): void {
    $admin = adminUser();
    activeSession();
    $class = makeClass();
    $student = makeStudent();
    enrolStudent($student, $class->arms->first());

    $this->actingAs($admin)->post(route('academics.classes.status', $class), ['status' => 'archived'])->assertSessionHasErrors('class');
    expect($class->fresh()->status)->toBe('active');

    app(\App\Domain\School\Actions\ManageEnrollments::class)->end($student, 'withdrawn', $admin);
    $this->post(route('academics.classes.status', $class), ['status' => 'archived'])->assertRedirect();
    expect($class->fresh()->status)->toBe('archived');
});

it('adds levels and links a class to one', function (): void {
    $admin = adminUser();

    $this->actingAs($admin)->post('/academics/levels', ['level_name' => 'Junior Secondary'])->assertRedirect();
    $this->post('/academics/levels', ['level_name' => 'Junior Secondary'])->assertSessionHasErrors('level_name');

    $level = EducationLevel::query()->firstOrFail();
    $this->post('/academics/classes', ['name' => 'JSS 1', 'education_level_id' => $level->id])->assertRedirect();

    expect(SchoolClass::query()->first()->education_level_id)->toBe($level->id);
});

it('creates subjects with unique names and codes', function (): void {
    $admin = adminUser();

    $this->actingAs($admin)->post('/academics/subjects', ['name' => 'Mathematics', 'code' => 'mat'])->assertRedirect();
    expect(Subject::query()->firstOrFail()->code)->toBe('MAT');

    $this->post('/academics/subjects', ['name' => 'mathematics'])->assertSessionHasErrors('name');
    $this->post('/academics/subjects', ['name' => 'Maths', 'code' => 'MAT'])->assertSessionHasErrors('code');
    $this->post('/academics/subjects', ['name' => 'Bad code', 'code' => 'no spaces'])->assertSessionHasErrors('code');
});

it('archives and restores a subject', function (): void {
    $subject = makeSubject();

    $this->actingAs(adminUser())->post(route('academics.subjects.status', $subject), ['status' => 'archived'])->assertRedirect();
    expect($subject->fresh()->status)->toBe('archived');

    $this->post(route('academics.subjects.status', $subject), ['status' => 'active'])->assertRedirect();
    expect($subject->fresh()->status)->toBe('active');
});

it('chooses which subjects a class takes and which are compulsory', function (): void {
    $class = makeClass();
    $maths = makeSubject('Mathematics');
    $art = makeSubject('Art');
    makeSubject('Unused');

    $this->actingAs(adminUser())->put(route('academics.classes.subjects', $class), [
        'subjects' => [$maths->id, $art->id],
        'compulsory' => [$maths->id],
    ])->assertRedirect();

    $taken = $class->fresh()->subjects->pluck('pivot.is_compulsory', 'name')->all();
    expect($taken)->toEqual(['Art' => 0, 'Mathematics' => 1]);

    $this->put(route('academics.classes.subjects', $class), ['subjects' => [999999]])->assertSessionHasErrors('subjects');
});
