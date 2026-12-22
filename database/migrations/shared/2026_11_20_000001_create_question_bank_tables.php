<?php

use App\Support\Profile\Profile;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Question bank (Part 3 of the approved ERD). One definition, two table prefixes: the central
 * platform uses questions, question_versions ...; a school uses local_questions,
 * local_question_versions ... Taxonomy tables (examination_categories, topics) are shared.
 * The answer key is never joined into candidate-facing queries.
 */
return new class extends Migration
{
    private function prefix(): string
    {
        return Profile::current()->isSchool() ? 'local_' : '';
    }

    public function up(): void
    {
        $p = $this->prefix();

        Schema::create('examination_categories', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->string('name', 120)->unique();
            $table->string('code', 24)->nullable()->unique();
            $table->string('description', 255)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('status', 16)->default('active');
            $table->timestamps();
        });

        Schema::create('topics', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            // A subtopic points at its topic. Depth is limited to topic and subtopic.
            $table->foreignId('parent_id')->nullable()->constrained('topics')->restrictOnDelete();
            $table->unsignedBigInteger('parent_key')->default(0); // parent_id, or 0 for a top-level topic
            $table->string('name', 120);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('status', 16)->default('active');
            $table->timestamps();

            $table->unique(['subject_id', 'parent_key', 'name']);
        });

        Schema::create($p.'questions', function (Blueprint $table) use ($p): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->string('origin', 24);                                   // central_authored, central_release, local
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->foreignId('education_level_id')->nullable()->constrained('education_levels')->restrictOnDelete();
            $table->foreignId('topic_id')->nullable()->constrained('topics')->restrictOnDelete();
            $table->string('question_type', 16)->default('objective');     // objective, theory
            $table->string('difficulty', 16)->default('medium');
            $table->string('status', 24)->default('draft');
            $table->unsignedSmallInteger('current_version_no')->default(1);
            $table->unsignedSmallInteger('published_version_no')->nullable();
            $table->string('source_type', 24)->default('other');
            $table->string('source_citation', 255)->nullable();
            $table->unsignedSmallInteger('source_year')->nullable();
            $table->string('contributor_name', 160)->nullable();
            $table->char('contributor_user_uuid', 36)->nullable();
            $table->string('rights_status', 24)->default('unverified');
            $table->text('rights_notes')->nullable();
            $table->boolean('is_locked')->default(false);
            $table->char('source_release_uuid', 36)->nullable();
            $table->char('forked_from_uuid', 36)->nullable();
            $table->unsignedSmallInteger('forked_from_version_no')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['subject_id', 'education_level_id', 'topic_id', 'difficulty', 'status'], $p.'questions_filter_index');
            $table->index(['status', 'updated_at'], $p.'questions_status_index');
            $table->index(['source_type', 'source_year'], $p.'questions_source_index');
            $table->index('origin', $p.'questions_origin_index');
            $table->index('forked_from_uuid', $p.'questions_fork_index');
        });

        Schema::create($p.'question_versions', function (Blueprint $table) use ($p): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('question_id')->constrained($p.'questions')->restrictOnDelete();
            $table->unsignedSmallInteger('version_no');
            $table->mediumText('stem');
            $table->string('content_format', 16)->default('html_basic');   // html_basic, html_math
            $table->decimal('max_marks', 6, 2);
            $table->string('status', 16)->default('draft');                // draft, submitted, approved, rejected, superseded, retired
            $table->string('change_note', 255)->nullable();
            $table->json('provenance_snapshot')->nullable();
            $table->char('content_hash', 64)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['question_id', 'version_no']);
            $table->index('status');
        });

        Schema::create($p.'question_options', function (Blueprint $table) use ($p): void {
            $table->id();
            $table->char('uuid', 36);
            $table->foreignId('version_id')->constrained($p.'question_versions')->restrictOnDelete();
            $table->unsignedSmallInteger('position');
            $table->text('content');
            $table->string('content_format', 16)->default('html_basic');

            $table->unique(['version_id', 'position']);
            $table->unique(['version_id', 'uuid']);
            $table->index('uuid');
        });

        // Server-only. Never referenced by candidate-facing queries.
        Schema::create($p.'question_answers', function (Blueprint $table) use ($p): void {
            $table->id();
            $table->foreignId('version_id')->constrained($p.'question_versions')->restrictOnDelete();
            $table->foreignId('option_id')->nullable()->constrained($p.'question_options')->restrictOnDelete();
            $table->mediumText('expected_answer')->nullable();
            $table->json('rubric_json')->nullable();
            $table->json('alternatives_json')->nullable();

            $table->index('version_id');
        });

        Schema::create($p.'question_explanations', function (Blueprint $table) use ($p): void {
            $table->id();
            $table->foreignId('version_id')->unique()->constrained($p.'question_versions')->restrictOnDelete();
            $table->mediumText('explanation')->nullable();
            $table->text('marking_guide')->nullable();
            $table->string('content_format', 16)->default('html_basic');
        });

        Schema::create($p.'question_media', function (Blueprint $table) use ($p): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('version_id')->constrained($p.'question_versions')->restrictOnDelete();
            $table->foreignId('option_id')->nullable()->constrained($p.'question_options')->restrictOnDelete();
            $table->string('role', 16);                                     // stem, option, explanation
            $table->string('kind', 16)->default('image');
            $table->string('path', 255);                                    // private disk, never a public URL
            $table->string('mime_type', 64);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->string('alt_text', 255)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->index(['version_id', 'role']);
            $table->index('path');
        });

        Schema::create($p.'question_examination_mappings', function (Blueprint $table) use ($p): void {
            $table->id();
            $table->foreignId('question_id')->constrained($p.'questions')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('examination_categories')->restrictOnDelete();
            $table->unsignedSmallInteger('exam_year')->nullable();
            $table->string('paper_reference', 80)->nullable();

            $table->unique(['question_id', 'category_id', 'exam_year'], $p.'question_mapping_unique');
            $table->index(['category_id', 'exam_year'], $p.'question_mapping_category_index');
        });
    }

    public function down(): void
    {
        $p = $this->prefix();

        foreach (['question_examination_mappings', 'question_media', 'question_explanations', 'question_answers', 'question_options', 'question_versions', 'questions'] as $table) {
            Schema::dropIfExists($p.$table);
        }

        Schema::dropIfExists('topics');
        Schema::dropIfExists('examination_categories');
    }
};
