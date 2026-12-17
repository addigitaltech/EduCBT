<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_sessions', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->string('name', 40)->unique();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 16)->default('draft');
            // 1 while active, otherwise NULL: the unique index allows only one active session.
            $table->unsignedTinyInteger('active_flag')->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('terms', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('session_id')->constrained('academic_sessions')->restrictOnDelete();
            $table->string('name', 40);
            $table->unsignedTinyInteger('sequence');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 16)->default('upcoming');
            $table->unsignedTinyInteger('active_flag')->nullable()->unique();
            $table->timestamps();

            $table->unique(['session_id', 'sequence']);
        });

        Schema::create('classes', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->string('name', 60)->unique();
            $table->foreignId('education_level_id')->nullable()->constrained('education_levels')->restrictOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('status', 16)->default('active');
            $table->timestamps();
        });

        Schema::create('class_arms', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('class_id')->constrained('classes')->restrictOnDelete();
            $table->string('name', 40);
            $table->string('status', 16)->default('active');
            $table->timestamps();

            $table->unique(['class_id', 'name']);
        });

        Schema::create('class_subjects', function (Blueprint $table): void {
            $table->foreignId('class_id')->constrained('classes')->restrictOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->boolean('is_compulsory')->default(true);

            $table->primary(['class_id', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_subjects');
        Schema::dropIfExists('class_arms');
        Schema::dropIfExists('classes');
        Schema::dropIfExists('terms');
        Schema::dropIfExists('academic_sessions');
    }
};
