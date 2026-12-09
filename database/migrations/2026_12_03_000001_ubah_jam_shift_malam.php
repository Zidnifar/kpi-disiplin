<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Shift Malam melewati tengah malam: 17:00 sampai 08:00 hari berikutnya. */
    public function up(): void
    {
        DB::table('shift_kerja')
            ->where('kode_shift', 'M')
            ->where('jam_mulai', '17:00:00')
            ->where('jam_selesai', '20:00:00')
            ->update(['jam_selesai' => '08:00:00']);
    }

    public function down(): void
    {
        DB::table('shift_kerja')
            ->where('kode_shift', 'M')
            ->where('jam_mulai', '17:00:00')
            ->where('jam_selesai', '08:00:00')
            ->update(['jam_selesai' => '20:00:00']);
    }
};
