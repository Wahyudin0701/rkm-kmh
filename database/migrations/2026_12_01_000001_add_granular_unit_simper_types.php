<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Tambahkan master Jenis SIMPER spesifik per tipe unit alat berat
     * (EX, RC, WL, MG, DZ, FK, CC, CT, TM, WT, FT, VB, BL) agar perizinan
     * dan masa berlaku setiap tipe unit dapat diatur secara mandiri.
     */
    public function up(): void
    {
        $now = now();

        $granularTypes = [
            [
                'code' => 'SIMPER-EX',
                'name' => 'SIMPER Excavator (EX)',
                'category_scope' => 'Excavator',
                'description' => 'Izin mengoperasikan unit Excavator (EX) dan inspeksi P2H Excavator.',
            ],
            [
                'code' => 'SIMPER-RC',
                'name' => 'SIMPER Roughter Crane (RC)',
                'category_scope' => 'Rough Terrain Crane',
                'description' => 'Izin mengoperasikan unit Roughter Crane / Rough Terrain Crane (RC).',
            ],
            [
                'code' => 'SIMPER-WL',
                'name' => 'SIMPER Wheel Loader (WL)',
                'category_scope' => 'Wheel Loader',
                'description' => 'Izin mengoperasikan unit Wheel Loader (WL).',
            ],
            [
                'code' => 'SIMPER-MG',
                'name' => 'SIMPER Motor Grader (MG)',
                'category_scope' => 'Motor Grader',
                'description' => 'Izin mengoperasikan unit Motor Grader (MG).',
            ],
            [
                'code' => 'SIMPER-DZ',
                'name' => 'SIMPER Bulldozer / Dozer (DZ)',
                'category_scope' => 'Dozer',
                'description' => 'Izin mengoperasikan unit Bulldozer / Dozer (DZ).',
            ],
            [
                'code' => 'SIMPER-FK',
                'name' => 'SIMPER Forklift (FK)',
                'category_scope' => 'Forklift',
                'description' => 'Izin mengoperasikan unit Forklift (FK / FL).',
            ],
            [
                'code' => 'SIMPER-CC',
                'name' => 'SIMPER Crawler Crane (CC)',
                'category_scope' => 'Crawler Crane',
                'description' => 'Izin mengoperasikan unit Crawler Crane (CC).',
            ],
            [
                'code' => 'SIMPER-CT',
                'name' => 'SIMPER Crane Truck (CT)',
                'category_scope' => 'Crane Truck',
                'description' => 'Izin mengoperasikan unit Crane Truck (CT).',
            ],
            [
                'code' => 'SIMPER-TM',
                'name' => 'SIMPER Truk Mixer (TM)',
                'category_scope' => 'Truk Mixer',
                'description' => 'Izin mengoperasikan unit Truk Mixer / Mixer Truck (TM).',
            ],
            [
                'code' => 'SIMPER-WT',
                'name' => 'SIMPER Water Truck (WT)',
                'category_scope' => 'Water Truck',
                'description' => 'Izin mengoperasikan unit Water Truck (WT).',
            ],
            [
                'code' => 'SIMPER-FT',
                'name' => 'SIMPER Fuel Truck (FT)',
                'category_scope' => 'Fuel Truck',
                'description' => 'Izin mengoperasikan unit Fuel Truck (FT).',
            ],
            [
                'code' => 'SIMPER-VB',
                'name' => 'SIMPER Vibro Roller (VB)',
                'category_scope' => 'Vibro',
                'description' => 'Izin mengoperasikan unit Vibro Roller (VB).',
            ],
            [
                'code' => 'SIMPER-BL',
                'name' => 'SIMPER Boomlift (BL)',
                'category_scope' => 'Boomlift',
                'description' => 'Izin mengoperasikan unit Boomlift (BL).',
            ],
        ];

        foreach ($granularTypes as $item) {
            $exists = DB::table('simper_types')->where('code', $item['code'])->exists();
            if (!$exists) {
                DB::table('simper_types')->insert([
                    'code' => $item['code'],
                    'name' => $item['name'],
                    'category_scope' => $item['category_scope'],
                    'description' => $item['description'],
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $codes = [
            'SIMPER-EX',
            'SIMPER-RC',
            'SIMPER-WL',
            'SIMPER-MG',
            'SIMPER-DZ',
            'SIMPER-FK',
            'SIMPER-CC',
            'SIMPER-CT',
            'SIMPER-TM',
            'SIMPER-WT',
            'SIMPER-FT',
            'SIMPER-VB',
            'SIMPER-BL',
        ];

        DB::table('simper_types')->whereIn('code', $codes)->delete();
    }
};
