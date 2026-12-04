<?php

namespace Tests\Feature;

use App\Enums\CostCategory;
use App\Enums\DepartmentType;
use App\Enums\SppdStatus;
use App\Livewire\Sppd\ActualExpenses;
use App\Livewire\Sppd\CostDetails;
use App\Models\Budget;
use App\Models\Department;
use App\Models\SppdCategory;
use App\Models\SppdRequest;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Uraian Pengeluaran Riil & Rincian Biaya selalu diawali huruf kapital, dan placeholder Uraian
 * Rincian Biaya mengikuti kategori yang dipilih (permintaan OPD, 2026-12-04).
 */
class UraianBiayaTest extends TestCase
{
    use RefreshDatabase;

    private User $kasubag;
    private User $staf;
    private SppdRequest $sppd;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
        $this->withoutVite();

        $dinas = Department::create(['name' => 'Dinas Perhubungan', 'type' => DepartmentType::OPD, 'level' => 1]);
        $this->kasubag = User::factory()->create(['department_id' => $dinas->id]);
        $this->kasubag->assignRole('kasubid_kasubag');
        $this->staf = User::factory()->create(['department_id' => $dinas->id]);
        $this->staf->assignRole('staf');

        $budget = new Budget(['department_id' => $dinas->id, 'description' => 'Perjalanan dinas', 'year' => now()->year]);
        $budget->save();

        $this->sppd = SppdRequest::create([
            'user_id' => $this->staf->id,
            'creator_id' => $this->kasubag->id,
            'budget_id' => $budget->id,
            'category_id' => SppdCategory::create(['name' => 'Koordinasi'])->id,
            'purpose' => 'Rapat koordinasi',
            'start_date' => today(),
            'end_date' => today(),
            'domain' => 'dalam_daerah',
            'status' => SppdStatus::APPROVED,
        ]);
    }

    public function test_uraian_pengeluaran_riil_disimpan_ucfirst(): void
    {
        $component = Livewire::actingAs($this->kasubag)->test(ActualExpenses::class, ['sppd' => $this->sppd]);

        $component->call('openAdd', (string) $this->staf->id, $this->staf->name)
            ->set('addDescription', '  biaya taksi ')
            ->call('saveAdd')
            ->assertHasNoErrors();
        $this->assertSame('Biaya taksi', DB::table('sppd_actual_expenses')->value('description'));

        $expense = $this->sppd->actualExpenses()->first();
        $component->call('openEdit', $expense->id)
            ->set('editDescription', 'ojek bandara')
            ->call('saveEdit');
        $this->assertSame('Ojek bandara', DB::table('sppd_actual_expenses')->value('description'));

        $component->call('openBulk')
            ->set('bulkDescription', 'parkir')
            ->call('saveBulk')
            ->assertHasNoErrors();
        $this->assertSame('Parkir', DB::table('sppd_actual_expenses')->latest('id')->value('description'));
    }

    public function test_uraian_rincian_biaya_disimpan_ucfirst(): void
    {
        $component = Livewire::actingAs($this->kasubag)->test(CostDetails::class, ['sppd' => $this->sppd]);

        $component->call('openAdd', (string) $this->staf->id, $this->staf->name)
            ->set('addCategory', CostCategory::TRANSPORTASI->value)
            ->set('addDescription', 'tiket pesawat')
            ->set('addUnitCost', '1500000')
            ->call('saveAdd')
            ->assertHasNoErrors();
        $this->assertSame('Tiket pesawat', DB::table('sppd_cost_details')->value('description'));

        $component->call('openBulk')
            ->set('bulkCategory', CostCategory::UANG_HARIAN->value)
            ->set('bulkDescription', 'biaya lumpsum')
            ->set('bulkUnitCost', '380000')
            ->call('saveBulk')
            ->assertHasNoErrors();
        $this->assertSame('Biaya lumpsum', DB::table('sppd_cost_details')->latest('id')->value('description'));
    }

    public function test_uraian_lama_huruf_kecil_tampil_ucfirst(): void
    {
        // Data lama yang tersimpan sebelum aturan ini (langsung ke tabel, tanpa mutator).
        DB::table('sppd_actual_expenses')->insert([
            'sppd_request_id' => $this->sppd->id, 'user_id' => $this->staf->id,
            'description' => 'uang transport lokal', 'amount' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertSame('Uang transport lokal', $this->sppd->actualExpenses()->first()->description);
        Livewire::actingAs($this->kasubag)->test(ActualExpenses::class, ['sppd' => $this->sppd])
            ->assertSee('Uang transport lokal');
    }

    public function test_placeholder_uraian_rincian_biaya_mengikuti_kategori(): void
    {
        $this->assertSame('Contoh: Tiket pesawat', CostCategory::TRANSPORTASI->descriptionPlaceholder());
        $this->assertSame('Contoh: Biaya lumpsum', CostCategory::UANG_HARIAN->descriptionPlaceholder());
        foreach ([CostCategory::AKOMODASI, CostCategory::UANG_REPRESENTASI, CostCategory::LAINNYA] as $category) {
            $this->assertSame('Tulis penjelasan atau keterangan lainnya', $category->descriptionPlaceholder());
        }

        Livewire::actingAs($this->kasubag)->test(CostDetails::class, ['sppd' => $this->sppd])
            ->assertViewHas('descriptionPlaceholders', fn ($map) => $map['transportasi'] === 'Contoh: Tiket pesawat'
                && $map['uang_harian'] === 'Contoh: Biaya lumpsum')
            ->assertSeeHtml('descriptionPlaceholders[$wire.addCategory]');
    }
}
