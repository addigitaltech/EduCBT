<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* School only. Written by the sync agent (Phase 6); created now so the question bank matches the approved ERD. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('local_question_sync_status', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('question_id')->unique()->constrained('local_questions')->restrictOnDelete();
            $table->string('state', 32)->default('local_only'); // local_only, contribution_submitted, contribution_acknowledged, central_sourced
            $table->char('central_question_uuid', 36)->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamp('last_ack_at')->nullable();
            $table->string('last_error', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('local_question_sync_status');
    }
};
