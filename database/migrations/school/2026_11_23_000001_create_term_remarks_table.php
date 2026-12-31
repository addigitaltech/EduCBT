<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('term_remarks', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('term_id')->constrained('terms')->restrictOnDelete();
            $t->foreignId('enrolment_id')->constrained('student_enrollments')->restrictOnDelete();
            $t->string('teacher_remark')->nullable();
            $t->string('principal_remark')->nullable();
            $t->json('ratings')->nullable();
            $t->timestamps();
            $t->unique(['term_id', 'enrolment_id'], 'term_remark_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('term_remarks');
    }
};
