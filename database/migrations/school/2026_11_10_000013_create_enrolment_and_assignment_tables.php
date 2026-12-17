<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_enrollments', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('session_id')->constrained('academic_sessions')->restrictOnDelete();
            $table->foreignId('class_id')->constrained('classes')->restrictOnDelete();
            $table->foreignId('arm_id')->constrained('class_arms')->restrictOnDelete();
            $table->date('enrolled_on');
            $table->date('ended_on')->nullable();
            $table->string('end_reason', 24)->nullable();
            $table->string('status', 16)->default('current');
            // 1 while current, otherwise NULL: one current enrolment per student per session.
            $table->unsignedTinyInteger('current_flag')->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'session_id', 'current_flag']);
            $table->index(['student_id', 'session_id']);
            $table->index(['session_id', 'class_id', 'arm_id', 'status']);
        });

        Schema::create('teaching_assignments', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('staff_id')->constrained('staff_profiles')->restrictOnDelete();
            $table->foreignId('session_id')->constrained('academic_sessions')->restrictOnDelete();
            $table->foreignId('class_id')->constrained('classes')->restrictOnDelete();
            $table->foreignId('arm_id')->nullable()->constrained('class_arms')->restrictOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained('subjects')->restrictOnDelete();
            $table->string('kind', 24);
            // Hash of the combination, computed by the application: a plain unique index would
            // allow duplicates when arm or subject is NULL.
            $table->char('assignment_key', 64)->unique();
            $table->timestamps();

            $table->index(['staff_id', 'session_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teaching_assignments');
        Schema::dropIfExists('student_enrollments');
    }
};
