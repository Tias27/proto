<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// DESIGN 8, 9.2: knowledge base, aturan validasi, run validasi, hasil pemeriksaan, sensor.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kb_documents', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('category', 40); // naming, description, severity_cvss, references, evidence, template
            $table->date('effective_date');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_dummy')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('kb_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kb_document_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version_no');
            $table->char('sha256', 64);
            $table->string('storage_key');
            $table->string('original_name');
            $table->string('mime', 120);
            $table->unsignedBigInteger('size');
            // processing, active, superseded, inactive, failed
            $table->string('status', 20)->default('processing');
            $table->unsignedInteger('chunk_count')->default(0);
            $table->unsignedInteger('embedded_count')->default(0);
            // none, complete, partial, failed, unavailable
            $table->string('embedding_status', 20)->default('none');
            $table->string('embedding_model')->nullable();
            $table->string('error_message')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('activated_at')->nullable();
            $table->timestamps();

            $table->unique(['kb_document_id', 'version_no']);
            $table->index('status');
        });

        Schema::create('kb_chunks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kb_version_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('ordinal');
            $table->string('heading_path', 1000)->nullable();
            $table->unsignedInteger('page')->nullable();
            $table->longText('body');
            $table->unsignedInteger('char_count');
            // pending, done, failed, skipped
            $table->string('embedding_status', 20)->default('pending');
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['kb_version_id', 'ordinal']);
        });
        // RAG-04: FULLTEXT index InnoDB pada body.
        DB::statement('ALTER TABLE kb_chunks ADD FULLTEXT kb_chunks_body_fulltext (heading_path, body)');

        Schema::create('kb_chunk_embeddings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kb_chunk_id')->unique()->constrained()->restrictOnDelete();
            $table->string('model');
            $table->unsignedInteger('dimension');
            $table->binary('vector'); // float32 little-endian (RAG-04)
            $table->timestamps();
        });

        // FR-CLS-03: setiap perubahan aturan membentuk baris versi baru. Hanya satu baris "current" per kode.
        Schema::create('validation_rules', function (Blueprint $table) {
            $table->id();
            $table->string('code', 60);
            $table->unsignedInteger('version');
            $table->string('category', 40);
            $table->string('description');
            $table->json('condition');
            $table->string('default_class', 10); // MINOR, MAJOR
            $table->boolean('is_enabled')->default(true);
            $table->boolean('is_current')->default(true);
            $table->boolean('is_proposal')->default(true); // BR-12: usulan sampai standar perusahaan diberikan
            $table->foreignId('changed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['code', 'version']);
            $table->index(['is_current', 'code']);
        });

        Schema::create('validation_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('revision_id')->constrained('report_revisions')->restrictOnDelete();
            $table->string('model');
            $table->string('embedding_model')->nullable();
            $table->string('prompt_version', 40);
            $table->json('kb_version_set');
            $table->unsignedInteger('rule_version');
            $table->json('rules_snapshot');
            $table->unsignedBigInteger('template_profile_id')->nullable();
            $table->string('retrieval_mode', 20); // hybrid, fulltext
            $table->boolean('vision_used')->default(false);
            $table->string('status', 20); // running, completed, failed
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('tokens_prompt')->nullable();
            $table->unsignedInteger('tokens_completion')->nullable();
            $table->unsignedInteger('tokens_total')->nullable();
            $table->unsignedInteger('ai_calls')->default(0);
            $table->unsignedInteger('ai_retries')->default(0);
            $table->string('error_code', 20)->nullable();
            $table->string('error_message')->nullable();
            $table->json('warnings')->nullable();
            $table->foreignId('triggered_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['revision_id', 'started_at']);
        });

        Schema::create('finding_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('run_id')->constrained('validation_runs')->restrictOnDelete();
            $table->foreignId('finding_id')->constrained()->restrictOnDelete();
            // name, description, severity_cvss, references, evidence, required_fields, cvss_deterministic, standards_format
            $table->string('category', 40);
            $table->string('source', 20); // ai, deterministic
            $table->string('status', 40);
            $table->text('reason')->nullable();
            $table->json('quotes')->nullable();
            $table->json('kb_refs')->nullable();
            $table->json('issues')->nullable();
            $table->json('details')->nullable();
            $table->boolean('needs_human_review')->default(false);
            $table->timestamp('created_at')->nullable();

            $table->index(['run_id', 'finding_id']);
        });

        Schema::create('finding_classifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('run_id')->constrained('validation_runs')->restrictOnDelete();
            $table->foreignId('finding_id')->constrained()->restrictOnDelete();
            $table->string('class', 10); // PASS, MINOR, MAJOR
            $table->json('rule_codes');
            $table->json('signals')->nullable();
            $table->boolean('needs_human_review')->default(false);
            $table->json('review_reasons')->nullable();
            $table->json('fix_notes')->nullable();
            $table->json('ai_suggestions')->nullable();
            $table->json('kb_context')->nullable(); // referensi KB yang dikirim sebagai konteks (FR-VAL-02)
            $table->decimal('confidence', 4, 3)->nullable(); // AIV-13: indikator tambahan saja
            $table->timestamp('created_at')->nullable();

            $table->unique(['run_id', 'finding_id']);
        });

        Schema::create('sanitization_maps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('revision_id')->constrained('report_revisions')->restrictOnDelete();
            $table->string('token', 40);
            $table->text('value_encrypted'); // FR-SAN-03: terenkripsi di tingkat aplikasi
            $table->char('value_hash', 64);
            $table->string('data_type', 20);
            $table->timestamp('created_at')->nullable();

            $table->unique(['revision_id', 'token']);
            $table->index(['revision_id', 'value_hash']);
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->json('value')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('sanitization_maps');
        Schema::dropIfExists('finding_classifications');
        Schema::dropIfExists('finding_checks');
        Schema::dropIfExists('validation_runs');
        Schema::dropIfExists('validation_rules');
        Schema::dropIfExists('kb_chunk_embeddings');
        Schema::dropIfExists('kb_chunks');
        Schema::dropIfExists('kb_versions');
        Schema::dropIfExists('kb_documents');
    }
};
