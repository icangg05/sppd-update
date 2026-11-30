<?php

namespace Tests\Feature;

use App\Enums\DepartmentType;
use App\Models\Budget;
use App\Models\Department;
use App\Models\SppdCategory;
use App\Models\SppdRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Migrasi unit pemilik SPPD (pelaksana luar OPD): SPPD lama mendapat unit kerja pelaksananya, sehingga
 * daftar SPPD tiap unit tidak berubah.
 *
 * Memakai DatabaseMigrations (tanpa transaksi pembungkus): di SQLite, menghapus kolom ber-FK membangun
 * ulang tabel sppd_requests, dan PRAGMA foreign_keys=OFF tidak berlaku di dalam transaksi.
 */
class PemilikSppdMigrationTest extends TestCase
{
    use DatabaseMigrations;

    public function test_sppd_lama_milik_unit_kerja_pelaksana(): void
    {
        $migration = require database_path('migrations/2026_11_27_000001_add_department_id_to_sppd_requests.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('sppd_requests', 'department_id'));
        $this->assertFalse(Schema::hasTable('cross_opd_assignments'));

        $dinas = Department::create(['name' => 'Dinas Sosial', 'type' => DepartmentType::OPD, 'level' => 1]);
        $bidang = Department::create(['name' => 'Bidang Rehabilitasi', 'type' => DepartmentType::OPD, 'level' => 2, 'parent_id' => $dinas->id]);
        $budget = Budget::create(['department_id' => $dinas->id, 'description' => 'Perjalanan dinas', 'year' => now()->year]);
        $category = SppdCategory::create(['name' => 'Koordinasi']);
        $sppdOf = fn (Department $unit) => DB::table('sppd_requests')->insertGetId([
            'user_id' => $id = User::factory()->create(['department_id' => $unit->id])->id, 'creator_id' => $id, 'budget_id' => $budget->id,
            'category_id' => $category->id, 'purpose' => 'Rapat', 'start_date' => '2026-12-01', 'end_date' => '2026-12-02',
            'domain' => 'dalam_daerah', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $sppdDinas = $sppdOf($dinas);
        $sppdBidang = $sppdOf($bidang);

        $migration->up();

        $this->assertSame($dinas->id, SppdRequest::find($sppdDinas)->department_id);
        $this->assertSame($bidang->id, SppdRequest::find($sppdBidang)->department_id);
        $this->assertTrue(Schema::hasColumns('cross_opd_assignments', ['user_id', 'department_id', 'atasan_id', 'pptk_id', 'kpa_id', 'kpa_label', 'bendahara_id']));
    }
}
