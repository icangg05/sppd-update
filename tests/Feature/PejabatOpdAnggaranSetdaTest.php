<?php

namespace Tests\Feature;

use App\Enums\DepartmentType;
use App\Enums\PositionScope;
use App\Livewire\UserForm;
use App\Models\Department;
use App\Models\Position;
use App\Models\SppdWorkflow;
use App\Models\User;
use App\Services\SppdWorkflowService;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\SppdWorkflowSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Kadis & Sekretaris OPD yang perjalanannya dibiayai anggaran Setda: akun keduanya dicatat di
 * unit Setda dengan role Kepala OPD / Sekretaris OPD. Di unit Setda kedua role itu boleh dipegang
 * banyak orang, punya alur sendiri (Kabag → Asisten → Sekda, luar daerah lanjut ke Wali Kota),
 * dan tidak pernah menjadi penyetuju maupun atasan pegawai Setda.
 */
class PejabatOpdAnggaranSetdaTest extends TestCase
{
    use RefreshDatabase;

    private const ROLES = ['kepala_opd', 'sekretaris_opd'];

    private SppdWorkflowService $service;
    private Department $bagianUmum;
    private Department $dinsos;
    /** @var array<string, Position> jabatan per role */
    private array $jabatan = [];
    /** @var array<string, User> akun kedua di Bagian Umum per role */
    private array $diSetda = [];
    /** @var array<string, User> akun asli di Dinas Sosial per role */
    private array $diOpd = [];
    private User $sekda;
    private User $walikota;
    private User $asisten;
    private User $kabagUmum;
    private User $stafUmum;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
        $this->seed(SppdWorkflowSeeder::class);
        $this->withoutVite();
        $this->service = app(SppdWorkflowService::class);

        $setda = Department::create(['name' => 'Sekretariat Daerah', 'type' => DepartmentType::SETDA, 'level' => 1]);
        $asistenUmum = Department::create(['name' => 'Asisten Administrasi Umum', 'type' => DepartmentType::ASISTEN, 'level' => 2, 'parent_id' => $setda->id]);
        $this->bagianUmum = Department::create(['name' => 'Bagian Umum', 'type' => DepartmentType::BAGIAN, 'level' => 3, 'parent_id' => $asistenUmum->id]);
        $this->dinsos = Department::create(['name' => 'Dinas Sosial', 'type' => DepartmentType::OPD, 'level' => 1]);

        $this->jabatan = [
            'kepala_opd' => Position::create(['name' => 'Kepala Dinas', 'default_role' => 'kepala_opd', 'uniqueness_scope' => PositionScope::DEPARTMENT->value, 'level' => 20]),
            'sekretaris_opd' => Position::create(['name' => 'Sekretaris Dinas', 'default_role' => 'sekretaris_opd', 'uniqueness_scope' => PositionScope::DEPARTMENT->value, 'level' => 30]),
        ];

        $this->sekda = $this->user('sekda', $setda);
        $this->walikota = $this->user('walikota', $setda);
        $this->asisten = $this->user('asisten', $asistenUmum);
        $this->kabagUmum = $this->user('kabid_irban_kabag', $this->bagianUmum);
        $this->stafUmum = $this->user('staf', $this->bagianUmum);

