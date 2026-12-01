<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class P2hTemplate extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'file_name',
        'description',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(P2hTemplateItem::class, 'template_id')->orderBy('sequence');
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class, 'p2h_template_id');
    }

    public function records(): HasMany
    {
        return $this->hasMany(P2hRecord::class, 'template_id');
    }

    /**
     * Ambil item yang dikelompokkan berdasarkan section.
     */
    public function getGroupedItemsAttribute(): array
    {
        $grouped = [];
        foreach ($this->items as $item) {
            $grouped[$item->section][] = $item;
        }
        return $grouped;
    }

    /**
     * Cari Master Template P2H resmi yang sudah memiliki daftar item ceklis
     * untuk sebuah unit kendaraan support berdasarkan relasi, kategori, tipe, atau awalan kode unit.
     */
    public static function resolvePopulatedForVehicle(Vehicle $vehicle): ?self
    {
        // 1. Gunakan template langsung pada unit jika sudah memiliki butir ceklis
        $direct = $vehicle->p2hTemplate;
        if ($direct && $direct->items()->exists()) {
            return $direct;
        }

        // 2. Warisi template dari kategori induknya jika memiliki butir ceklis
        $parent = $vehicle->parent;
        if ($parent && $parent->p2hTemplate && $parent->p2hTemplate->items()->exists()) {
            return $parent->p2hTemplate;
        }

        // 3. Pemetaan awalan kode & alias tipe unit ke nama resmi template P2H
        $typeAliases = [
            'EXCAVATOR' => 'Excavator',
            'ROUGHTER CRANE' => 'Rough Terrain Crane',
            'ROUGH TERRAIN CRANE' => 'Rough Terrain Crane',
            'DUMP TRUCK' => 'Dump Truck',
            'DUMP TRUCK FFT' => 'Dump Truck',
            'WHEEL LOADER' => 'Wheel Loader',
            'MOTOR GRADER' => 'Motor Grader',
            'BULLDOZER' => 'Dozer',
            'DOZER' => 'Dozer',
            'FORKLIFT' => 'Forklift',
            'FUEL TRUCK' => 'Fuel Truck',
            'WATER TRUCK' => 'Water Truck',
            'MIXER TRUCK' => 'Truk Mixer',
            'TRUK MIXER' => 'Truk Mixer',
            'VIBRO' => 'Vibro',
            'BOOMLIFT' => 'Boomlift',
            'SCISSOR LIFT' => 'Scissorlift',
            'SCISSORLIFT' => 'Scissorlift',
            'CRAWLER CRANE' => 'Crawler Crane',
            'CRANE TRUCK' => 'Crane Truck',
            'CRAWLER ROCK DRILL' => 'Crawler Rig Drill',
            'CRAWLER RIG DRILL' => 'Crawler Rig Drill',
            'BORE PILE' => 'Bore Pile Rig',
            'BORE PILE RIG' => 'Bore Pile Rig',
            'JUMBO DRILL' => 'Jumbo Drill',
            'MUCKING LOADER' => 'Mucking Loader',
            'SHOTCRETE' => 'Shotcrete',
            'WET SHOTCRETE TRUCK' => 'Shotcrete',
            'CONCRETE PUMP' => 'Trailer Concrete Pump Electric',
            'CONCRETE PUMP TRUCK' => 'Concrete Pump Truck',
            'CARRYDECK CRANE' => 'Carry Deck Crane',
            'CARRY DECK CRANE' => 'Carry Deck Crane',
            'COMPRESSOR' => 'Engine Compressor',
            'WATER PUMP' => 'Water Pump',
            'MANLIFT' => 'Manlift',
        ];

        $prefixMap = [
            'EX' => 'Excavator',
            'RC' => 'Rough Terrain Crane',
            'DT' => 'Dump Truck',
            'WL' => 'Wheel Loader',
            'MG' => 'Motor Grader',
            'DZ' => 'Dozer',
            'FL' => 'Forklift',
            'FT' => 'Fuel Truck',
            'WT' => 'Water Truck',
            'TM' => 'Truk Mixer',
            'MT' => 'Truk Mixer',
            'VB' => 'Vibro',
            'BL' => 'Boomlift',
            'SL' => 'Scissorlift',
            'CC' => 'Crawler Crane',
            'CT' => 'Crane Truck',
            'CRD' => 'Crawler Rig Drill',
            'BP' => 'Bore Pile Rig',
            'JD' => 'Jumbo Drill',
            'ML' => 'Mucking Loader',
            'WST' => 'Shotcrete',
            'SC' => 'Shotcrete',
            'CPT' => 'Concrete Pump Truck',
            'CPG' => 'Portable Concrete Pump Engine',
            'CPE' => 'Trailer Concrete Pump Electric',
            'CP' => 'Trailer Concrete Pump Electric',
            'CDC' => 'Carry Deck Crane',
            'CMP' => 'Engine Compressor',
            'CG' => 'Engine Compressor',
            'CE' => 'Electric Compressor',
            'MN' => 'Manlift',
            'WP' => 'Water Pump',
        ];

        $candidates = [];

        foreach ([$vehicle->unit_category, $vehicle->unit_type, $parent?->unit_category, $parent?->unit_type] as $raw) {
            $clean = trim((string) $raw);
            if ($clean === '') {
                continue;
            }
            $upper = strtoupper($clean);
            if (isset($typeAliases[$upper])) {
                $candidates[] = $typeAliases[$upper];
            }
            $candidates[] = $clean;
        }

        // Ekstrak prefix huruf dari kode unit (misal "EX 03" -> "EX", "CAT-EX" -> "EX")
        $rawCode = strtoupper(trim((string) $vehicle->code));
        $normalizedCode = str_starts_with($rawCode, 'CAT-') ? substr($rawCode, 4) : $rawCode;
        if (preg_match('/^([A-Z]+)/', $normalizedCode, $m)) {
            $prefix = $m[1];
            if (isset($prefixMap[$prefix])) {
                $candidates[] = $prefixMap[$prefix];
            }
        }

        $candidates = array_values(array_unique(array_filter($candidates)));

        // 4. Cari template yang memiliki item ceklis berdasarkan kandidat exact maupun LIKE
        foreach ($candidates as $kw) {
            $found = self::whereHas('items')
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($kw)])
                ->first();
            if ($found) {
                return $found;
            }
        }

        foreach ($candidates as $kw) {
            $found = self::whereHas('items')
                ->where(function ($q) use ($kw) {
                    $q->where('name', 'like', "%{$kw}%")
                      ->orWhere('code', 'like', "%{$kw}%");
                })
                ->first();
            if ($found) {
                return $found;
            }
        }

        return null;
    }
}
