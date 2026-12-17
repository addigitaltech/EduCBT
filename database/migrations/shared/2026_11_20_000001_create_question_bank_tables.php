<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Question bank (Phase 3). These tables exist in BOTH profiles: the central platform
 * authors and reviews the shared bank, a school keeps its own questions and (from a later
 * phase) installs central releases. Options and answer keys are held in separate tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('question_topics', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            // Two levels only: a category (no parent) and a topic inside it.
            $table->foreignId('parent_id')->nullable()->constrained('question_topics')->nullOnDelete();
            $table->string('name', 120);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('status', 16)->default('active');
            // "central" topics arrive from a release and are read-only in a school.
            $table->string('origin', 16)->default('local');
            $table->char('central_uuid', 36)->nullable()->unique();
            $table->timestamps();

            $table->index(['subject_id', 'parent_id']);
        });

        Schema::create('questions', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            // "local" = written in this installation; "central" = arrived from the central bank.
            $table->string('origin', 16)->default('local');
            $table->char('forked_from_uuid', 36)->nullable()->index();
            $table->foreignId('subject_id')->constrained('subjects');
            $table->foreignId('topic_id')->nullable()->constrained('question_topics')->nullOnDelete();
            $table->foreignId('education_level_id')->nullable()->constrained('education_levels')->nullOnDelete();
            $table->string('question_type', 24)->default('single_choice');
            $table->string('difficulty', 12)->default('medium');
            $table->string('status', 20)->default('draft');
            // Provenance and rights.
            $table->string('rights_status', 24)->default('unknown');
            $table->string('source_type', 24)->nullable();
            $table->string('source_reference', 255)->nullable();
            $table->unsignedSmallInteger('source_year')->nullable();
            $table->string('author_name', 120)->nullable();
            // Not foreign keys on purpose: a question and its versions point at each other.
            $table->unsignedBigInteger('current_version_id')->nullable()->index();
            $table->unsignedBigInteger('approved_version_id')->nullable()->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['subject_id', 'status']);
            $table->index(['status', 'rights_status']);
        });

        Schema::create('question_versions', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('question_id')->constrained('questions')->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->text('stem');
            $table->char('stem_hash', 64)->index();
            $table->text('explanation')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['question_id', 'version_number']);
        });

        Schema::create('question_options', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('version_id')->constrained('question_versions')->cascadeOnDelete();
            $table->char('label', 1);
            $table->text('body');
            $table->unsignedSmallInteger('sort_order')->default(0);

            $table->unique(['version_id', 'label']);
        });

        // The answer key is deliberately NOT a column on the question or its options.
        Schema::create('question_answer_keys', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('version_id')->unique()->constrained('question_versions')->cascadeOnDelete();
            $table->foreignId('option_id')->constrained('question_options')->cascadeOnDelete();
        });

        Schema::create('question_media', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('version_id')->constrained('question_versions')->cascadeOnDelete();
            // "stem" or "option:A" .. "option:F".
            $table->string('slot', 12);
            $table->string('disk', 16)->default('local');
            $table->string('path', 255);
            $table->string('original_name', 255)->nullable();
            $table->string('mime', 64);
            $table->unsignedInteger('size');
            $table->char('sha256', 64);
            $table->string('alt_text', 255)->nullable();
            $table->timestamps();

            $table->index(['version_id', 'slot']);
            $table->index('path');
        });

        Schema::create('question_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('question_id')->constrained('questions')->cascadeOnDelete();
            $table->foreignId('version_id')->nullable()->constrained('question_versions')->nullOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            // submitted, approved, changes_requested
            $table->string('decision', 20);
            $table->text('note')->nullable();
            $table->timestamp('decided_at');

            $table->index(['question_id', 'decided_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('question_reviews');
        Schema::dropIfExists('question_media');
        Schema::dropIfExists('question_answer_keys');
        Schema::dropIfExists('question_options');
        Schema::dropIfExists('question_versions');
        Schema::dropIfExists('questions');
        Schema::dropIfExists('question_topics');
    }
};
