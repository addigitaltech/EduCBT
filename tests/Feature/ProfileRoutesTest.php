<?php

use App\Support\Profile\Profile;
use Illuminate\Support\Facades\Route;

it('registers school-only routes in the school profile and never in central', function (): void {
    foreach (['students.index', 'staff.index', 'academics.sessions', 'setup.index', 'imports.show', 'settings.school'] as $name) {
        expect(Route::has($name))->toBe(Profile::current()->isSchool());
    }
});

it('does not show school navigation or settings tabs in the central profile', function (): void {
    $page = $this->actingAs(adminUser())->get('/settings/users')->assertOk();

    if (Profile::current()->isCentral()) {
        $page->assertDontSee('School profile')->assertDontSee('Students');
    } else {
        $page->assertSee('School profile')->assertSee('Students');
    }
});

it('has no school tables in the central database and no central-only tables in a school', function (): void {
    $schoolTables = ['students', 'student_enrollments', 'classes', 'academic_sessions', 'import_batches', 'school_profile', 'teaching_assignments'];

    foreach ($schoolTables as $table) {
        expect(\Illuminate\Support\Facades\Schema::hasTable($table))->toBe(Profile::current()->isSchool());
    }

    // Shared taxonomy tables exist in both profiles.
    expect(\Illuminate\Support\Facades\Schema::hasTable('subjects'))->toBeTrue()
        ->and(\Illuminate\Support\Facades\Schema::hasTable('education_levels'))->toBeTrue();
});

it('has the question bank tables and routes in both profiles, and the taxonomy screen only in central', function (): void {
    $p = Profile::current()->isSchool() ? 'local_' : '';

    foreach (['questions', 'question_versions', 'question_options', 'question_answers', 'question_explanations', 'question_media', 'question_examination_mappings'] as $table) {
        expect(\Illuminate\Support\Facades\Schema::hasTable($p.$table))->toBeTrue();
    }

    foreach (['topics', 'examination_categories'] as $table) {
        expect(\Illuminate\Support\Facades\Schema::hasTable($table))->toBeTrue();
    }

    expect(\Illuminate\Support\Facades\Schema::hasTable('local_question_sync_status'))->toBe(Profile::current()->isSchool());
    expect(Route::has('questions.index'))->toBeTrue()->and(Route::has('topics.index'))->toBeTrue()
        ->and(Route::has('taxonomy.index'))->toBe(Profile::current()->isCentral())
        ->and(Route::has('questions.fork'))->toBeTrue();
});

it('has the examination tables and routes only in the school profile', function (): void {
    $tables = ['examinations', 'exam_blueprints', 'exam_blueprint_topics', 'exam_blueprint_difficulties', 'exam_questions', 'exam_assignments', 'exam_attempts', 'exam_attempt_questions', 'exam_attempt_keys', 'student_answers', 'student_answer_files', 'exam_activity_logs', 'exam_results'];

    foreach ($tables as $table) {
        expect(\Illuminate\Support\Facades\Schema::hasTable($table))->toBe(Profile::current()->isSchool());
    }

    expect(Route::has('exams.index'))->toBe(Profile::current()->isSchool())->and(Route::has('student.exams'))->toBe(Profile::current()->isSchool());
});
