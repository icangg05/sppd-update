<?php

namespace Tests\Feature;

use App\Enums\DepartmentType;
use App\Livewire\UserTripHistory;
use App\Models\Budget;
use App\Models\Department;
use App\Models\SppdCategory;
use App\Models\SppdRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Kartu Riwayat Perjalanan Dinas di Detail Pegawai: pencarian & pagination lewat Livewire,
 * dengan parameter URL lama (search_trip, page_pelaksana, page_pengikut).
 */
class UserTripHistoryTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    private User $pegawai;

    private Department $department;

    private Budget $budget;

    private SppdCategory $category;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['staf' => 'Staf', 'super_admin' => 'Super Admin', 'admin_opd' => 'Admin OPD'] as $name => $label) {
            Role::firstOrCreate(['name' => $name, 'guard_name' => 'web'], ['label' => $label]);
        }
        $this->superAdmin = User::factory()->create();
        $this->superAdmin->assignRole('super_admin');

        $this->department = Department::create(['name' => 'Dinas Kesehatan', 'type' => DepartmentType::OPD, 'level' => 1]);
        $this->pegawai = User::factory()->create(['department_id' => $this->department->id]);
        $this->pegawai->assignRole('staf');

        $this->budget = new Budget(['department_id' => $this->department->id, 'description' => 'Perjalanan dinas', 'year' => now()->year]);
        $this->budget->save();
        $this->category = SppdCategory::create(['name' => 'Koordinasi']);
    }

    public function test_halaman_detail_pegawai_memuat_komponen_riwayat(): void
    {
        $this->makeSppd($this->pegawai, 'Rapat koordinasi gizi');

        $this->actingAs($this->superAdmin)
            ->get(route('master.users.show', $this->pegawai))
            ->assertOk()
            ->assertSeeLivewire(UserTripHistory::class)
            ->assertSee('Rapat koordinasi gizi');
    }

    public function test_pagination_pelaksana_tanpa_muat_ulang_halaman(): void
    {
        // 6 SPPD, 5 per halaman: yang paling awal (start_date terkecil) ada di halaman 2.
        foreach (range(1, 6) as $i) {
            $this->makeSppd($this->pegawai, "Perjalanan ke-{$i}", today()->subDays(10 - $i));
        }

        Livewire::actingAs($this->superAdmin)
            ->test(UserTripHistory::class, ['userId' => $this->pegawai->id])
            ->assertSee('Perjalanan ke-6')
            ->assertDontSee('Perjalanan ke-1')
            ->call('nextPage', 'page_pelaksana')
            ->assertSee('Perjalanan ke-1')
            ->assertDontSee('Perjalanan ke-6')
            ->assertSet('paginators.page_pelaksana', 2);
    }

    public function test_pagination_pengikut_terpisah_dari_pelaksana(): void
    {
        $lain = User::factory()->create(['department_id' => $this->department->id]);
        foreach (range(1, 6) as $i) {
            $this->makeSppd($lain, "Ikut perjalanan ke-{$i}", today()->subDays(10 - $i))
                ->followers()->create(['user_id' => $this->pegawai->id]);
        }

        Livewire::actingAs($this->superAdmin)
            ->test(UserTripHistory::class, ['userId' => $this->pegawai->id])
            ->assertSee('Sebagai Pengikut (6)')
            ->call('nextPage', 'page_pengikut')
            ->assertSee('Ikut perjalanan ke-1')
            ->assertSet('paginators.page_pengikut', 2)
            ->assertSet('paginators.page_pelaksana', 1);
    }

    public function test_pencarian_menyaring_dan_kembali_ke_halaman_pertama(): void
    {
        foreach (range(1, 6) as $i) {
            $this->makeSppd($this->pegawai, "Perjalanan ke-{$i}", today()->subDays(10 - $i));
        }
        $this->makeSppd($this->pegawai, 'Bimtek keuangan daerah', today()->subDays(30));

        Livewire::actingAs($this->superAdmin)
            ->test(UserTripHistory::class, ['userId' => $this->pegawai->id])
            ->call('nextPage', 'page_pelaksana')
            ->set('search', 'bimtek')
            ->assertSet('paginators.page_pelaksana', 1)
            ->assertSee('Bimtek keuangan daerah')
            ->assertDontSee('Perjalanan ke-6')
            ->assertSee('Sebagai Pelaksana Utama (1)');
    }

    public function test_parameter_url_lama_tetap_terbaca(): void
    {
        foreach (range(1, 6) as $i) {
            $this->makeSppd($this->pegawai, "Perjalanan ke-{$i}", today()->subDays(10 - $i));
        }

        Livewire::withQueryParams(['page_pelaksana' => 2])
            ->actingAs($this->superAdmin)
            ->test(UserTripHistory::class, ['userId' => $this->pegawai->id])
            ->assertSee('Perjalanan ke-1')
            ->assertDontSee('Perjalanan ke-6');

        Livewire::withQueryParams(['search_trip' => 'ke-3'])
            ->actingAs($this->superAdmin)
            ->test(UserTripHistory::class, ['userId' => $this->pegawai->id])
            ->assertSet('search', 'ke-3')
            ->assertSee('Perjalanan ke-3')
            ->assertDontSee('Perjalanan ke-4');
    }

    public function test_role_lain_ditolak(): void
    {
        Livewire::actingAs($this->pegawai)
            ->test(UserTripHistory::class, ['userId' => $this->pegawai->id])
            ->assertForbidden();
    }

    private function makeSppd(User $pelaksana, string $purpose, $start = null): SppdRequest
    {
        $start ??= today()->next('Monday');

        return SppdRequest::create([
            'user_id' => $pelaksana->id,
            'creator_id' => $pelaksana->id,
            'budget_id' => $this->budget->id,
            'category_id' => $this->category->id,
            'purpose' => $purpose,
            'start_date' => $start,
            'end_date' => $start->copy()->addDays(1),
            'domain' => 'lddp',
        ]);
    }
}