        // Akun asli pejabat di instansinya dan akun keduanya di Bagian Umum (NIP sama).
        foreach (self::ROLES as $i => $role) {
            $nip = '19700101200001100' . $i;
            $this->diOpd[$role] = $this->user($role, $this->dinsos, ['nip' => $nip, 'position_id' => $this->jabatan[$role]->id]);
            $this->diSetda[$role] = $this->user($role, $this->bagianUmum, ['nip' => $nip, 'position_id' => $this->jabatan[$role]->id]);
        }
    }

    private function user(string $role, Department $department, array $attributes = []): User
    {
        $user = User::factory()->create(['department_id' => $department->id, ...$attributes]);
        $user->assignRole($role);

        return $user;
    }

    /** @return array<int, array{0: ?int, 1: bool, 2: bool}> [approver_id, signs_spt, signs_sppd] per tahap */
    private function steps(User $pelaksana, string $domain): array
    {
        return array_map(fn (array $s) => [$s['approver_id'], $s['signs_spt'], $s['signs_sppd']], $this->service->simulateApprovals($pelaksana, $domain));
    }

    public function test_kepala_dan_sekretaris_opd_boleh_lebih_dari_satu_di_unit_setda_tapi_tetap_tunggal_di_opd(): void
    {
        $admin = $this->user('admin_opd', $this->bagianUmum);
        $superAdmin = $this->user('super_admin', $this->dinsos);

        foreach (self::ROLES as $role) {
            // Unit Setda: role & jabatan yang sudah dipegang tidak menghalangi pejabat OPD lain.
            $this->assertNull(User::roleConflictHolder($role, $this->bagianUmum->id), $role);
            $this->assertNull($this->jabatan[$role]->conflictingHolder($this->bagianUmum->id), $role);

            $lain = $this->user('staf', $this->bagianUmum, ['username' => "lain.{$role}", 'position_id' => $this->jabatan[$role]->id]);
            Livewire::actingAs($admin)->test(UserForm::class, ['user' => $lain])
                ->set('role', $role)
                ->call('save')
                ->assertHasNoErrors();
            $this->assertTrue($lain->fresh()->hasRole($role), $role);

            // OPD biasa: tetap satu orang per unit.
            $this->assertSame($this->diOpd[$role]->id, User::roleConflictHolder($role, $this->dinsos->id)?->id, $role);
            $this->assertSame($this->diOpd[$role]->id, $this->jabatan[$role]->conflictingHolder($this->dinsos->id)?->id, $role);

            $calon = $this->user('staf', $this->dinsos);
            Livewire::actingAs($superAdmin)->test(UserForm::class, ['user' => $calon])
                ->set('role', $role)
                ->call('save')
                ->assertHasErrors(['role']);
        }
    }

    public function test_alur_kepala_dan_sekretaris_opd_beranggaran_setda(): void
    {
        foreach (self::ROLES as $role) {
            // Dalam daerah: Kabag Umum → Asisten → Sekda (menandatangani SPT & SPPD).
            $this->assertSame([
                [$this->kabagUmum->id, false, false],
                [$this->asisten->id, false, false],
                [$this->sekda->id, true, true],
            ], $this->steps($this->diSetda[$role], 'dalam_daerah'), $role);

            // Luar daerah & luar negeri: Sekda menandatangani SPPD, Wali Kota menandatangani SPT.
            foreach (['lddp', 'ldlp', 'luar_negeri'] as $domain) {
                $this->assertSame([
                    [$this->kabagUmum->id, false, false],
                    [$this->asisten->id, false, false],
                    [$this->sekda->id, false, true],
                    [$this->walikota->id, true, false],
                ], $this->steps($this->diSetda[$role], $domain), "{$role} {$domain}");
            }

            // Jabatannya di unit Setda kini memberi role itu (ada alurnya).
            $this->assertSame($role, $this->jabatan[$role]->roleForDepartment($this->bagianUmum));
        }
    }

    public function test_pejabat_opd_beranggaran_setda_bukan_penyetuju_maupun_atasan_pegawai_setda(): void
    {
        // Atasan turunan struktur Kabag Umum tetap Asisten, bukan Kadis/Sekretaris (tingkatnya di atas Kabag).
        $this->assertSame($this->asisten->id, $this->service->supervisorChain($this->kabagUmum)['links'][0]['user']->id ?? null);

        // Alur staf Bagian Umum tidak berubah.
        $this->assertSame([
            [$this->kabagUmum->id, false, false],
            [$this->asisten->id, false, false],
            [$this->sekda->id, true, true],
        ], $this->steps($this->stafUmum, 'dalam_daerah'));

        // Mereka tidak ditawarkan sebagai atasan langsung pegawai Bagian Umum.
        $calon = array_column($this->service->supervisorCandidates($this->stafUmum), 'id');
        $this->assertContains($this->kabagUmum->id, $calon);
        foreach (self::ROLES as $role) {
            $this->assertNotContains($this->diSetda[$role]->id, $calon, $role);
        }
    }

    public function test_migrasi_menyisipkan_alur_yang_sama_dengan_seeder_sekali_saja(): void
    {
        $migrations = [
            '2026_11_25_000001_add_kepala_opd_anggaran_setda_workflows' => 'Kepala OPD',
            '2026_11_25_000002_add_sekretaris_opd_anggaran_setda_workflows' => 'Sekretaris OPD',
        ];

        foreach ($migrations as $file => $sebutan) {
            $names = ["{$sebutan} Beranggaran Setda — Dalam Daerah", "{$sebutan} Beranggaran Setda — Luar Daerah & Luar Negeri"];
            $snapshot = fn () => SppdWorkflow::whereIn('name', $names)->orderBy('name')->get()
                ->map(fn (SppdWorkflow $w) => [$w->name, $w->department_type, $w->applicant_role, $w->destination, $w->steps])->all();
            $fromSeeder = $snapshot();
            $this->assertCount(2, $fromSeeder, $file);

            $migration = require database_path("migrations/{$file}.php");
            SppdWorkflow::whereIn('name', $names)->delete();
            $migration->up();
            $migration->up();
            $this->assertSame($fromSeeder, $snapshot(), $file);

            $migration->down();
            $this->assertSame(0, SppdWorkflow::whereIn('name', $names)->count(), $file);
        }
    }
}
