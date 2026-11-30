<?php

namespace Tests\Feature;

use App\Enums\DepartmentType;
use App\Enums\PositionScope;
use App\Enums\SppdStatus;
use App\Livewire\Sppd\FinanceSigners;
use App\Livewire\Sppd\SppdCreate;
use App\Livewire\Sppd\SppdCreateDetails;
use App\Livewire\Sppd\SppdIndex;
use App\Livewire\Sppd\SppdShow;
use App\Models\Budget;
use App\Models\CrossOpdAssignment;
use App\Models\Department;
use App\Models\HostedUser;
use App\Models\Position;
use App\Models\SppdCategory;
use App\Models\SppdRequest;
use App\Models\User;
use App\Services\SppdFinanceOfficials;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\SppdWorkflowSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use LogicException;
use Tests\TestCase;

/**
 * Pelaksana & pengikut dari luar unit kerja/OPD (permintaan user 2026-11-27): OPD pembuat memilih
 * pegawai OPD lain lewat tab "Luar unit kerja / OPD". SPPD-nya memakai anggaran, kop surat, dan alur
 * persetujuan unit pembuat, hanya tampil di unit pembuat, dan data pegawai di OPD asalnya tidak berubah.
 * Contoh utamanya Kadis yang perjalanannya dibiayai Setda, tanpa akun kedua di Bagian Umum.
 */
class PelaksanaLuarOpdTest extends TestCase
{
    use RefreshDatabase;

    private Department $setda;
    private Department $bagianUmum;
    private Department $dinsos;
    private User $sekda;
    private User $walikota;
    private User $asisten;
    private User $kabagUmum;
    private User $kabagProtokol;
    private User $stafUmum;
    private User $adminUmum;
    private User $kadis;
    private User $stafDinsos;
    private User $adminDinsos;
    private User $anggotaDprd;
    private Budget $dpaUmum;
    private Budget $dpaDinsos;
    private SppdCategory $kategori;

    protected function setUp(): void
    {
        parent::setUp();

        // Daftar SPPD memakai YEAR() MySQL; padanannya untuk SQLite.
        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::connection()->getPdo()->sqliteCreateFunction('YEAR', fn ($date) => $date ? (int) substr($date, 0, 4) : null, 1);
        }

        $this->seed(RoleAndPermissionSeeder::class);
        $this->seed(SppdWorkflowSeeder::class);
        $this->withoutVite();

        $this->setda = Department::create(['name' => 'Sekretariat Daerah', 'type' => DepartmentType::SETDA, 'level' => 1, 'letterhead' => 'kop-surat/setda.png']);
        $asistenUmum = Department::create(['name' => 'Asisten Administrasi Umum', 'type' => DepartmentType::ASISTEN, 'level' => 2, 'parent_id' => $this->setda->id]);
        $this->bagianUmum = Department::create(['name' => 'Bagian Umum', 'type' => DepartmentType::BAGIAN, 'level' => 3, 'parent_id' => $asistenUmum->id]);
        $bagianProtokol = Department::create(['name' => 'Bagian Protokol', 'type' => DepartmentType::BAGIAN, 'level' => 3, 'parent_id' => $asistenUmum->id]);
        $this->dinsos = Department::create(['name' => 'Dinas Sosial', 'type' => DepartmentType::OPD, 'level' => 1, 'letterhead' => 'kop-surat/dinsos.png']);
        $dprd = Department::create(['name' => 'Sekretariat DPRD', 'type' => DepartmentType::DPRD, 'level' => 1]);

        $kepalaDinas = Position::create(['name' => 'Kepala Dinas Sosial', 'default_role' => 'kepala_opd', 'uniqueness_scope' => PositionScope::DEPARTMENT->value, 'level' => 20]);

