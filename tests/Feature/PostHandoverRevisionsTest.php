<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeSimper;
use App\Models\Gate;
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
use Tests\TestCase;

class PostHandoverRevisionsTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $hseAdmin;
    protected User $qmaAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $this->superAdmin = User::create([
            'name' => 'Super Admin',
            'username' => 'superadmin_test',
            'email' => 'superadmin_test@kmh.co.id',
            'password' => Hash::make('password'),
            'role' => 'super_admin',
        ]);
        $this->superAdmin->assignRole('super_admin');

        $this->hseAdmin = User::create([
            'name' => 'HSE Admin',
            'username' => 'hse_test',
            'email' => 'hse_test@kmh.co.id',
            'password' => Hash::make('password'),
            'role' => 'hse_admin',
        ]);
        $this->hseAdmin->assignRole('hse_admin');

        $this->qmaAdmin = User::create([
            'name' => 'QMA Admin',
            'username' => 'qma_test',
            'email' => 'qma_test@kmh.co.id',
            'password' => Hash::make('password'),
            'role' => 'qma_admin',
        ]);
        $this->qmaAdmin->assignRole('qma_admin');
    }

    public function test_granular_simper_types_are_seeded_and_validated_per_unit_type(): void
    {
        $this->assertDatabaseHas('simper_types', ['code' => 'SIMPER-LV']);
        $this->assertDatabaseHas('simper_types', ['code' => 'SIMPER-DT']);
        $this->assertDatabaseHas('simper_types', ['code' => 'SIMPER-EX']);
        $this->assertDatabaseHas('simper_types', ['code' => 'SIMPER-RC']);

        $lvType = SimperType::where('code', 'SIMPER-LV')->firstOrFail();
        $exType = SimperType::where('code', 'SIMPER-EX')->firstOrFail();
        $rcType = SimperType::where('code', 'SIMPER-RC')->firstOrFail();

        $emp = Employee::create([
            'nik' => 'OP-MULTI-01',
            'name' => 'Operator Multi Unit',
            'unit_kerja' => 'Operasional',
            'division' => 'Operasional',
            'position' => 'Operator',
            'is_operator' => true,
            'simper_expired_at' => Carbon::now()->addYear(),
        ]);

        // Aktif untuk LV dan EX dengan tanggal berbeda; RC kedaluwarsa; tidak punya DT
        EmployeeSimper::create([
            'employee_id' => $emp->id,
            'simper_type_id' => $lvType->id,
            'expired_at' => Carbon::now()->addMonths(6),
            'status' => 'active',
        ]);
        EmployeeSimper::create([
            'employee_id' => $emp->id,
            'simper_type_id' => $exType->id,
            'expired_at' => Carbon::now()->addYears(2),
            'status' => 'active',
        ]);
        EmployeeSimper::create([
            'employee_id' => $emp->id,
            'simper_type_id' => $rcType->id,
            'expired_at' => Carbon::now()->subDay(),
            'status' => 'active',
        ]);

        $lvUnit = Vehicle::create([
            'code' => 'LV 01',
            'category' => 'light_vehicle',
            'brand_type' => 'Toyota Hilux',
            'status' => 'Operation',
            'current_km' => 1000,
        ]);

        $exUnit = Vehicle::create([
            'code' => 'EX 03',
            'category' => 'unit_support',
            'unit_category' => 'Excavator',
            'unit_type' => 'EXCAVATOR',
            'brand_type' => 'Komatsu PC200',
            'status' => 'Operation',
            'current_km' => 500,
        ]);

        $rcUnit = Vehicle::create([
            'code' => 'RC 02',
            'category' => 'unit_support',
            'unit_category' => 'Rough Terrain Crane',
            'unit_type' => 'ROUGHTER CRANE',
            'brand_type' => 'Kato SR-250R',
            'status' => 'Operation',
            'current_km' => 300,
        ]);

        $dtUnit = Vehicle::create([
            'code' => 'DT 01',
            'category' => 'unit_support',
            'unit_category' => 'Dump Truck',
            'unit_type' => 'DUMP TRUCK',
            'brand_type' => 'Howo 336',
            'is_timesheet_mobile' => true,
            'status' => 'Operation',
            'current_km' => 2000,
        ]);

        $emp->refresh()->load('simpers.simperType');

        $this->assertTrue($emp->hasValidSimperForVehicle($lvUnit));
        $this->assertTrue($emp->hasValidSimperForVehicle($exUnit));
        $this->assertFalse($emp->hasValidSimperForVehicle($rcUnit));
        $this->assertFalse($emp->hasValidSimperForVehicle($dtUnit));
    }

    public function test_adding_ex_03_inherits_populated_p2h_checklist_and_self_heals_empty_template(): void
    {
        $exTemplate = P2hTemplate::create([
            'code' => 'EXD4RP',
            'name' => 'Excavator',
            'is_active' => true,
        ]);
        $item1 = P2hTemplateItem::create([
            'template_id' => $exTemplate->id,
            'section' => 'Sebelum Mesin Hidup',
            'title' => 'Periksa Level Oli Mesin Excavator',
            'question_type' => 'choice',
            'sequence' => 1,
        ]);

        $catEx = Vehicle::create([
            'code' => 'CAT-EX',
            'category' => 'unit_support',
            'operational_group' => 'LOADER',
            'unit_category' => 'Excavator',
            'unit_type' => 'EXCAVATOR',
            'brand_type' => 'EXCAVATOR',
            'p2h_template_id' => $exTemplate->id,
            'status' => 'Operation',
        ]);

        // 1. Tambah unit EX 03 via QMA store endpoint
        $resStore = $this->actingAs($this->qmaAdmin)->post(route('qma.vehicles.store'), [
            'code' => 'EX 03',
            'category' => 'unit_support',
            'operational_group' => 'LOADER',
            'unit_type' => 'EXCAVATOR',
            'brand' => 'KOMATSU',
            'model_number' => 'PC200-8',
            'status' => 'Operation',
            'current_km' => 250,
        ]);
        $resStore->assertSessionHas('success');

        $ex03 = Vehicle::where('code', 'EX 03')->firstOrFail();
        $this->assertEquals($catEx->id, $ex03->parent_id);
        $this->assertEquals($exTemplate->id, $ex03->p2h_template_id);
        $this->assertNull(P2hTemplate::where('code', 'EX 03')->first());

        // 2. Uji skenario self-healing: misalkan EX 03 terlanjur terhubung ke template kosong 0 item
        $emptyTemplate = P2hTemplate::create([
            'code' => 'EMPTY-EX-03',
            'name' => 'EXCAVATOR',
            'is_active' => true,
        ]);
        $ex03->update(['p2h_template_id' => $emptyTemplate->id]);

        $formResponse = $this->actingAs($this->qmaAdmin)->get(route('p2h.form', ['code' => 'EX 03']));
        $formResponse->assertStatus(200);
        $formResponse->assertSee('Periksa Level Oli Mesin Excavator');

        $ex03->refresh();
        $this->assertEquals($exTemplate->id, $ex03->p2h_template_id);
    }

    public function test_heavy_equipment_timesheet_access_restricted_by_simper_and_bound_to_logged_in_account(): void
    {
        $exTemplate = P2hTemplate::create(['code' => 'EXD4RP', 'name' => 'Excavator', 'is_active' => true]);

        $exUnit = Vehicle::create([
            'code' => 'EX 03',
            'category' => 'unit_support',
            'unit_category' => 'Excavator',
            'unit_type' => 'EXCAVATOR',
            'brand_type' => 'Komatsu PC200-8',
            'p2h_template_id' => $exTemplate->id,
            'location' => 'Main Dam',
            'status' => 'Operation',
            'current_km' => 1000,
        ]);

        $rcUnit = Vehicle::create([
            'code' => 'RC 02',
            'category' => 'unit_support',
            'unit_category' => 'Rough Terrain Crane',
            'unit_type' => 'ROUGHTER CRANE',
            'brand_type' => 'Kato SR-250R',
            'location' => 'Powerhouse',
            'status' => 'Operation',
            'current_km' => 500,
        ]);

        $lvType = SimperType::where('code', 'SIMPER-LV')->firstOrFail();
        $exType = SimperType::where('code', 'SIMPER-EX')->firstOrFail();

        // A. Karyawan yang hanya memiliki SIMPER LV -> ditolak (403)
        $lvUser = User::create([
            'name' => 'Driver LV Saja',
            'username' => 'EMP-LV-01',
            'email' => 'emplv01@kmh.co.id',
            'password' => Hash::make('password'),
            'role' => 'employee',
        ]);
        $lvUser->assignRole('employee');
        $lvEmp = Employee::create([
            'user_id' => $lvUser->id,
            'nik' => 'EMP-LV-01',
            'name' => 'Driver LV Saja',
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
            ->get(route('employee.support_timesheet.index'))
            ->assertStatus(403);

        $this->actingAs($lvUser)
            ->get(route('employee.dashboard'))
            ->assertStatus(200)
            ->assertDontSee('Timesheet Alat Berat');

        // B. Operator pemegang SIMPER EX -> diizinkan, unit difilter ke EX 03 saja, dan operator terkunci ke dirinya
        $exUser = User::create([
            'name' => 'Operator Excavator',
            'username' => 'EMP-EX-01',
            'email' => 'empex01@kmh.co.id',
            'password' => Hash::make('password'),
            'role' => 'employee',
        ]);
        $exUser->assignRole('employee');
        $exEmp = Employee::create([
            'user_id' => $exUser->id,
            'nik' => 'EMP-EX-01',
            'name' => 'Operator Excavator',
            'is_operator' => true,
            'simper_expired_at' => Carbon::now()->addYear(),
        ]);
        EmployeeSimper::create([
            'employee_id' => $exEmp->id,
            'simper_type_id' => $exType->id,
            'expired_at' => Carbon::now()->addYear(),
            'status' => 'active',
        ]);

        // Catatan operator lain tidak boleh muncul di daftar operator EX
        $otherEmp = Employee::create([
            'nik' => 'EMP-OTHER-99',
            'name' => 'Operator Lain',
            'is_operator' => true,
            'simper_expired_at' => Carbon::now()->addYear(),
        ]);
        UnitSupportTimesheet::create([
            'timesheet_no' => 'TS-US-OTHER-0001',
            'vehicle_id' => $rcUnit->id,
            'operator_id' => $otherEmp->id,
            'date' => Carbon::today(),
            'shift' => 'Shift Siang',
            'meter_type' => 'HM',
            'start_meter' => 500,
            'location' => 'Powerhouse',
            'activity_type' => 'Lifting / Erection',
            'status' => 'Operation',
            'created_by_user_id' => $this->qmaAdmin->id,
        ]);

        $dashRes = $this->actingAs($exUser)->get(route('employee.dashboard'));
        $dashRes->assertStatus(200)->assertSee('Timesheet Alat Berat');

        $tsIndexRes = $this->actingAs($exUser)->get(route('employee.support_timesheet.index'));
        $tsIndexRes->assertStatus(200);
        $tsIndexRes->assertSee('Terikat ke Akun Anda');
        $tsIndexRes->assertSee('Operator Excavator');
        $tsIndexRes->assertDontSee('TS-US-OTHER-0001');
        $tsIndexRes->assertDontSee('id="addOperatorSelect"', false);

        $visibleUnits = $tsIndexRes->viewData('unitSupports')->pluck('code')->all();
        $this->assertContains('EX 03', $visibleUnits);
        $this->assertNotContains('RC 02', $visibleUnits);

        // Submit timesheet EX 03 meski form payload mencoba spoof operator_id orang lain -> tetap tersimpan atas nama akun login!
        $storeRes = $this->actingAs($exUser)->post(route('employee.support_timesheet.store'), [
            'vehicle_id' => $exUnit->id,
            'operator_id' => $otherEmp->id, // Percobaan spoof
            'date' => Carbon::today()->toDateString(),
            'shift' => 'Shift Siang',
            'meter_type' => 'HM',
            'start_meter' => 1005,
            'location' => 'Main Dam',
            'activity_type' => 'Galian Material',
            'status' => 'Operation',
        ]);
        $storeRes->assertSessionHas('success');

        $this->assertDatabaseHas('unit_support_timesheets', [
            'vehicle_id' => $exUnit->id,
            'operator_id' => $exEmp->id,
            'created_by_user_id' => $exUser->id,
        ]);
        $this->assertDatabaseMissing('unit_support_timesheets', [
            'vehicle_id' => $exUnit->id,
            'operator_id' => $otherEmp->id,
        ]);

        // Mencoba input timesheet RC 02 dengan akun pemegang SIMPER EX -> ditolak
        $rcStoreRes = $this->actingAs($exUser)->post(route('employee.support_timesheet.store'), [
            'vehicle_id' => $rcUnit->id,
            'date' => Carbon::today()->toDateString(),
            'shift' => 'Shift Siang',
            'meter_type' => 'HM',
            'start_meter' => 505,
            'location' => 'Powerhouse',
            'activity_type' => 'Lifting / Erection',
            'status' => 'Operation',
        ]);
        $rcStoreRes->assertSessionHas('error');
        $this->assertDatabaseMissing('unit_support_timesheets', [
            'vehicle_id' => $rcUnit->id,
            'operator_id' => $exEmp->id,
        ]);

        // C. Cabut permission Spatie employee.support_timesheet pada user -> akses ditolak (403)
        $role = Role::findByName('employee');
        $role->revokePermissionTo('employee.support_timesheet');
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $this->actingAs($exUser->fresh())
            ->get(route('employee.support_timesheet.index'))
            ->assertStatus(403);
    }

    public function test_satpam_gate_officer_and_super_admin_permissions_do_not_conflict(): void
    {
        $gate = Gate::create([
            'name' => 'Pos Utama',
            'code' => 'PG-01',
            'is_active' => true,
        ]);

        $guardUser = User::create([
            'name' => 'Satpam Uji',
            'username' => 'R1-999',
            'email' => 'r1999@kmh.co.id',
            'password' => Hash::make('password'),
            'role' => 'gate_officer',
            'gate_id' => $gate->id,
        ]);
        $guardUser->assignRole('gate_officer');

        SecurityGuard::create([
            'badge_id' => 'R1-999',
            'name' => 'Satpam Uji',
            'team' => 1,
            'gate_id' => $gate->id,
            'user_id' => $guardUser->id,
            'is_active' => true,
        ]);

        // Satpam tetap bisa membuka halaman inspeksi gerbang, dan diblokir dari timesheet alat berat
        $this->actingAs($guardUser)->get(route('pg.gate.inspection'))->assertStatus(200);
        $this->actingAs($guardUser)->get(route('employee.support_timesheet.index'))->assertStatus(403);

        // Super Admin tetap memiliki akses penuh ke QMA Support Timesheet & Manajemen User
        $this->actingAs($this->superAdmin)->get(route('qma.support_timesheet.index'))->assertStatus(200);
        $this->actingAs($this->superAdmin)->get(route('admin.users.index'))->assertStatus(200);
    }
}
