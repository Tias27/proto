<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// DESIGN 9.2: laporan, revisi, file, hasil ekstraksi, finding, gambar.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->string('project_name');
            // Q-06 / T-09: kode proyek dipakai sebagai pengganti nama klien.
            $table->string('project_code', 64);
            $table->text('notes')->nullable();
            // PRD 16.1
            $table->string('status', 20);
            // Sumber RETURNED: ai | reviewer (null jika bukan RETURNED).
            $table->string('status_source', 20)->nullable();
            $table->unsignedBigInteger('current_revision_id')->nullable();
            $table->unsignedInteger('latest_revision_no')->default(0);
            // Klaim reviewer (BR-08, FR-RVW-03).
            $table->foreignId('claimed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('claim_expires_at')->nullable();
            // Status yang dipulihkan saat klaim dilepas: PENDING_REVIEW atau RETURNED (sumber AI).
            $table->string('claim_return_status', 20)->nullable();
            $table->timestamp('status_changed_at')->nullable();
            $table->timestamps();

            $table->index(['owner_id', 'status']);
            $table->index(['status', 'updated_at']);
        });

        Schema::create('report_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('revision_no');
            $table->foreignId('previous_revision_id')->nullable()->constrained('report_revisions')->restrictOnDelete();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->char('sha256', 64)->index();
            $table->text('notes')->nullable();
            // Status proses revisi: queued, extracting, validating, completed, failed.
            $table->string('processing_status', 20)->default('queued');
            $table->string('processing_stage', 40)->nullable();
            $table->unsignedInteger('progress_done')->default(0);
            $table->unsignedInteger('progress_total')->default(0);
            $table->string('failure_code', 20)->nullable();
            $table->string('failure_message')->nullable();
            // Hasil status validasi sistem: RETURNED (ai) / PENDING_REVIEW.
            $table->string('status_source', 20)->nullable();
            $table->timestamps();

            $table->unique(['report_id', 'revision_no']);
        });

        Schema::table('reports', function (Blueprint $table) {
            $table->foreign('current_revision_id')->references('id')->on('report_revisions')->nullOnDelete();
        });

        Schema::create('report_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('revision_id')->unique()->constrained('report_revisions')->restrictOnDelete();
            // Nama file di disk memakai UUID (SEC-05). Nama asli tidak dipakai sebagai path.
            $table->string('storage_key')->nullable();
            $table->string('original_name');
            $table->unsignedBigInteger('size');
            $table->string('mime', 120);
            $table->char('sha256', 64);
            $table->string('kind', 10); // pdf, docx, doc
            $table->string('converted_storage_key')->nullable(); // DOC -> DOCX
            $table->unsignedInteger('page_count')->nullable();
            $table->timestamp('purged_at')->nullable(); // FR-RET-02
            $table->timestamps();
        });

        Schema::create('template_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedInteger('version');
            $table->json('config');
            $table->boolean('is_active')->default(false);
            $table->boolean('is_dummy')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('extraction_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('revision_id')->unique()->constrained('report_revisions')->restrictOnDelete();
            $table->unsignedSmallInteger('schema_version');
            $table->foreignId('template_profile_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('status', 20); // completed, failed
            $table->longText('payload');  // JSON skema v1 (DOC-11)
            $table->json('warnings')->nullable();
            $table->unsignedInteger('finding_count')->default(0);
            $table->unsignedInteger('unmatched_count')->default(0);
            $table->timestamps();
        });

        Schema::create('findings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('revision_id')->constrained('report_revisions')->restrictOnDelete();
            $table->unsignedInteger('ordinal');
            $table->string('ref', 20); // f1, f2, ...
            $table->string('title', 500)->nullable();
            $table->longText('description')->nullable();
            $table->string('cvss_score_raw', 100)->nullable();
            $table->decimal('cvss_score', 3, 1)->nullable();
            $table->string('cvss_vector', 255)->nullable();
            $table->string('severity', 20)->nullable();
            $table->string('asset_type', 100)->nullable();
            $table->text('base_url')->nullable();
            $table->text('endpoint')->nullable();
            $table->longText('affected_resources')->nullable();
            $table->text('standards')->nullable();
            $table->longText('recommendation')->nullable();
            $table->longText('evidence_text')->nullable();
            $table->longText('risk')->nullable();
            $table->longText('raw_text')->nullable();
            $table->json('fields')->nullable();
            $table->boolean('template_match')->default(true);
            $table->json('warnings')->nullable();
            $table->timestamps();

            $table->unique(['revision_id', 'ordinal']);
        });

        Schema::create('finding_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('revision_id')->constrained('report_revisions')->restrictOnDelete();
            // null = gambar "tidak terkait" (FR-EXT-03), tetap disimpan.
            $table->foreignId('finding_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('image_ref', 20); // img1, img2, ...
            $table->string('storage_key')->nullable();
            $table->string('sanitized_storage_key')->nullable();
            $table->string('mime', 60)->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->unsignedInteger('page')->nullable();
            $table->unsignedInteger('order_no')->nullable();
            $table->longText('ocr_text')->nullable();
            $table->decimal('ocr_confidence', 5, 2)->nullable();
            $table->string('link_confidence', 10)->nullable(); // high, medium, low
            // pending, clean, redacted, failed, skipped
            $table->string('sensor_status', 20)->default('pending');
            $table->unsignedInteger('redacted_boxes')->default(0);
            $table->timestamp('purged_at')->nullable();
            $table->timestamps();

            $table->index(['revision_id', 'order_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finding_images');
        Schema::dropIfExists('findings');
        Schema::dropIfExists('extraction_results');
        Schema::dropIfExists('template_profiles');
        Schema::dropIfExists('report_files');
        Schema::table('reports', fn (Blueprint $t) => $t->dropForeign(['current_revision_id']));
        Schema::dropIfExists('report_revisions');
        Schema::dropIfExists('reports');
    }
};
