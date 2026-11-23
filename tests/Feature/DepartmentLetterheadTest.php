<?php

namespace Tests\Feature;

use App\Enums\DepartmentType;
use App\Livewire\DepartmentForm;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Unggah kop surat di form instansi. Server produksi berada di belakang Cloudflare yang
 * meng-cache gambar berjam-jam, jadi setiap unggahan wajib mendapat nama (URL) baru.
 */
class DepartmentLetterheadTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web'], ['label' => 'Super Admin']);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('super_admin');
    }

    private function dept(DepartmentType $type = DepartmentType::OPD): Department
    {
        return Department::create(['name' => 'Dinas Kominfo', 'type' => $type, 'level' => 1, 'can_view_children_data' => true]);
    }

    private function upload(Department $dept, string $property, UploadedFile $file): string
    {
        Livewire::actingAs($this->admin)
            ->test(DepartmentForm::class, ['department' => $dept])
            ->set($property, $file)
            ->call('save')
            ->assertHasNoErrors();

        return $dept->fresh()->{$property};
    }

    public function test_setiap_unggahan_kop_mendapat_nama_baru_dan_berkas_lama_dihapus(): void
    {
        $dept = $this->dept();

        $first = $this->upload($dept, 'letterhead', UploadedFile::fake()->image('kop.png', 1000, 200));
        $this->assertMatchesRegularExpression("#^kop-surat/{$dept->id}_primary_\d{6}\.png$#", $first);
        Storage::disk('public')->assertExists($first);

        $second = $this->upload($dept, 'letterhead', UploadedFile::fake()->image('kop.png', 1000, 200));
        $this->assertNotSame($first, $second);
        Storage::disk('public')->assertExists($second);
        Storage::disk('public')->assertMissing($first);
    }

    public function test_kop_kedua_dprd_juga_bernama_unik(): void
    {
        $dept = $this->dept(DepartmentType::DPRD);
        Storage::disk('public')->put('kop-surat/lama.png', 'x');
        $dept->update(['letterhead_second' => 'kop-surat/lama.png']);

        $path = $this->upload($dept, 'letterhead_second', UploadedFile::fake()->image('spt.jpg', 1000, 200));

        $this->assertMatchesRegularExpression("#^kop-surat/{$dept->id}_secondary_\d{6}\.jpg$#", $path);
        Storage::disk('public')->assertMissing('kop-surat/lama.png');
    }

    public function test_berkas_bukan_gambar_langsung_ditolak_saat_diunggah(): void
    {
        $dept = $this->dept();

        Livewire::actingAs($this->admin)
            ->test(DepartmentForm::class, ['department' => $dept])
            ->set('letterhead', UploadedFile::fake()->create('kop.pdf', 10, 'application/pdf'))
            ->assertHasErrors(['letterhead' => 'image']);
    }

    public function test_pratinjau_kop_baru_tampil_sebelum_disimpan(): void
    {
        $dept = $this->dept();

        Livewire::actingAs($this->admin)
            ->test(DepartmentForm::class, ['department' => $dept])
            ->set('letterhead', UploadedFile::fake()->image('kop.png', 1000, 200))
            ->assertSee('Kop Baru (belum disimpan)')
            ->set('letterhead', null)
            ->assertDontSee('Kop Baru (belum disimpan)');
    }
}
