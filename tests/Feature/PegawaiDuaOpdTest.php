<?php

namespace Tests\Feature;

use App\Enums\DepartmentType;
use App\Enums\SppdStatus;
use App\Livewire\Sppd\SppdCreate;
use App\Livewire\Sppd\SppdCreateDetails;
use App\Livewire\Sppd\SppdIndex;
use App\Models\Budget;
use App\Models\Department;
use App\Models\SppdCategory;
use App\Models\SppdRequest;
use App\Models\User;
use App\Rules\UniqueIdentityInInstansi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Pegawai yang bertugas di dua OPD: satu akun per OPD, dikenali dari NIP yang sama.
 * SPPD baru boleh dibuat walau masih ada SPPD lain, juga yang tanggalnya beririsan
 * (bentrok tanggal tidak ditolak di instansi mana pun, sejak 2026-11-30). SPPD lain
 * pegawai, di OPD mana pun, tetap ditampilkan sebagai keterangan dan diwarnai di kalender.
 */
class PegawaiDuaOpdTest extends TestCase
{
    use RefreshDatabase;

    private const NIP = '198001012005011001';

    private Department $opdA;
    private Department $opdB;
    private User $akunA;
    private User $akunB;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web'], ['label' => 'Super Admin']);
        $this->grantDefaultPermissions();

