<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

class IndikatorKpi extends BaseModel
{
    /**
     * Kode indikator yang boleh dicatat Petugas K3: pelanggaran K3 dan surat peringatan/teguran.
     * Indikator absensi (A, ITMTP, STSK, TMK) tidak termasuk karena dihitung otomatis dari data absensi.
     */
    public const KODE_K3 = ['PKK3', 'ST', 'SP1', 'SP2', 'SP3', 'SPPT'];

    protected $table = 'indikator_kpi';
    protected $primaryKey = 'id_indikator';

    /** Indikator aktif yang boleh dicatat Petugas K3. */
    public function scopeUntukK3(Builder $q): Builder
    {
        return $q->whereIn('kode_indikator', self::KODE_K3)->where('status_indikator', 'Aktif');
    }
}
