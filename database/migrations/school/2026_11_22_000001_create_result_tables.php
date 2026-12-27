<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_components', function (Blueprint $t): void {
            $t->id();
            $t->string('code', 16)->unique();
            $t->string('name', 80);
            $t->decimal('max_mark', 6, 2);
            $t->timestamps();
        });
        Schema::create('score_sheets', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('term_id')->constrained('terms')->restrictOnDelete();
            $t->foreignId('class_id')->constrained('classes')->restrictOnDelete();
            $t->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $t->foreignId('component_id')->constrained('assessment_components')->restrictOnDelete();
            $t->string('status', 16)->default('draft');
            $t->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('return_reason')->nullable();
            $t->timestamps();
            $t->unique(['term_id', 'class_id', 'subject_id', 'component_id'], 'score_sheet_unique');
        });
        Schema::create('score_entries', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('sheet_id')->constrained('score_sheets')->restrictOnDelete();
            $t->foreignId('enrolment_id')->constrained('student_enrollments')->restrictOnDelete();
            $t->string('entry_status', 16)->default('not_entered');
            $t->decimal('score', 6, 2)->nullable();
            $t->timestamps();
            $t->unique(['sheet_id', 'enrolment_id']);
        });
        Schema::create('result_versions', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('term_id')->constrained('terms')->restrictOnDelete();
            $t->foreignId('class_id')->constrained('classes')->restrictOnDelete();
            $t->unsignedSmallInteger('version_no');
            $t->string('status', 16)->default('computed');
            $t->json('rows');
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['term_id', 'class_id', 'version_no'], 'result_version_unique');
        });
    }

    public function down(): void
    {
        foreach (['result_versions', 'score_entries', 'score_sheets', 'assessment_components'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