        $this->sekda = $this->user('sekda', $this->setda, 'Sekda Kota');
        $this->walikota = $this->user('walikota', $this->setda, 'Wali Kota');
        $this->asisten = $this->user('asisten', $asistenUmum, 'Asisten Umum');
        $this->kabagUmum = $this->user('kabid_irban_kabag', $this->bagianUmum, 'Kabag Umum');
        $this->kabagProtokol = $this->user('kabid_irban_kabag', $bagianProtokol, 'Kabag Protokol');
        $this->stafUmum = $this->user('staf', $this->bagianUmum, 'Staf Umum');
        $this->adminUmum = $this->user('admin_opd', $this->bagianUmum, 'Admin Bagian Umum');
        $this->kadis = $this->user('kepala_opd', $this->dinsos, 'Kadis Sosial', ['nip' => '197001012000011001', 'position_id' => $kepalaDinas->id]);
        $this->stafDinsos = $this->user('staf', $this->dinsos, 'Staf Sosial', ['nip' => '199001012020011002']);
        $this->adminDinsos = $this->user('admin_opd', $this->dinsos, 'Admin Sosial');
        $this->anggotaDprd = $this->user('anggota_dprd', $dprd, 'Anggota Sosial');

        $this->dpaUmum = Budget::create(['department_id' => $this->bagianUmum->id, 'description' => 'Perjalanan dinas Bagian Umum', 'year' => now()->year]);
        $this->dpaDinsos = Budget::create(['department_id' => $this->dinsos->id, 'description' => 'Perjalanan dinas Dinsos', 'year' => now()->year]);
        $this->kategori = SppdCategory::create(['name' => 'Koordinasi']);
    }

    private function user(string $role, Department $department, string $name, array $attributes = []): User
    {
        $user = User::factory()->create(['department_id' => $department->id, 'name' => $name, ...$attributes]);
        $user->assignRole($role);

        return $user;
    }

    /** SPPD milik Bagian Umum dengan Kadis Dinsos sebagai pelaksana. */
    private function sppdLuar(SppdStatus $status = SppdStatus::APPROVED): SppdRequest
    {
        return SppdRequest::create([
            'user_id' => $this->kadis->id,
            'creator_id' => $this->adminUmum->id,
            'department_id' => $this->bagianUmum->id,
            'budget_id' => $this->dpaUmum->id,
            'category_id' => $this->kategori->id,
            'purpose' => 'Kunjungan kerja Kadis',
            'start_date' => '2026-12-02',
            'end_date' => '2026-12-03',
            'domain' => 'dalam_daerah',
            'status' => $status,
        ]);
    }

    /** Form Tahap 2 SPPD baru untuk Kadis Dinsos sebagai Admin Bagian Umum, terisi lengkap. */
    private function formLuar(string $domain = 'dalam_daerah')
    {
        return Livewire::actingAs($this->adminUmum)
            ->withQueryParams(['user_id' => $this->kadis->id, 'domain' => $domain])
            ->test(SppdCreateDetails::class)
            ->set('budget_id', $this->dpaUmum->id)
            ->set('category_id', $this->kategori->id)
            ->set('purpose', 'Rapat koordinasi bantuan sosial')
            ->set('start_date', '2026-12-02')
            ->set('end_date', '2026-12-03')
            ->set('destinations.0.address_only', 'Aula Kantor Wali Kota');
    }

    /** @return list<?int> pejabat tiap tahap pratinjau alur Tahap 1 */
    private function approverIds($component): array
    {
        return array_column($component->get('steps'), 'approver_id');
    }

    public function test_tab_luar_unit_kerja_menampilkan_pegawai_opd_lain(): void
    {
        // Akun kedua Sekretaris Dinsos di Bagian Umum (pola lama, NIP sama): akun di Dinsos disembunyikan.
        $sekretaris = $this->user('sekretaris_opd', $this->dinsos, 'Sekretaris Sosial', ['nip' => '198001012005011003']);
        $this->user('sekretaris_opd', $this->bagianUmum, 'Sekretaris Sosial', ['nip' => '198001012005011003']);

        $page = Livewire::actingAs($this->adminUmum)->test(SppdCreate::class)
            ->assertViewHas('canPickExternal', true)
            ->assertViewHas('users', fn ($users) => $users->contains('id', $this->stafUmum->id) && ! $users->contains('id', $this->kadis->id));

        // Tab luar baru mencari setelah 3 huruf.
        $page->call('setPelaksanaTab', 'luar')
            ->assertSet('pelaksanaTab', 'luar')
            ->assertViewHas('needsSearch', true)
            ->assertViewHas('users', fn ($users) => $users->isEmpty())
            ->assertSee('Ketik minimal 3 huruf');

        $page->set('searchUser', 'Sosial')
            ->assertViewHas('users', fn ($users) => $users->contains('id', $this->kadis->id)
                && $users->contains('id', $this->stafDinsos->id)
                && ! $users->contains('id', $this->adminDinsos->id)
                && ! $users->contains('id', $this->anggotaDprd->id)
                && ! $users->contains('id', $sekretaris->id))
            ->assertSee('Dinas Sosial');

        // Pegawai unit sendiri tidak ada di tab luar; NIP juga bisa dicari.
        $page->set('searchUser', 'Staf Umum')->assertViewHas('users', fn ($users) => $users->isEmpty());
        $page->set('searchUser', '199001012020')->assertViewHas('users', fn ($users) => $users->pluck('id')->all() === [$this->stafDinsos->id]);

        // Super Admin tidak punya tab luar: semua pegawai sudah ada di daftarnya.
        $superAdmin = $this->user('super_admin', $this->setda, 'Super Admin');
        Livewire::actingAs($superAdmin)->test(SppdCreate::class)
            ->assertViewHas('canPickExternal', false)
            ->call('setPelaksanaTab', 'luar')
            ->assertSet('pelaksanaTab', 'unit');
    }

    public function test_super_admin_punya_tab_pengikut_tetapi_tidak_tab_pelaksana(): void
    {
        $superAdmin = $this->user('super_admin', $this->setda, 'Super Admin');

        // Pilih pelaksana: tanpa tab, karena daftarnya sudah memuat pegawai semua OPD.
        Livewire::actingAs($superAdmin)->test(SppdCreate::class)
            ->assertViewHas('canPickExternal', false)
            ->assertDontSee('Luar unit kerja / OPD');

        // Pengikut: tab "Instansi pelaksana" (zona data unit pemilik) dan "Luar unit kerja / OPD".
        $form = Livewire::actingAs($superAdmin)
            ->withQueryParams(['user_id' => $this->stafUmum->id, 'domain' => 'dalam_daerah'])
            ->test(SppdCreateDetails::class)
            ->assertSet('department_id', $this->bagianUmum->id)
            ->assertViewHas('canPickExternal', true)
            ->assertSee('Instansi pelaksana')
            ->assertSee('Luar unit kerja / OPD')
            ->assertViewHas('users', fn ($users) => ! $users->contains('id', $this->stafDinsos->id));

        $form->call('setFollowerTab', 'luar')
            ->assertSet('followerTab', 'luar')
            ->assertViewHas('needsSearch', true)
            ->assertSee('di luar instansi pelaksana')
            ->set('searchFollower', 'Sosial')
            ->assertViewHas('users', fn ($users) => $users->contains('id', $this->stafDinsos->id)
                && $users->contains('id', $this->kadis->id)
                && ! $users->contains('id', $this->anggotaDprd->id)
                && ! $users->contains('id', $this->adminDinsos->id))
            ->assertViewHas('origins', fn ($origins) => ($origins[$this->stafDinsos->id] ?? null) === 'Dinas Sosial');

        // Pengikut dari OPD lain tersimpan di SPPD milik unit pelaksana.
        $form->set('followers', [$this->stafDinsos->id])
            ->set('budget_id', $this->dpaUmum->id)
            ->set('category_id', $this->kategori->id)
            ->set('purpose', 'Rapat koordinasi lintas OPD')
            ->set('start_date', '2026-12-02')
            ->set('end_date', '2026-12-03')
            ->set('destinations.0.address_only', 'Aula Kantor Wali Kota')
            ->call('openConfirmModal')
            ->assertHasNoErrors()
            ->call('submit');

        $sppd = SppdRequest::where('user_id', $this->stafUmum->id)->latest('id')->firstOrFail();
        $this->assertSame($this->bagianUmum->id, $sppd->department_id);
        $this->assertSame([$this->stafDinsos->id], $sppd->followers->pluck('user_id')->all());
    }

    public function test_alur_dan_anggaran_pelaksana_luar_mengikuti_unit_pembuat(): void
    {
        // Tahap 1: alur Kepala OPD beranggaran Setda (Kabag Umum → Asisten → Sekda), sama dengan pola akun kedua.
        $tahap1 = Livewire::actingAs($this->adminUmum)->test(SppdCreate::class)
            ->call('setPelaksanaTab', 'luar')
            ->call('selectUser', $this->kadis->id)
            ->assertSet('errorMessage', '')
            ->assertSet('isComplete', true)
            // Keterangannya di samping pilihan asal pelaksana, bukan alert terpisah di bawah field.
            ->assertSee('Pegawai OPD lain. Anggaran, kop surat, dan alur persetujuan mengikuti unit kerja Anda.')
            ->assertDontSee('Pegawai dari luar unit kerja Anda.');
        $this->assertSame([$this->kabagUmum->id, $this->asisten->id, $this->sekda->id], $this->approverIds($tahap1));

        $tahap1->set('domain', 'lddp');
        $this->assertSame([$this->kabagUmum->id, $this->asisten->id, $this->sekda->id, $this->walikota->id], $this->approverIds($tahap1));

        // Kembali dari Tahap 2: tab luar terbuka lagi untuk pelaksana itu.
        Livewire::actingAs($this->adminUmum)->withQueryParams(['user_id' => $this->kadis->getRouteKey(), 'domain' => 'dalam_daerah'])
            ->test(SppdCreate::class)
            ->assertSet('pelaksanaTab', 'luar')
            ->assertSet('isComplete', true);

        // Tahap 2: hanya DPA unit pembuat, lalu diajukan dengan pengikut dari OPD lain.
        $form = $this->formLuar()
            ->assertSet('department_id', $this->bagianUmum->id)
            ->assertViewHas('budgets', fn ($budgets) => $budgets->pluck('id')->all() === [$this->dpaUmum->id])
            ->set('followerTab', 'luar')
            ->set('searchFollower', 'Staf Sos')
            ->assertViewHas('users', fn ($users) => $users->contains('id', $this->stafDinsos->id))
            ->set('followers', [$this->stafDinsos->id])
            ->call('openConfirmModal')
            ->assertHasNoErrors()
            ->assertSet('showConfirmModal', true)
            ->call('submit');

        $sppd = SppdRequest::where('user_id', $this->kadis->id)->latest('id')->firstOrFail();
        $form->assertRedirect(route('sppd.show', $sppd));
        $this->assertSame($this->bagianUmum->id, $sppd->department_id);
        $this->assertSame([$this->stafDinsos->id], $sppd->followers->pluck('user_id')->all());
        $this->assertSame([$this->kabagUmum->id, $this->asisten->id, $this->sekda->id], $sppd->approvals->pluck('approver_id')->all());

        // Data Kadis di OPD asalnya tidak berubah.
        $kadis = $this->kadis->fresh();
        $this->assertSame($this->dinsos->id, $kadis->department_id);
        $this->assertNull($kadis->atasan_id);
        $this->assertTrue($kadis->hasRole('kepala_opd'));
    }

    public function test_pilihan_tahap_alur_pelaksana_luar_disimpan_per_unit_pembuat(): void
    {
        // Admin di unit induk Setda: Kabag belum pasti (Kabag Umum atau Kabag Protokol), jadi dipilih.
        $adminSetda = $this->user('admin_opd', $this->setda, 'Admin Setda');
        $page = Livewire::actingAs($adminSetda)->test(SppdCreate::class)
            ->call('setPelaksanaTab', 'luar')
            ->set('searchUser', 'Kadis')
            ->call('selectUser', $this->kadis->id)
            ->assertSet('isComplete', false)
            ->assertSet('steps.0.status', 'choose');

        $page->call('chooseStep', 'kabid_irban_kabag')
            ->assertSet('showSupervisorModal', true)
            ->call('pickSupervisor', $this->kabagUmum->id)
            ->call('saveSupervisor')
            ->assertSet('isComplete', true);
        $this->assertSame([$this->kabagUmum->id, $this->asisten->id, $this->sekda->id], $this->approverIds($page));

        // Pilihan disimpan per pegawai per unit pembuat, bukan sebagai atasan Kadis di Dinsos.
        $this->assertSame($this->kabagUmum->id, CrossOpdAssignment::where('user_id', $this->kadis->id)->where('department_id', $this->setda->id)->value('atasan_id'));
        $this->assertNull($this->kadis->fresh()->atasan_id);

        // Penempatan virtual tidak pernah disimpan ke tabel pegawai.
        try {
            HostedUser::place($this->kadis, $this->setda)->save();
            $this->fail('HostedUser tidak boleh disimpan.');
        } catch (LogicException) {
            $this->assertSame($this->dinsos->id, $this->kadis->fresh()->department_id);
        }
    }

    public function test_dpa_dan_pengikut_divalidasi_di_server(): void
    {
        // DPA OPD asal pelaksana tidak bisa dibebani.
        $this->formLuar()->set('budget_id', $this->dpaDinsos->id)
            ->call('openConfirmModal')
            ->assertHasErrors(['budget_id'])
            ->assertSet('showConfirmModal', false);

        // Akun administratif, anggota DPRD (pelaksana bukan DPRD), dan pegawai nonaktif bukan pengikut.
        $nonaktif = $this->user('staf', $this->dinsos, 'Pensiunan Sosial', ['is_active' => false]);
        foreach ([$this->adminDinsos, $this->anggotaDprd, $nonaktif] as $bukanPengikut) {
            $this->formLuar()->set('followers', [$bukanPengikut->id])
                ->call('openConfirmModal')
                ->assertHasErrors(['followers'])
                ->assertSet('showConfirmModal', false);
        }

        // Pengikut dari unit sendiri dan dari OPD lain boleh.
        $this->formLuar()->set('followers', [$this->stafUmum->id, $this->stafDinsos->id])
            ->call('openConfirmModal')
            ->assertHasNoErrors()
            ->assertSet('showConfirmModal', true);
    }

    public function test_daftar_dan_akses_hanya_untuk_unit_pembuat(): void
    {
        $sppd = $this->sppdLuar();

        $purposes = fn (User $user) => Livewire::actingAs($user)->test(SppdIndex::class)
            ->viewData('sppds')->getCollection()->pluck('purpose')->all();
        $this->assertContains('Kunjungan kerja Kadis', $purposes($this->adminUmum));
        $this->assertNotContains('Kunjungan kerja Kadis', $purposes($this->adminDinsos));
        Livewire::actingAs($this->adminUmum)->test(SppdIndex::class)->assertSee('Pelaksana luar unit kerja');

        // Menu Selanjutnya & dokumen: unit pembuat boleh, OPD asal pelaksana tidak.
        $this->actingAs($this->adminUmum)->get(route('sppd.manage-sppd', $sppd))->assertOk();
        $this->actingAs($this->adminDinsos)->get(route('sppd.manage-sppd', $sppd))->assertForbidden();
    }

    public function test_detail_menandai_pegawai_dari_luar_unit_kerja(): void
    {
        $sppd = $this->sppdLuar();
        $sppd->followers()->create(['user_id' => $this->stafDinsos->id]);
        $sppd->followers()->create(['user_id' => $this->stafUmum->id]);

        // Pelaksana & pengikut dari Dinsos ditandai beserta asalnya; pengikut Bagian Umum tidak.
        $this->assertTrue($sppd->isOutsideOwner($this->kadis));
        $this->assertTrue($sppd->isOutsideOwner($this->stafDinsos));
        $this->assertFalse($sppd->isOutsideOwner($this->stafUmum));

        $page = Livewire::actingAs($this->adminUmum)->test(SppdShow::class, ['sppd' => $sppd]);
        $html = $page->html();
        $this->assertSame(2, substr_count($html, 'Luar unit kerja · Dinas Sosial'));

        // Dokumen SPT & SPPD di modal Dokumen dibuka di penampil PDF (data-pdf), berjudul jelas.
        $page->assertSeeHtml('data-pdf data-caption="SPT"')
            ->assertSeeHtml('data-pdf data-caption="SPPD Kadis Sosial"')
            ->assertSeeHtml('data-pdf data-caption="SPPD Staf Sosial"');

        // Halaman publik (verifikasi QR) memberi keterangan yang sama.
        $public = $this->get($sppd->publicUrl())->assertOk();
        $this->assertSame(2, substr_count($public->getContent(), 'Luar unit kerja · Dinas Sosial'));

        // SPPD internal tidak ditandai.
        $internal = SppdRequest::create([
            'user_id' => $this->stafUmum->id, 'creator_id' => $this->adminUmum->id, 'budget_id' => $this->dpaUmum->id,
            'category_id' => $this->kategori->id, 'purpose' => 'Rapat internal', 'start_date' => '2026-12-09',
            'end_date' => '2026-12-09', 'domain' => 'dalam_daerah', 'status' => SppdStatus::APPROVED,
        ]);
        Livewire::actingAs($this->adminUmum)->test(SppdShow::class, ['sppd' => $internal])->assertDontSee('Luar unit kerja');
    }

    public function test_tombol_cetak_membuka_penampil_pdf(): void
    {
        $sppd = $this->sppdLuar();

        // Halaman penuh memuat penampil PDF global; tombol Cetak per orang ditandai data-pdf + judul.
        $this->actingAs($this->adminUmum)->get(route('sppd.manage-sppd', $sppd))
            ->assertOk()
            ->assertSee('pdfViewer()', false)
            ->assertSee('Buka di tab baru')
            ->assertSee('data-pdf', false)
            ->assertSee('data-caption="SPPD Kadis Sosial"', false);
    }

    public function test_dokumen_memakai_kop_unit_pembuat(): void
    {
        $sppd = $this->sppdLuar();
        $sppd->followers()->create(['user_id' => $this->stafUmum->id]);

        // SPT & SPPD pelaksana luar: kop Setda (diwarisi Bagian Umum), bukan kop Dinsos.
        $this->assertSame('kop-surat/setda.png', $sppd->ownerDepartment()->getInheritedLetterhead());
        $this->assertSame($this->bagianUmum->id, $sppd->documentDepartmentFor($this->kadis)->id);
        // Pegawai unit pembuat tetap memakai unit kerjanya sendiri.
        $this->assertSame($this->bagianUmum->id, $sppd->documentDepartmentFor($this->stafUmum)->id);
        $this->assertSame('Sekretariat Daerah', $sppd->instansiName());
    }

    public function test_pejabat_keuangan_pelaksana_luar_diingat_per_unit_pembuat(): void
    {
        $sppd = $this->sppdLuar();
        $pptkUmum = $this->user('staf', $this->bagianUmum, 'PPTK Umum');

        // Calon dari instansi unit pembuat (Setda), bukan dari Dinsos.
        Livewire::actingAs($this->adminUmum)->test(FinanceSigners::class, ['sppd' => $sppd])
            ->call('openFinance', 'pptk')->call('pickFinance', $this->stafDinsos->id)->call('saveFinance')
            ->assertHasErrors(['financeChoiceId']);

        Livewire::actingAs($this->adminUmum)->test(FinanceSigners::class, ['sppd' => $sppd])
            ->call('openFinance', 'pptk')->call('pickFinance', $pptkUmum->id)->call('saveFinance')
            ->assertHasNoErrors();

        $this->assertSame($pptkUmum->id, $sppd->fresh()->pptk_id);
        $this->assertNull($this->kadis->fresh()->pptk_id);
        $this->assertSame($pptkUmum->id, CrossOpdAssignment::where('user_id', $this->kadis->id)->where('department_id', $this->bagianUmum->id)->value('pptk_id'));

        // SPPD berikutnya dari Bagian Umum mencatat pilihan itu; pilihan di OPD asal tidak ikut.
        $finance = app(SppdFinanceOfficials::class);
        $this->assertSame($pptkUmum->id, $finance->attributesFor(HostedUser::place($this->kadis, $this->bagianUmum))['pptk_id'] ?? null);
        $this->assertArrayNotHasKey('pptk_id', $finance->attributesFor($this->kadis->fresh()));
    }
}
