<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_profiles', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->string('staff_no', 40)->nullable()->unique();
            $table->string('phone', 40)->nullable();
            $table->string('gender', 16)->nullable();
            $table->string('employment_status', 16)->default('active');
            $table->timestamps();
        });

        Schema::create('students', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->string('admission_no', 40)->unique();
            $table->string('first_name', 80);
            $table->string('last_name', 80);
            $table->string('other_names', 120)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 16)->nullable();
            $table->string('photo_path')->nullable();
            $table->date('admitted_on')->nullable();
            $table->string('status', 24)->default('active');
            $table->timestamps();

            $table->index(['last_name', 'first_name']);
            $table->index('status');
        });

        Schema::create('student_credentials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->string('action', 16);
            $table->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('must_change')->default(false);
            $table->timestamp('created_at')->nullable();
            // No secret is stored here. A new password is shown once; only its hash exists in users.password.
        });

        Schema::create('guardians', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('full_name', 160);
            $table->string('phone', 40)->nullable();
            $table->string('email', 190)->nullable();
            $table->timestamps();

            $table->index('phone');
        });

        Schema::create('student_guardian', function (Blueprint $table): void {
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('guardian_id')->constrained('guardians')->restrictOnDelete();
            $table->string('relationship', 40)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->boolean('can_view_results')->default(true);

            $table->primary(['student_id', 'guardian_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_guardian');
        Schema::dropIfExists('guardians');
        Schema::dropIfExists('student_credentials');
        Schema::dropIfExists('students');
        Schema::dropIfExists('staff_profiles');
    }
};