        $this->opdA = $this->dept('Dinas Sosial', DepartmentType::OPD);
        $this->opdB = $this->dept('Dinas Pendidikan', DepartmentType::OPD);
        $this->akunA = User::factory()->create(['department_id' => $this->opdA->id, 'nip' => self::NIP, 'name' => 'Pegawai Rangkap']);
        $this->akunB = User::factory()->create(['department_id' => $this->opdB->id, 'nip' => self::NIP, 'name' => 'Pegawai Rangkap']);
    }

    private function dept(string $name, DepartmentType $type, ?Department $parent = null): Department
    {
        return Department::create(['name' => $name, 'type' => $type, 'level' => 1, 'parent_id' => $parent?->id]);
    }

    /** Tanggal relatif terhadap hari ini: negatif = sudah lewat. */
    private function hari(int $selisih): string
    {
        return today()->addDays($selisih)->format('Y-m-d');
    }

    private function sppd(User $pelaksana, int $mulai, int $selesai, SppdStatus $status = SppdStatus::IN_PROGRESS, string $domain = 'dalam_daerah'): SppdRequest
    {
        $budget = new Budget(['department_id' => $pelaksana->department_id, 'description' => 'Perjalanan dinas', 'year' => now()->year]);
        $budget->save();

        return SppdRequest::create([
            'user_id' => $pelaksana->id,
            'creator_id' => $pelaksana->id,
            'budget_id' => $budget->id,
            'category_id' => SppdCategory::create(['name' => 'Koordinasi'])->id,
            'purpose' => 'Rapat koordinasi',
            'start_date' => $this->hari($mulai),
            'end_date' => $this->hari($selesai),
            'domain' => $domain,
            'status' => $status,
        ]);
    }

    private function nipDiterima(string $nip, Department $unit): bool
    {
        return Validator::make(['nip' => $nip], ['nip' => [new UniqueIdentityInInstansi('nip', 'NIP', $unit->id)]])->passes();
    }

    /** SPPD yang beririsan dengan perjalanan hari ke-$mulai s/d ke-$selesai dari sekarang. */
    private function bentrok(User $user, int $mulai, int $selesai, ?int $exceptId = null): ?SppdRequest
    {
        return SppdRequest::clashingForUsers(collect([$user]), $this->hari($mulai), $this->hari($selesai), $exceptId)[$user->id] ?? null;
    }

    private function masukSuperAdmin(): void
    {
        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');
        $this->actingAs($superAdmin);
    }

    /** Buka form Edit Perbaikan SPPD sebagai Super Admin. */
    private function formSppd(SppdRequest $sppd)
    {
        $this->masukSuperAdmin();

        return Livewire::withQueryParams(['sppd_id' => $sppd->id])->test(SppdCreateDetails::class);
    }

    public function test_nip_sama_boleh_di_opd_lain(): void
    {
        $this->assertTrue($this->nipDiterima(self::NIP, $this->dept('Dinas Perhubungan', DepartmentType::OPD)));
    }

    public function test_nip_sama_boleh_di_dinas_kesehatan_dan_puskesmas(): void
    {
        $dinkes = $this->dept('Dinas Kesehatan', DepartmentType::DINKES);
        $puskesmas = $this->dept('Puskesmas Poasia', DepartmentType::PUSKESMAS, $dinkes);
        User::factory()->create(['department_id' => $dinkes->id, 'nip' => '197001012000011002']);

        $this->assertTrue($this->nipDiterima('197001012000011002', $puskesmas));
    }

    public function test_nip_sama_ditolak_di_dalam_satu_instansi(): void
    {
        $bidang = $this->dept('Bidang Rehabilitasi', DepartmentType::BAGIAN, $this->opdA);

        $this->assertFalse($this->nipDiterima(self::NIP, $this->opdA));
        $this->assertFalse($this->nipDiterima(self::NIP, $bidang));
    }

    public function test_nip_dikirim_ke_database_sebagai_teks(): void
    {
        DB::enableQueryLog();

        $this->bentrok($this->akunB, 0, 1);

        $query = collect(DB::getQueryLog())->first(fn (array $q) => str_contains($q['query'], '"nip" in'));
        $this->assertSame([self::NIP], $query['bindings']);
    }

    public function test_sppd_dalam_proses_di_opd_lain_bentrok_untuk_orang_yang_sama(): void
    {
        $sppd = $this->sppd($this->akunA, 30, 32);

        $this->assertTrue($sppd->is($this->bentrok($this->akunB, 31, 35)));
        $this->assertNull($this->bentrok($this->akunB, 31, 35, $sppd->id));
    }

    public function test_sppd_aktif_tidak_menghalangi_tanggal_yang_tidak_beririsan(): void
    {
        $this->sppd($this->akunA, 30, 32);

        $this->assertNull($this->bentrok($this->akunB, 33, 35));
        $this->assertNull($this->bentrok($this->akunB, 25, 29));
        // Hari kembali sama dengan hari berangkat perjalanan lain tetap bentrok.
        $this->assertNotNull($this->bentrok($this->akunB, 32, 34));
        $this->assertNotNull($this->bentrok($this->akunB, 28, 30));
    }

    public function test_sppd_disetujui_dan_selesai_tetap_bentrok_yang_ditolak_tidak(): void
    {
        $this->sppd($this->akunA, -3, 0, SppdStatus::APPROVED);
        $this->sppd($this->akunA, -10, -8, SppdStatus::COMPLETED);
        $this->sppd($this->akunA, 5, 6, SppdStatus::REJECTED);

        $this->assertNotNull($this->bentrok($this->akunB, 0, 1));
        $this->assertNotNull($this->bentrok($this->akunB, -9, -9));
        $this->assertNull($this->bentrok($this->akunB, 5, 6));
    }

    public function test_bentrok_yang_dilaporkan_adalah_yang_berangkat_paling_awal(): void
    {
        $this->sppd($this->akunB, 33, 34);
        $awal = $this->sppd($this->akunA, 30, 31, SppdStatus::APPROVED);

        $this->assertTrue($awal->is($this->bentrok($this->akunB, 30, 40)));
    }

    public function test_akun_lain_sebagai_pengikut_ikut_bentrok(): void
    {
        $rekan = User::factory()->create(['department_id' => $this->opdA->id]);
        $sppd = $this->sppd($rekan, 30, 32);
        $sppd->followers()->create(['user_id' => $this->akunA->id]);

        $this->assertTrue($sppd->is($this->bentrok($this->akunB, 30, 30)));
    }

    public function test_pengikut_di_opd_sendiri_juga_bentrok(): void
    {
        $rekan = User::factory()->create(['department_id' => $this->opdA->id]);
        $tunggal = User::factory()->create(['department_id' => $this->opdA->id, 'nip' => null]);
        $sppd = $this->sppd($rekan, 30, 32);
        $sppd->followers()->create(['user_id' => $tunggal->id]);

        $this->assertTrue($sppd->is($this->bentrok($tunggal, 31, 31)));
    }

    public function test_nik_sama_tanpa_nip_sama_bukan_orang_yang_sama(): void
    {
        [$satu, $dua] = User::factory()->count(2)->create(['department_id' => $this->opdA->id, 'nip' => null, 'nik' => '7471040607780032'])->all();
        $this->sppd($satu, 30, 32);

        $this->assertNull($this->bentrok($dua, 30, 32));
    }

    public function test_sppd_aktif_di_semua_opd_terdaftar_urut_tanggal(): void
    {
        $kedua = $this->sppd($this->akunB, 40, 41, SppdStatus::APPROVED);
        $pertama = $this->sppd($this->akunA, 30, 32, SppdStatus::APPROVED);
        // Hari kembali = hari ini: belum selesai, tetap aktif.
        $berjalan = $this->sppd($this->akunA, -3, 0, SppdStatus::APPROVED);
        // Tidak aktif: sudah lewat, masih dalam proses, selesai, atau ditolak.
        $this->sppd($this->akunA, -5, -1, SppdStatus::APPROVED);
        $this->sppd($this->akunA, 50, 51);
        $this->sppd($this->akunA, 60, 61, SppdStatus::COMPLETED);
        $this->sppd($this->akunA, 70, 71, SppdStatus::REJECTED);

        $aktif = SppdRequest::activeForUsers(collect([$this->akunB]))[$this->akunB->id];

        $this->assertSame([$berjalan->id, $pertama->id, $kedua->id], $aktif->pluck('id')->all());
    }

    public function test_memilih_nama_menampilkan_sppd_disetujui_tanpa_menghalangi(): void
    {
        $sppd = $this->sppd($this->akunA, 30, 32, SppdStatus::APPROVED);
        // Yang masih dalam proses tidak ditampilkan.
        $proses = $this->sppd($this->akunA, 40, 42);
        $this->masukSuperAdmin();

        Livewire::test(SppdCreate::class)
            ->call('selectUser', $this->akunB->id)
            ->assertSee('Pegawai Rangkap memiliki 1 SPPD disetujui')
            ->assertSee($sppd->periodLabel())
            ->assertDontSee($proses->periodLabel())
            ->assertDontSee('Belum dapat membuat SPPD')
            ->assertDontSee('Pegawai sedang bertugas');
    }

    public function test_inspektorat_juga_menampilkan_sppd_aktif_di_tahap_1(): void
    {
        $inspektorat = $this->dept('Inspektorat', DepartmentType::OPD);
        $auditor = User::factory()->create(['department_id' => $inspektorat->id, 'name' => 'Auditor']);
        $sppd = $this->sppd($auditor, 30, 32, SppdStatus::APPROVED);
        $this->masukSuperAdmin();

        Livewire::test(SppdCreate::class)
            ->call('selectUser', $auditor->id)
            ->assertViewHas('activeTrips', fn ($trips) => $trips->pluck('id')->all() === [$sppd->id])
            ->assertSee('Auditor memiliki 1 SPPD disetujui')
            ->assertSee($sppd->periodLabel());
    }

    public function test_label_periode(): void
    {
        $sppd = new SppdRequest(['start_date' => '2026-11-12', 'end_date' => '2026-11-15']);
        $this->assertSame('12–15 November 2026', $sppd->periodLabel());

        $sppd->fill(['start_date' => '2026-11-28', 'end_date' => '2026-12-02']);
        $this->assertSame('28 Nov – 02 Des 2026', $sppd->periodLabel(true));

        $sppd->fill(['start_date' => '2026-12-30', 'end_date' => '2027-01-02']);
        $this->assertSame('30 Desember 2026 – 02 Januari 2027', $sppd->periodLabel());

        $sppd->fill(['start_date' => '2026-11-12', 'end_date' => '2026-11-12']);
        $this->assertSame('12 November 2026', $sppd->periodLabel());
    }

    public function test_sppd_lanjutan_tidak_ditolak_walau_masih_ada_sppd_aktif(): void
    {
        $selesai = $this->sppd($this->akunB, -5, -2, SppdStatus::APPROVED);
        $this->sppd($this->akunA, 30, 32);
        $this->masukSuperAdmin();

        $daftar = new SppdIndex;
        $daftar->startSppdLanjutan($selesai->id);

        $this->assertNull($daftar->errorMessage);
    }

    public function test_calon_pengikut_dengan_sppd_beririsan_tetap_bisa_dipilih(): void
    {
        $lain = $this->sppd($this->akunA, 30, 32, SppdStatus::APPROVED);
        $pelaksana = User::factory()->create(['department_id' => $this->opdB->id]);
        $sppd = $this->sppd($pelaksana, 40, 41);

        // Tanggal tidak beririsan: SPPD di OPD lain tampil sebagai keterangan biasa.
        $form = $this->formSppd($sppd)
            ->assertSeeInOrder(['SPPD lain:', $lain->periodLabel(true)])
            ->assertDontSee('(beririsan)')
            ->assertViewHas('overlapTripIds', []);

        // Tanggal beririsan: hanya ditandai kuning, tanpa kunci atau label "Bentrok".
        $form->set('start_date', $this->hari(31))
            ->set('end_date', $this->hari(33))
            ->assertSee([$lain->periodLabel(true), '(beririsan)'])
            ->assertDontSee('Bentrok')
            ->assertViewHas('overlapTripIds', [$lain->id])
            ->set('followers', [$this->akunB->id])
            ->assertSet('followers', [$this->akunB->id]);
    }

    public function test_pengajuan_lolos_walau_tanggal_bentrok_dengan_sppd_di_opd_lain(): void
    {
        $this->sppd($this->akunA, 30, 32);
        $sppdB = $this->sppd($this->akunB, 40, 41);

        $this->formSppd($sppdB)
            ->set('start_date', $this->hari(31))
            ->set('end_date', $this->hari(33))
            ->call('submit')
            ->assertHasNoErrors()
            ->assertNotDispatched('toast', type: 'error');

        $this->assertSame($this->hari(31), $sppdB->fresh()->start_date->format('Y-m-d'));
    }

    public function test_pengajuan_lolos_walau_pengikut_bentrok_di_opd_lain(): void
    {
        $this->sppd($this->akunA, 30, 32);
        $pelaksana = User::factory()->create(['department_id' => $this->opdB->id]);
        $sppd = $this->sppd($pelaksana, 40, 41);

        $this->formSppd($sppd)
            ->set('followers', [$this->akunB->id])
            ->set('start_date', $this->hari(32))
            ->set('end_date', $this->hari(32))
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertSame($this->hari(32), $sppd->fresh()->start_date->format('Y-m-d'));
        $this->assertSame(1, $sppd->followers()->count());
    }

    public function test_pengajuan_lolos_walau_masih_ada_sppd_aktif_yang_tidak_bentrok(): void
    {
        $this->sppd($this->akunA, 30, 32);
        $sppdB = $this->sppd($this->akunB, 40, 41);
        // Pengikut pada SPPD yang sedang diperbaiki tetap ikut, dan pegawai dengan SPPD aktif
        // di tanggal lain tetap bisa ikut.
        $pengikut = User::factory()->create(['department_id' => $this->opdB->id]);
        $sppdB->followers()->create(['user_id' => $pengikut->id]);
        $this->sppd($pengikut, 10, 12);

        $this->formSppd($sppdB)
            ->set('start_date', $this->hari(50))
            ->set('end_date', $this->hari(51))
            ->call('submit');

        $this->assertSame($this->hari(50), $sppdB->fresh()->start_date->format('Y-m-d'));
        $this->assertSame(1, $sppdB->followers()->count());
    }

    public function test_sppd_inspektorat_menampilkan_sppd_lain_dan_tidak_ditolak(): void
    {
        $inspektorat = $this->dept('Inspektorat', DepartmentType::OPD);
        $auditor = User::factory()->create(['department_id' => $inspektorat->id, 'name' => 'Auditor']);
        $lain = $this->sppd($auditor, 30, 32, SppdStatus::APPROVED);
        // Pengikut dari OPD lain yang juga sedang bertugas di tanggal itu.
        $this->sppd($this->akunA, 30, 32, SppdStatus::APPROVED);
        $sppd = $this->sppd($auditor, 40, 41);

        $this->formSppd($sppd)
            // Inspektorat diperlakukan sama: SPPD lain tampil & diwarnai di kalender.
            ->assertViewHas('tripDates', fn (array $r) => array_column($r, 'start') === [$this->hari(30)])
            ->assertSee('SPPD lain Auditor')
            ->set('followers', [$this->akunA->id])
            ->set('start_date', $this->hari(31))
            ->set('end_date', $this->hari(33))
            ->assertSee([$lain->periodLabel(true), '(beririsan)'])
            ->set('travel_position', 'Ketua Tim')
            ->set("follower_positions.{$this->akunA->id}", 'Anggota')
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertSame($this->hari(31), $sppd->fresh()->start_date->format('Y-m-d'));
        $this->assertSame(1, $sppd->followers()->count());
    }

    public function test_opd_lain_juga_tidak_ditolak_bila_pengikutnya_pegawai_inspektorat(): void
    {
        $inspektorat = $this->dept('Inspektorat', DepartmentType::OPD);
        $auditor = User::factory()->create(['department_id' => $inspektorat->id, 'name' => 'Auditor']);
        $this->sppd($auditor, 30, 32, SppdStatus::APPROVED);
        $sppd = $this->sppd($this->akunA, 40, 41);

        $this->formSppd($sppd)
            ->set('followers', [$auditor->id])
            ->set('start_date', $this->hari(31))
            ->set('end_date', $this->hari(31))
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertSame($this->hari(31), $sppd->fresh()->start_date->format('Y-m-d'));
        $this->assertSame(1, $sppd->followers()->count());
    }

    public function test_kalender_menandai_tanggal_sppd_lain_pelaksana_dan_pengikut(): void
    {
        $this->sppd($this->akunA, 30, 32, SppdStatus::APPROVED);
        $this->sppd($this->akunB, 35, 36, SppdStatus::REJECTED);
        $pelaksana = User::factory()->create(['department_id' => $this->opdB->id]);
        $this->sppd($pelaksana, 10, 11, SppdStatus::APPROVED);
        // Sedang berlangsung: diwarnai mulai hari ini, hari yang sudah lewat tidak.
        $this->sppd($pelaksana, -2, 1, SppdStatus::APPROVED);
        // Hanya yang disetujui & belum lewat: dalam proses, sudah lewat, dan selesai tidak diwarnai.
        $this->sppd($pelaksana, 20, 21);
        $this->sppd($pelaksana, -6, -5, SppdStatus::APPROVED);
        $this->sppd($pelaksana, 25, 26, SppdStatus::COMPLETED);
        $sppd = $this->sppd($pelaksana, 40, 41, SppdStatus::APPROVED);
        $mulai = fn (array $rentang) => array_column($rentang, 'start');

        $this->formSppd($sppd)
            // SPPD yang sedang diperbaiki tidak menandai dirinya sendiri.
            ->assertViewHas('tripDates', fn (array $r) => $mulai($r) === [$this->hari(0), $this->hari(10)]
                && $r[0]['end'] === $this->hari(1)
                // Teks hover tetap menyebut tanggal berangkat asli (sudah lewat) & tanggal kembali.
                && str_contains($r[0]['label'], 'Berangkat ' . today()->subDays(2)->translatedFormat('d M Y'))
                && str_contains($r[0]['label'], 'Kembali ' . today()->addDay()->translatedFormat('d M Y')))
            // Pengikut dicentang: SPPD-nya di OPD lain ikut ditandai, yang ditolak tidak.
            ->set('followers', [$this->akunB->id])
            ->assertViewHas('tripDates', fn (array $r) => $mulai($r) === [$this->hari(0), $this->hari(10), $this->hari(30)]
                && str_contains($r[2]['label'], 'Pegawai Rangkap'))
            // Kalender hanya mewarnai (marked), tidak lagi menonaktifkan tanggalnya.
            ->assertSeeHtml('marked: JSON.parse(');
    }

    public function test_tanggal_kosong_menampilkan_sppd_lain_pengikut_tanpa_penanda(): void
    {
        $lain = $this->sppd($this->akunA, 0, 3, SppdStatus::APPROVED);
        $pelaksana = User::factory()->create(['department_id' => $this->opdB->id]);
        $sppd = $this->sppd($pelaksana, 40, 41);

        // Pengajuan baru dimulai tanpa tanggal: belum ada SPPD lain yang ditandai beririsan.
        $this->formSppd($sppd)
            ->set('start_date', '')
            ->set('end_date', '')
            ->assertViewHas('overlapTripIds', [])
            ->assertSee(['SPPD lain:', $lain->periodLabel(true)])
            ->assertDontSee('(beririsan)');
    }

    public function test_pengikut_yang_dicentang_tampil_paling_atas(): void
    {
        $pelaksana = User::factory()->create(['department_id' => $this->opdB->id, 'name' => 'Zainal Pelaksana']);
        User::factory()->create(['department_id' => $this->opdB->id, 'name' => 'Aaron Rekan']);
        $sppd = $this->sppd($pelaksana, 40, 41);

        $form = $this->formSppd($sppd)
            ->set('followers', [$this->akunB->id])
            ->assertViewHas('users', fn ($users) => $users->first()->is($this->akunB) && ! $users->contains($pelaksana))
            ->assertSeeInOrder(['Ikut perjalanan (1)', 'Pegawai Rangkap', 'Pegawai lain', 'Aaron Rekan']);

        // Tetap di atas walau tidak cocok dengan pencarian.
        $form->set('searchFollower', 'Aaron')
            ->assertSeeInOrder(['Ikut perjalanan (1)', 'Pegawai Rangkap', 'Pegawai lain', 'Aaron Rekan']);
    }
}
