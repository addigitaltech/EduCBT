<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Attempts, per-attempt snapshots, server-only keys, answers, activity and attempt-level results
 * (ERD Part 4, sections 20.4 to 20.9). Snapshots hold no foreign key to the question bank.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_attempts', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('exam_id')->constrained('examinations')->restrictOnDelete();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('assignment_id')->constrained('exam_assignments')->restrictOnDelete();
            $table->unsignedTinyInteger('attempt_no')->default(1);
            $table->string('status', 24)->default('in_progress');    // in_progress, submitted, auto_submitted, ended_by_officer, void
            $table->timestamp('started_at', 3);
            $table->timestamp('deadline_at', 3);
            $table->timestamp('submitted_at', 3)->nullable();
            $table->string('submit_reason', 16)->nullable();          // candidate, timeout, officer, system
            $table->string('marking_status', 24)->default('pending'); // pending, objective_done, awaiting_theory, complete, failed
            $table->json('rules_snapshot');
            $table->unsignedSmallInteger('question_count');
            $table->decimal('total_marks', 7, 2);
            $table->char('session_token_hash', 64);
            $table->timestamp('last_seen_at', 3)->nullable();
            $table->timestamp('last_saved_at', 3)->nullable();
            $table->unsignedInteger('row_version')->default(0);
            $table->timestamps();

            $table->unique(['exam_id', 'student_id', 'attempt_no']);
            $table->index(['exam_id', 'status']);
            $table->index('student_id');
            $table->index(['status', 'deadline_at']);
        });

        Schema::create('exam_attempt_questions', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('attempt_id')->constrained('exam_attempts')->restrictOnDelete();
            $table->unsignedSmallInteger('position');
            $table->char('question_uuid', 36);                        // no foreign key to the bank
            $table->char('question_version_uuid', 36);
            $table->unsignedSmallInteger('version_no');
            $table->char('source_content_hash', 64);
            $table->string('question_type', 16);
            $table->mediumText('stem');
            $table->string('content_format', 16);
            $table->decimal('max_marks', 6, 2);
            $table->json('options_json')->nullable();
            $table->json('media_json')->nullable();
            $table->timestamps();

            $table->unique(['attempt_id', 'position']);
            $table->unique(['attempt_id', 'question_uuid']);
        });

        // Server-only. No candidate endpoint, serializer or eager-load may touch this table while an exam is being taken.
        Schema::create('exam_attempt_keys', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('attempt_question_id')->unique()->constrained('exam_attempt_questions')->restrictOnDelete();
            $table->char('correct_option_uuid', 36)->nullable();
            $table->mediumText('expected_answer')->nullable();
            $table->json('rubric_json')->nullable();
            $table->json('alternatives_json')->nullable();
            $table->decimal('marks', 6, 2);
            $table->mediumText('explanation_snapshot')->nullable();
        });

        Schema::create('student_answers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('attempt_id')->constrained('exam_attempts')->restrictOnDelete();
            $table->foreignId('attempt_question_id')->unique()->constrained('exam_attempt_questions')->restrictOnDelete();
            $table->char('selected_option_uuid', 36)->nullable();
            $table->mediumText('answer_text')->nullable();
            $table->boolean('is_flagged')->default(false);
            $table->unsignedInteger('client_seq')->default(0);
            $table->timestamp('saved_at', 6)->nullable();
            $table->boolean('is_correct')->nullable();
            $table->decimal('awarded_marks', 6, 2)->nullable();

            $table->index('attempt_id');
        });

        Schema::create('student_answer_files', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('answer_id')->constrained('student_answers')->restrictOnDelete();
            $table->string('path', 255);
            $table->string('mime_type', 64);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('exam_activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('attempt_id')->constrained('exam_attempts')->restrictOnDelete();
            $table->char('client_event_id', 36)->nullable();
            $table->timestamp('occurred_at', 6);
            $table->timestamp('client_time')->nullable();
            $table->string('event_type', 32);
            $table->json('payload_json')->nullable();

            $table->unique(['attempt_id', 'client_event_id']);
            $table->index(['attempt_id', 'occurred_at']);
            $table->index('event_type');
        });

        Schema::create('exam_results', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('attempt_id')->constrained('exam_attempts')->restrictOnDelete();
            $table->unsignedSmallInteger('version_no');
            $table->tinyInteger('current_flag')->nullable();          // 1 for the current version, otherwise NULL
            $table->decimal('objective_score', 7, 2);
            $table->decimal('theory_score', 7, 2)->nullable();
            $table->decimal('total_score', 7, 2)->nullable();
            $table->decimal('total_marks', 7, 2);
            $table->decimal('percentage', 5, 2)->nullable();
            $table->boolean('passed')->nullable();
            $table->string('status', 24);                             // objective_marked, awaiting_theory, complete, void
            $table->timestamp('finalised_at')->nullable();
            $table->timestamps();

            $table->unique(['attempt_id', 'version_no']);
            $table->unique(['attempt_id', 'current_flag']);
        });
    }

    public function down(): void
    {
        foreach (['exam_results', 'exam_activity_logs', 'student_answer_files', 'student_answers', 'exam_attempt_keys', 'exam_attempt_questions', 'exam_attempts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
