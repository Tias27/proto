<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// FR-SAN-02: alasan gambar tidak dapat diperiksa sensor, ditampilkan kepada reviewer.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('finding_images', function (Blueprint $table) {
            $table->string('sensor_note', 100)->nullable()->after('redacted_boxes');
        });
    }

    public function down(): void
    {
        Schema::table('finding_images', function (Blueprint $table) {
            $table->dropColumn('sensor_note');
        });
    }
};
