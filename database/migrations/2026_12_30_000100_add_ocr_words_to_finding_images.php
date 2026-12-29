<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// FR-EXT-04: skor kepercayaan dan posisi per kata hasil OCR (dipakai sensor gambar FR-SAN-02).
// field_key: bagian finding tempat gambar muncul (mis. evidence), dasar link_confidence (DESIGN 5.4).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('finding_images', function (Blueprint $table) {
            $table->json('ocr_words')->nullable()->after('ocr_confidence');
            $table->string('field_key', 40)->nullable()->after('link_confidence');
        });
    }

    public function down(): void
    {
        Schema::table('finding_images', function (Blueprint $table) {
            $table->dropColumn(['ocr_words', 'field_key']);
        });
    }
};
