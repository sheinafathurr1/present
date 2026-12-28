<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hari libur bisa berlaku untuk jenis tertentu saja, mis. libur semester untuk guru
 * sementara tenaga kependidikan tetap masuk. Kosong = berlaku untuk semua.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('holidays', function (Blueprint $table) {
            $table->string('applies_to', 10)->nullable()->after('type');
        });
    }

    public function down(): void
    {
        Schema::table('holidays', function (Blueprint $table) {
            $table->dropColumn('applies_to');
        });
    }
};
