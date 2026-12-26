<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Examination definition, selection and candidate assignment (ERD Part 4, sections 20.1 to 20.3). School profile only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('examinations', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->string('title', 180);
            $table->foreignId('category_id')->constrained('examination_categories')->restrictOnDelete();
            $table->foreignId('session_id')->constrained('academic_sessions')->restrictOnDelete();
            $table->foreignId('term_id')->constrained('terms')->restrictOnDelete();
            $table->foreignId('class_id')->constrained('classes')->restrictOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->text('instructions')->nullable();
            $table->string('selection_method', 16);                 // manual, topic_quota, automatic
            $table->unsignedSmallInteger('duration_minutes');
            $table->timestamp('opens_at')->nullable();
            $table->timestamp('closes_at')->nullable();
            $table->boolean('hard_close')->default(false);
            $table->decimal('pass_mark', 6, 2)->nullable();          // a percentage, 0 to 100
            $table->boolean('randomize_questions')->default(false);
            $table->boolean('randomize_options')->default(false);
            $table->string('access_code_hash', 255)->nullable();
            $table->boolean('auto_submit_on_expiry')->default(true);
            $table->string('feedback_policy', 24)->default('none');  // none, score_only, score_and_answers
            $table->json('rules_json')->nullable();
            $table->json('assignment_selection')->nullable();
            $table->string('status', 16)->default('draft');          // draft, published, ended, archived
            $table->timestamp('published_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'opens_at']);
            $table->index(['class_id', 'subject_id', 'session_id', 'term_id'], 'examinations_scope_index');
        });

        Schema::create('exam_blueprints', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('exam_id')->unique()->constrained('examinations')->cascadeOnDelete();
            $table->unsignedSmallInteger('total_questions');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('exam_blueprint_topics', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('blueprint_id')->constrained('exam_blueprints')->cascadeOnDelete();
            $table->foreignId('topic_id')->constrained('topics')->restrictOnDelete();
            $table->unsignedSmallInteger('question_count');

            $table->unique(['blueprint_id', 'topic_id']);
        });

        Schema::create('exam_blueprint_difficulties', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('blueprint_id')->constrained('exam_blueprints')->cascadeOnDelete();
            $table->string('difficulty', 16);
            $table->unsignedSmallInteger('question_count');

            $table->unique(['blueprint_id', 'difficulty']);
        });

        Schema::create('exam_questions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('exam_id')->constrained('examinations')->cascadeOnDelete();
            $table->foreignId('question_version_id')->constrained('local_question_versions')->restrictOnDelete();
            $table->boolean('is_fixed')->default(true);
            $table->unsignedSmallInteger('position')->nullable();
            $table->decimal('marks_override', 6, 2)->nullable();

            $table->unique(['exam_id', 'question_version_id']);
        });

        Schema::create('exam_assignments', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('exam_id')->constrained('examinations')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('enrolment_id')->constrained('student_enrollments')->restrictOnDelete();
            $table->string('source', 16);                            // class_arm, individual, added_later
            $table->string('status', 16)->default('assigned');       // assigned, withdrawn
            $table->unsignedSmallInteger('time_extension_minutes')->default(0);
            $table->timestamps();

            $table->unique(['exam_id', 'student_id']);
        });
    }

    public function down(): void
    {
        foreach (['exam_assignments', 'exam_questions', 'exam_blueprint_difficulties', 'exam_blueprint_topics', 'exam_blueprints', 'examinations'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
