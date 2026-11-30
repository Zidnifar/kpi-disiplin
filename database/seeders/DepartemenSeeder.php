<?php

namespace Database\Seeders;

use App\Models\Departemen;
use Illuminate\Database\Seeder;

class DepartemenSeeder extends Seeder
{
    public function run(): void
    {
        $daftarDepartemen = [
            'Admin',
            'Corporate Secretary',
            'Engineering & Utility',
            'Finance Accounting & Tax',
            'GA',
            'Glue Powder',
            'Head of Factory',
            'HR & Legal',
            'Laboratorium',
            'Logistik',
            'Procurement',
            'Produksi Formalin',
            'Produksi Resin',
            'R&D',
            'Shipping & Delivery',
            'Thermal Oil Heater',
            'WTRO',
        ];

        foreach ($daftarDepartemen as $nama) {
            Departemen::firstOrCreate(['nama_dept' => $nama]);
        }
    }
}