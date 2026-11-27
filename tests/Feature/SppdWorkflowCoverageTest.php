<?php

namespace Tests\Feature;

use App\Enums\DepartmentType;
use App\Enums\SppdDomain;
use App\Models\SppdWorkflow;
use App\Services\SppdWorkflowService;
use Database\Seeders\SppdWorkflowSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Alur bawaan harus mencakup setiap peran pemohon yang sah di setiap tipe
 * instansi untuk setiap domain perjalanan — tepat satu alur, tanpa celah
 * maupun tumpang tindih.
 */
class SppdWorkflowCoverageTest extends TestCase
{
    use RefreshDatabase;

    private const PERANGKAT_DAERAH = ['staf', 'kasubid_kasubag', 'kabid_irban_kabag', 'sekretaris_opd', 'kepala_opd'];
    // Kepala OPD & Sekretaris OPD di unit Setda = pejabat OPD beranggaran Setda (config role_uniqueness.shared_in_unit_types).
    private const SETDA = ['staf', 'kasubid_kasubag', 'kabid_irban_kabag', 'sekretaris_opd', 'kepala_opd', 'asisten', 'sekda', 'wakil_walikota', 'walikota'];

    /** Peran pemohon yang sah per tipe instansi. */
    private const MATRIX = [
        'opd'         => self::PERANGKAT_DAERAH,
        'dinkes'      => self::PERANGKAT_DAERAH,
        'sekretariat' => self::PERANGKAT_DAERAH,
        'kecamatan'   => ['staf', 'kasubid_kasubag', 'sekretaris_opd', 'sekcam', 'kepala_opd', 'camat'],
        'kelurahan'   => ['staf', 'kasubid_kasubag', 'sekretaris_opd', 'seklur', 'kepala_opd', 'lurah'],
        'puskesmas'   => ['staf', 'kasubid_kasubag', 'kepala_opd', 'kapus'],
        'rumah_sakit' => ['staf', 'kasubid_kasubag', 'kabid_irban_kabag', 'sekretaris_opd', 'kepala_opd'],
        'setda'       => self::SETDA,
        'asisten'     => self::SETDA,
        'bagian'      => self::SETDA,
        'subbagian'   => self::SETDA,
        'dprd'        => ['staf', 'kasubid_kasubag', 'kabid_irban_kabag', 'sekwan', 'anggota_dprd', 'pimpinan_dprd'],
    ];

    /** Seluruh role RoleAndPermissionSeeder selain akun administratif. */
    private const APPLICANT_ROLES = [
        'kepala_opd', 'sekretaris_opd', 'kasubid_kasubag', 'kabid_irban_kabag', 'pimpinan_dprd', 'asisten',
        'sekda', 'walikota', 'wakil_walikota', 'sekwan', 'camat', 'sekcam', 'lurah', 'seklur', 'kapus', 'anggota_dprd', 'staf',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SppdWorkflowSeeder::class);
    }

    public function test_setiap_tipe_instansi_dan_role_pemohon_tercakup(): void
    {
        $this->assertEqualsCanonicalizing(array_column(DepartmentType::cases(), 'value'), array_keys(self::MATRIX));
        $this->assertEqualsCanonicalizing(self::APPLICANT_ROLES, array_values(array_unique(array_merge(...array_values(self::MATRIX)))));
    }

    /** Tepat satu alur per kombinasi tipe instansi × peran pemohon × domain. */
    public function test_setiap_kombinasi_cocok_dengan_tepat_satu_alur(): void
    {
        $workflows = SppdWorkflow::where('is_active', true)->get();
        $problems = [];

        foreach (self::MATRIX as $type => $roles) {
            foreach ($roles as $role) {
                foreach (SppdDomain::values() as $domain) {
                    $matches = $workflows->filter(fn (SppdWorkflow $w) =>
                        in_array($type, $w->department_type, true)
                        && in_array($role, $w->applicant_role, true)
                        && in_array($domain, $w->destination, true));

                    if ($matches->count() !== 1) {
                        $problems[] = "{$type} / {$role} / {$domain}: " . $matches->count() . ' alur';
                    }
                }
            }
        }

        $this->assertSame([], $problems);
    }

    public function test_tahapan_sesuai_aturan_penandatangan(): void
    {
        foreach (SppdWorkflow::all() as $workflow) {
            $steps = collect($workflow->steps);

            $this->assertSame(1, $steps->where('signs_spt', true)->count(), "{$workflow->name}: penanda tangan SPT");
            $this->assertSame(1, $steps->where('signs_sppd', true)->count(), "{$workflow->name}: penanda tangan SPPD");

            foreach ($steps as $step) {
                // Tingkat persetujuan terendah Kabid/Irban/Kabag; tahap eksternal (Kepala Dinas Kesehatan) juga sah.
                $this->assertContains($step['role'], [...SppdWorkflowService::APPROVER_ROLES, ...array_keys(SppdWorkflowService::EXTERNAL_STEP_ROLES)], "{$workflow->name}: {$step['role']}");
                // Semua tahap wajib: tidak ada lagi tahap yang bisa dilewati.
                $this->assertArrayNotHasKey('optional', $step, "{$workflow->name}: tahap opsional");
            }

            // Perjalanan luar negeri selalu ditandatangani Wali Kota (kecuali DPRD oleh Pimpinan DPRD).
            if (in_array('luar_negeri', $workflow->destination, true)) {
                $this->assertContains($steps->firstWhere('signs_spt', true)['role'], ['walikota', 'pimpinan_dprd'], $workflow->name);
            }
        }
    }
}
