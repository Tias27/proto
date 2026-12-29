<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Tabel append-only (DESIGN 9.1, SEC-12): hanya created_at, tidak ada updated_at.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('review_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_id')->constrained()->restrictOnDelete();
            $table->foreignId('revision_id')->nullable()->constrained('report_revisions')->restrictOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('action', 20); // claim, release, expire, approve, return
            $table->text('reason')->nullable();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['report_id', 'created_at']);
            $table->index(['reviewer_id', 'created_at']);
        });

        Schema::create('review_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_id')->constrained()->restrictOnDelete();
            $table->foreignId('finding_id')->constrained()->restrictOnDelete();
            $table->foreignId('run_id')->nullable()->constrained('validation_runs')->restrictOnDelete();
            $table->string('original_class', 10);
            $table->string('new_class', 10);
            $table->text('reason');
            $table->foreignId('reviewer_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['finding_id', 'created_at']);
        });

        Schema::create('review_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_id')->constrained()->restrictOnDelete();
            $table->foreignId('revision_id')->nullable()->constrained('report_revisions')->restrictOnDelete();
            $table->foreignId('finding_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->text('body');
            $table->timestamp('created_at')->nullable();

            $table->index(['report_id', 'created_at']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('action', 60);
            $table->string('subject_type', 60)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->unsignedBigInteger('report_id')->nullable()->index();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['subject_type', 'subject_id', 'created_at']);
            $table->index(['actor_id', 'created_at']);
            $table->index(['action', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('review_notes');
        Schema::dropIfExists('review_overrides');
        Schema::dropIfExists('review_actions');
    }
};
