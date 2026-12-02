<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Catatan umum realisasi (satu per pengajuan); catatan per karyawan tetap di detail_lembur.
        if (! Schema::hasColumn('rencana_lembur', 'catatan_realisasi')) {
            Schema::table('rencana_lembur', function (Blueprint $table) {
                $table->text('catatan_realisasi')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('rencana_lembur', 'catatan_realisasi')) {
            Schema::table('rencana_lembur', function (Blueprint $table) {
                $table->dropColumn('catatan_realisasi');
            });
        }
    }
};
