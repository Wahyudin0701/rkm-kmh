<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeSimper;
use App\Models\Gate;
use App\Models\P2hRecord;
use App\Models\P2hTemplate;
use App\Models\P2hTemplateItem;
use App\Models\SecurityGuard;
use App\Models\SimperType;
use App\Models\UnitSupportTimesheet;
use App\Models\User;
use App\Models\Vehicle;
use Carbon\Carbon;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class UatScenariosVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $hseAdmin;
    protected User $qmaAdmin;
    protected P2hTemplate $exTemplate;
    protected P2hTemplateItem $exItem1;
    protected P2hTemplateItem $exItem2;
    protected Vehicle $catEx;
    protected Vehicle $ex03;
    protected Vehicle $rc02;
    protected Vehicle $dt01;
    protected Vehicle $lv01;
    protected Gate $gateMain;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $this->superAdmin = User::create([
            'name' => 'Super Admin UAT',
            'username' => 'uat_superadmin',
            'email' => 'uat_superadmin@kmh.co.id',
            'password' => Hash::make('password'),
            'role' => 'super_admin',
        ]);
        $this->superAdmin->assignRole('super_admin');

        $this->hseAdmin = User::create([
            'name' => 'HSE Admin UAT',
            'username' => 'uat_hse',
            'email' => 'uat_hse@kmh.co.id',
            'password' => Hash::make('password'),
            'role' => 'hse_admin',
        ]);
        $this->hseAdmin->assignRole('hse_admin');

        $this->qmaAdmin = User::create([
            'name' => 'QMA Admin UAT',
            'username' => 'uat_qma',
            'email' => 'uat_qma@kmh.co.id',
            'password' => Hash::make('password'),
            'role' => 'qma_admin',
        ]);
        $this->qmaAdmin->assignRole('qma_admin');

        $this->exTemplate = P2hTemplate::create([
            'code' => 'EXD4RP',
            'name' => 'Excavator',
            'is_active' => true,
        ]);

        $this->exItem1 = P2hTemplateItem::create([
            'template_id' => $this->exTemplate->id,
            'section' => 'Sebelum Mesin Hidup',
            'title' => 'Periksa Level Oli Mesin',
            'question_type' => 'choice',
            'sequence' => 1,
        ]);

        $this->exItem2 = P2hTemplateItem::create([
            'template_id' => $this->exTemplate->id,
            'section' => 'Sebelum Mesin Hidup',
            'title' => 'Periksa Kondisi Track & Undercarriage',
            'question_type' => 'choice',
            'sequence' => 2,
        ]);

        $this->catEx = Vehicle::create([
            'code' => 'CAT-EX',
            'category' => 'unit_support',
            'operational_group' => 'LOADER',
            'unit_category' => 'Excavator',
            'unit_type' => 'EXCAVATOR',
            'brand_type' => 'EXCAVATOR',
            'p2h_template_id' => $this->exTemplate->id,
            'status' => 'Operation',
        ]);

        $this->ex03 = Vehicle::create([
            'code' => 'EX 03',
            'category' => 'unit_support',
            'parent_id' => $this->catEx->id,
            'operational_group' => 'LOADER',
            'unit_category' => 'Excavator',
            'unit_type' => 'EXCAVATOR',
            'brand_type' => 'Komatsu PC200-8',
            'p2h_template_id' => $this->exTemplate->id,
            'location' => 'Main Dam',
            'status' => 'Operation',
            'current_km' => 1000.0,
        ]);

        $this->rc02 = Vehicle::create([
            'code' => 'RC 02',
            'category' => 'unit_support',
            'operational_group' => 'HANDLING',
            'unit_category' => 'Rough Terrain Crane',
            'unit_type' => 'ROUGHTER CRANE',
            'brand_type' => 'Kato SR-250R',
            'location' => 'Powerhouse',
            'status' => 'Operation',
            'current_km' => 500.0,
        ]);

        $this->dt01 = Vehicle::create([
            'code' => 'DT 01',
            'category' => 'unit_support',
            'operational_group' => 'HAULING',
            'unit_category' => 'Dump Truck',
            'unit_type' => 'DUMP TRUCK',
            'brand_type' => 'Howo Sinotruk 336',
            'is_timesheet_mobile' => true,
            'location' => 'Quarry',
            'status' => 'Operation',
            'current_km' => 2500.0,
        ]);

        $this->lv01 = Vehicle::create([
            'code' => 'LV 01',
            'category' => 'light_vehicle',
            'brand_type' => 'Toyota Hilux 4x4',
            'license_plate' => 'BH 1001 KM',
            'status' => 'Operation',
            'current_km' => 12000.0,
        ]);

        $this->gateMain = Gate::create([
            'name' => 'PH - Utama',
            'code' => 'PG-MAIN',
            'is_active' => true,
        ]);
    }

    public function test_scenario_1_p2h_ex03_and_new_unit_workflow(): void
    {
        // 1. Admin QMA menambahkan unit baru EX 99 via endpoint utama Heavy Equipment
        $resStore = $this->actingAs($this->qmaAdmin)->post(route('qma.vehicles.store'), [
            'code' => 'EX 99',
            'category' => 'unit_support',
            'operational_group' => 'LOADER',
            'unit_type' => 'EXCAVATOR',
            'brand' => 'KOMATSU',
            'model_number' => 'PC200-8',
            'status' => 'Operation',
            'current_km' => 250,
        ]);
        $resStore->assertSessionHas('success');

        $ex99 = Vehicle::where('code', 'EX 99')->firstOrFail();
        $this->assertEquals($this->catEx->id, $ex99->parent_id);
        $this->assertEquals($this->exTemplate->id, $ex99->p2h_template_id);
        $this->assertNull(P2hTemplate::where('code', 'EX 99')->first());

        // 2. Pencarian katalog P2H toleran spasi ('EX99' menemukan 'EX 99')
        $opUser = User::create([
            'name' => 'Operator Uji P2H',
            'username' => 'UAT-OP-P2H',
            'email' => 'uat_op_p2h@kmh.co.id',
            'password' => Hash::make('password'),
            'role' => 'employee',
        ]);
        $opUser->assignRole('employee');

        $this->actingAs($opUser)
            ->get(route('p2h.index', ['search' => 'EX99']))
            ->assertStatus(200)
            ->assertSee('EX 99');

        // 3. Buka form P2H EX 99 dan EX 03 -> daftar ceklis muncul lengkap
        $this->actingAs($opUser)
            ->get(route('p2h.form', ['code' => 'EX 99']))
            ->assertStatus(200)
            ->assertSee('Periksa Level Oli Mesin')
            ->assertSee('Periksa Kondisi Track');

        // 4. Submit P2H untuk EX 99 dengan 1 temuan rusak -> unit jadi Breakdown & HM terupdate
        $submitRes = $this->actingAs($opUser)->post(route('p2h.store', ['code' => 'EX 99']), [
            'template_id' => $this->exTemplate->id,
            'shift' => 'Shift 1 (Siang)',
            'start_hm' => 260.5,
            'items' => [
                $this->exItem1->id => ['condition' => 'baik'],
                $this->exItem2->id => ['condition' => 'rusak', 'notes' => 'Track sebelah kiri kendur'],
            ],
        ]);
        $submitRes->assertSessionHas('success');

        $ex99->refresh();
        $this->assertEquals(260.5, (float) $ex99->current_km);
        $this->assertEquals('Breakdown', $ex99->status);

        $record = P2hRecord::where('vehicle_id', $ex99->id)->firstOrFail();
        $this->assertEquals('pending', $record->validation_status);
        $this->assertEquals(1, $record->defect_count);

        // 5. QMA Admin meninjau dan menyetujui P2H tersebut
        $this->actingAs($this->qmaAdmin)
            ->post(route('qma.p2h.approve', $record->id), ['validation_notes' => 'Disetujui untuk perbaikan minor.'])
            ->assertSessionHas('success');

        $this->assertEquals('approved', $record->fresh()->validation_status);
    }

    public function test_scenario_2_granular_simper_assignment_renewal_and_clear(): void
    {
        // Verifikasi master jenis SIMPER granular tersedia di HSE Jenis SIMPER
        $this->actingAs($this->hseAdmin)
            ->get(route('hse.simper_types.index'))
            ->assertStatus(200)
            ->assertSee('SIMPER-LV')
            ->assertSee('SIMPER-DT')
            ->assertSee('SIMPER-EX')
            ->assertSee('SIMPER-RC');

        $lvType = SimperType::where('code', 'SIMPER-LV')->firstOrFail();
        $exType = SimperType::where('code', 'SIMPER-EX')->firstOrFail();
        $rcType = SimperType::where('code', 'SIMPER-RC')->firstOrFail();

        $empB = Employee::create([
            'nik' => 'UAT-EMP-B',
            'name' => 'Budi Multi SIMPER',
            'unit_kerja' => 'Operasional',
            'division' => 'Operasional',
            'position' => 'Operator',
            'is_operator' => true,
        ]);

        $lvDate = Carbon::now()->addYear()->format('Y-m-d');
        $exDate = Carbon::now()->addYears(2)->format('Y-m-d');

        // Assign SIMPER-LV dan SIMPER-EX dengan tanggal berbeda (tanpa SIMPER-RC)
        $this->actingAs($this->hseAdmin)->post(route('hse.employees.update', $empB->id), [
            'nik' => $empB->nik,
            'name' => $empB->name,
            'unit_kerja' => 'Operasional',
            'division' => 'Operasional',
            'position' => 'Operator',
            'is_operator' => '1',
            'has_simper_matrix' => '1',
            'simper_assignments' => [
                $lvType->id => ['enabled' => '1', 'simper_number' => 'SMP-LV-01', 'expired_at' => $lvDate],
                $exType->id => ['enabled' => '1', 'simper_number' => 'SMP-EX-01', 'expired_at' => $exDate],
            ],
        ])->assertSessionHas('success');

        $empB->refresh()->load('simpers.simperType');
        $this->assertTrue($empB->hasValidSimperForVehicle($this->lv01));
        $this->assertTrue($empB->hasValidSimperForVehicle($this->ex03));
        $this->assertFalse($empB->hasValidSimperForVehicle($this->rc02));

        // Badge terpisah muncul di halaman Data Simper HSE
        $this->actingAs($this->hseAdmin)
            ->get(route('hse.employees.index', ['search' => 'UAT-EMP-B']))
            ->assertStatus(200)
            ->assertSee('LV:')
            ->assertSee('EX:');

        // Perpanjang SIMPER-EX saja -> tanggal SIMPER-LV tetap tidak berubah
        $newExDate = Carbon::now()->addYears(3)->format('Y-m-d');
        $this->actingAs($this->hseAdmin)->post(route('hse.employees.update', $empB->id), [
            'is_operator' => '1',
            'renew_simper_type_id' => (string) $exType->id,
            'simper_expired_at' => $newExDate,
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('employee_simpers', [
            'employee_id' => $empB->id,
            'simper_type_id' => $lvType->id,
            'expired_at' => $lvDate . ' 00:00:00',
        ]);
        $this->assertDatabaseHas('employee_simpers', [
            'employee_id' => $empB->id,
            'simper_type_id' => $exType->id,
            'expired_at' => $newExDate . ' 00:00:00',
        ]);

        // Uncheck seluruh SIMPER (has_simper_matrix = 1 tanpa simper_assignments) -> seluruh record SIMPER dibersihkan
        $this->actingAs($this->hseAdmin)->post(route('hse.employees.update', $empB->id), [
            'nik' => $empB->nik,
            'name' => $empB->name,
            'unit_kerja' => 'Operasional',
            'division' => 'Operasional',
            'position' => 'Operator',
            'is_operator' => '1',
            'has_simper_matrix' => '1',
        ])->assertSessionHas('success');

        $this->assertEquals(0, EmployeeSimper::where('employee_id', $empB->id)->count());
        $this->assertNull($empB->fresh()->simper_expired_at);
    }

    public function test_scenario_3_heavy_equipment_timesheet_gate_binding_and_qma_sync(): void
    {
        $lvType = SimperType::where('code', 'SIMPER-LV')->firstOrFail();
        $exType = SimperType::where('code', 'SIMPER-EX')->firstOrFail();

        // Karyawan A: hanya SIMPER LV
        $userA = User::create([
            'name' => 'Karyawan A LV',
            'username' => 'UAT-A',
            'email' => 'uat_a@kmh.co.id',
            'password' => Hash::make('password'),
            'role' => 'employee',
        ]);
        $userA->assignRole('employee');
        $empA = Employee::create([
            'user_id' => $userA->id,
            'nik' => 'UAT-A',
            'name' => 'Karyawan A LV',
            'is_operator' => true,
            'simper_expired_at' => Carbon::now()->addYear(),
        ]);
        EmployeeSimper::create([
            'employee_id' => $empA->id,
            'simper_type_id' => $lvType->id,
            'expired_at' => Carbon::now()->addYear(),
            'status' => 'active',
        ]);

        $this->actingAs($userA)->get(route('employee.dashboard'))
            ->assertStatus(200)
            ->assertSee('Timesheet Kendaraan Ringan')
            ->assertDontSee('Timesheet Alat Berat');
        $this->actingAs($userA)->get(route('employee.support_timesheet.index'))->assertStatus(403);
        $this->actingAs($userA)->get(route('qma.support_timesheet.index'))->assertStatus(403);

        // Karyawan B: SIMPER-LV + SIMPER-EX (tanpa SIMPER-RC)
        $userB = User::create([
            'name' => 'Karyawan B Excavator',
            'username' => 'UAT-B',
            'email' => 'uat_b@kmh.co.id',
            'password' => Hash::make('password'),
            'role' => 'employee',
        ]);
        $userB->assignRole('employee');
        $empB = Employee::create([
            'user_id' => $userB->id,
            'nik' => 'UAT-B',
            'name' => 'Karyawan B Excavator',
            'is_operator' => true,
            'simper_expired_at' => Carbon::now()->addYear(),
        ]);
        EmployeeSimper::create([
            'employee_id' => $empB->id,
            'simper_type_id' => $lvType->id,
            'expired_at' => Carbon::now()->addYear(),
            'status' => 'active',
        ]);
        EmployeeSimper::create([
            'employee_id' => $empB->id,
            'simper_type_id' => $exType->id,
            'expired_at' => Carbon::now()->addYears(2),
            'status' => 'active',
        ]);

        $this->actingAs($userB)->get(route('employee.dashboard'))
            ->assertStatus(200)
            ->assertSee('Timesheet Alat Berat');

        // B submit timesheet EX 03 -> tersimpan terikat ke B & sinkron ke lokasi/HM EX 03
        $this->actingAs($userB)->post(route('employee.support_timesheet.store'), [
            'vehicle_id' => $this->ex03->id,
            'operator_id' => $empA->id, // Percobaan spoof -> harus diabaikan
            'date' => Carbon::today()->toDateString(),
            'shift' => 'Shift Siang',
            'meter_type' => 'HM',
            'start_meter' => 1012.5,
            'location' => 'Spillway Area',
            'activity_type' => 'Galian Material',
            'status' => 'Operation',
        ])->assertSessionHas('success');

        $ts = UnitSupportTimesheet::where('vehicle_id', $this->ex03->id)->where('operator_id', $empB->id)->firstOrFail();

        $this->ex03->refresh();
        $this->assertEquals('Spillway Area', $this->ex03->location);
        $this->assertEquals(1012.5, (float) $this->ex03->current_km);
        $this->assertDatabaseHas('vehicle_location_histories', [
            'vehicle_id' => $this->ex03->id,
            'location' => 'Spillway Area',
        ]);

        // B tidak diizinkan edit/hapus timesheet via endpoint QMA
        $this->actingAs($userB)->delete(route('qma.support_timesheet.destroy', $ts->id))->assertStatus(403);

        // QMA melihat entri milik B & unitOperatorsMap akurat (EX 03 punya B, RC 02 tidak punya B)
        $qmaRes = $this->actingAs($this->qmaAdmin)->get(route('qma.support_timesheet.index'));
        $qmaRes->assertStatus(200)->assertSee($ts->timesheet_no)->assertSee('Karyawan B Excavator');
        $map = $qmaRes->viewData('unitOperatorsMap');
        $this->assertContains($empB->id, $map[$this->ex03->id]);
        $this->assertNotContains($empB->id, $map[$this->rc02->id]);

        // Super Admin mencabut permission employee.support_timesheet dari role employee -> B langsung terblokir 403
        $employeeRole = Role::findByName('employee');
        $employeeRole->revokePermissionTo('employee.support_timesheet');
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $this->actingAs($userB->fresh())->get(route('employee.dashboard'))->assertDontSee('Timesheet Alat Berat');
        $this->actingAs($userB->fresh())->get(route('employee.support_timesheet.index'))->assertStatus(403);

        // Kembalikan permission role employee
        $employeeRole->givePermissionTo('employee.support_timesheet');
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function test_scenario_4_satpam_mobilisasi_lv_and_super_admin_regression(): void
    {
        $lvType = SimperType::where('code', 'SIMPER-LV')->firstOrFail();
        $exType = SimperType::where('code', 'SIMPER-EX')->firstOrFail();

        // 1. Akun Satpam (gate_officer)
        $guardUser = User::create([
            'name' => 'Satpam UAT',
            'username' => 'R1-UAT',
            'email' => 'r1uat@kmh.co.id',
            'password' => Hash::make('password'),
            'role' => 'gate_officer',
            'gate_id' => $this->gateMain->id,
        ]);
        $guardUser->assignRole('gate_officer');
        SecurityGuard::create([
            'badge_id' => 'R1-UAT',
            'name' => 'Satpam UAT',
            'team' => 1,
            'gate_id' => $this->gateMain->id,
            'user_id' => $guardUser->id,
            'is_active' => true,
        ]);

        $this->actingAs($guardUser)->get(route('pg.gate.inspection'))->assertStatus(200);
        $this->actingAs($guardUser)->get(route('employee.support_timesheet.index'))->assertStatus(403);
        $this->actingAs($guardUser)->get(route('qma.support_timesheet.index'))->assertStatus(403);

        // 2. Pemegang SIMPER-EX saja tidak melihat LV di katalog /timesheet
        $exOnlyUser = User::create([
            'name' => 'Operator EX Saja',
            'username' => 'UAT-EX-ONLY',
            'email' => 'uatexonly@kmh.co.id',
            'password' => Hash::make('password'),
            'role' => 'employee',
        ]);
        $exOnlyUser->assignRole('employee');
        $exOnlyEmp = Employee::create([
            'user_id' => $exOnlyUser->id,
            'nik' => 'UAT-EX-ONLY',
            'name' => 'Operator EX Saja',
            'is_operator' => true,
            'simper_expired_at' => Carbon::now()->addYear(),
        ]);
        EmployeeSimper::create([
            'employee_id' => $exOnlyEmp->id,
            'simper_type_id' => $exType->id,
            'expired_at' => Carbon::now()->addYear(),
            'status' => 'active',
        ]);

        $this->actingAs($exOnlyUser)
            ->get(route('timesheet.index'))
            ->assertStatus(200)
            ->assertDontSee('LV 01');

        // 3. Pemegang SIMPER-LV melihat LV 01 di /timesheet dan lolos validasi AJAX NIK
        $lvUser = User::create([
            'name' => 'Driver LV UAT',
            'username' => 'UAT-LV-OK',
            'email' => 'uatlvok@kmh.co.id',
            'password' => Hash::make('password'),
            'role' => 'employee',
        ]);
        $lvUser->assignRole('employee');
        $lvEmp = Employee::create([
            'user_id' => $lvUser->id,
            'nik' => 'UAT-LV-OK',
            'name' => 'Driver LV UAT',
            'is_operator' => true,
            'simper_expired_at' => Carbon::now()->addYear(),
        ]);
        EmployeeSimper::create([
            'employee_id' => $lvEmp->id,
            'simper_type_id' => $lvType->id,
            'expired_at' => Carbon::now()->addYear(),
            'status' => 'active',
        ]);

        $this->actingAs($lvUser)
            ->get(route('timesheet.index'))
            ->assertStatus(200)
            ->assertSee('LV 01');

        // 4. Super Admin mengakses Kelola Pengguna (melihat Satpam), Role & Permission (melihat permission baru), & QMA Timesheet
        $this->actingAs($this->superAdmin)
            ->get(route('admin.users.index', ['search' => 'R1-UAT']))
            ->assertStatus(200)
            ->assertSee('Satpam UAT');

        $this->actingAs($this->superAdmin)
            ->get(route('admin.roles.index'))
            ->assertStatus(200)
            ->assertSee('Mengisi Timesheet Alat Berat (Operator)');

        $this->actingAs($this->superAdmin)
            ->get(route('qma.support_timesheet.index'))
            ->assertStatus(200);
    }
}
