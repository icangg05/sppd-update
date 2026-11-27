<?php

namespace Database\Seeders;

use App\Models\SppdWorkflow;
use Illuminate\Database\Seeder;

/**
 * Alur persetujuan SPPD Pemerintah Kota Kendari.
 *
 * Setiap kombinasi tipe instansi × peran pemohon × domain perjalanan yang sah
 * dicakup tepat satu alur (dijaga oleh Tests\Feature\SppdWorkflowCoverageTest).
 * Setiap tahap alur wajib dijalankan.
 *
 * Pola penandatangan (mengikuti pola umum Perkada perjalanan dinas):
 *  - SPT pegawai (eselon III ke bawah) ditandatangani Kepala Perangkat Daerah;
 *    SPPD oleh Pengguna Anggaran unitnya (Kepala OPD/Camat/Lurah/Kapus, Sekda, Sekwan).
 *  - SPT Kepala Perangkat Daerah & Sekwan ke luar daerah, serta SPT seluruh
 *    perjalanan luar negeri, ditandatangani Wali Kota setelah diverifikasi Sekda.
 *  - SPT Pimpinan & Anggota DPRD ditandatangani Pimpinan DPRD.
 *  - Rumah Sakit: Sekretaris → Direktur (role Kepala OPD). Direktur ke luar daerah
 *    lanjut ke Kepala Dinas Kesehatan (tahap eksternal, lihat
 *    SppdWorkflowService::EXTERNAL_STEP_ROLES) yang menandatangani SPT.
 *  - Kadis & Sekretaris OPD beranggaran Setda (akun kedua di unit Setda): Kabag → Asisten →
 *    Sekda (SPPD); dalam daerah Sekda juga menandatangani SPT, selain itu Wali Kota.
 *  - Tingkat persetujuan terendah Kabid/Irban/Kabag. Staf & Kasubag selalu melewati
 *    tahap Kabid, termasuk yang langsung di bawah Sekretaris/Asisten/Sekwan (Kabid-nya
 *    dipilih saat membuat SPPD).
 */
class SppdWorkflowSeeder extends Seeder
{
  // Tipe instansi
  private const OPD       = ['opd', 'dinkes', 'sekretariat'];
  private const WILAYAH   = ['kecamatan', 'kelurahan'];
  private const PUSKESMAS = ['puskesmas'];
  private const RUMAH_SAKIT = ['rumah_sakit'];
  private const SETDA     = ['setda', 'asisten', 'bagian', 'subbagian'];
  private const DPRD      = ['dprd'];

  // Domain perjalanan
  private const DALAM_DAERAH = ['dalam_daerah'];
  private const LUAR_DAERAH  = ['lddp', 'ldlp'];
  private const NON_LN       = ['dalam_daerah', 'lddp', 'ldlp'];
  private const LUAR_NEGERI  = ['luar_negeri'];
  private const SEMUA        = ['dalam_daerah', 'lddp', 'ldlp', 'luar_negeri'];

  public function run(): void
  {
    SppdWorkflow::truncate();

    foreach (self::workflows() as $wf) {
      SppdWorkflow::create($wf);
    }
  }

  /** @return array<int, array<string, mixed>> */
  public static function workflows(): array
  {
    $kabid = self::step('kabid_irban_kabag');

    // Verifikasi Sekda lalu SPT oleh Wali Kota (luar daerah pimpinan unit & seluruh luar negeri).
    $keWalikota = [self::step('sekda'), self::step('walikota', spt: true)];

    $workflows = [
      // ── OPD, Dinas Kesehatan & Sekretariat ──────────────────────────────
      [
        'name'            => 'Staf & Kasubag/Kasubid OPD',
        'department_type' => self::OPD,
        'applicant_role'  => ['staf', 'kasubid_kasubag'],
        'destination'     => self::NON_LN,
        'steps'           => [$kabid, self::step('sekretaris_opd'), self::step('kepala_opd', spt: true, sppd: true)],
      ],
      [
        'name'            => 'Staf & Kasubag/Kasubid OPD — Luar Negeri',
        'department_type' => self::OPD,
        'applicant_role'  => ['staf', 'kasubid_kasubag'],
        'destination'     => self::LUAR_NEGERI,
        'steps'           => [$kabid, self::step('sekretaris_opd'), self::step('kepala_opd', sppd: true), ...$keWalikota],
      ],
      [
        'name'            => 'Kabid / Irban OPD',
        'department_type' => self::OPD,
        'applicant_role'  => ['kabid_irban_kabag'],
        'destination'     => self::NON_LN,
        'steps'           => [self::step('sekretaris_opd'), self::step('kepala_opd', spt: true, sppd: true)],
      ],
      [
        'name'            => 'Kabid / Irban OPD — Luar Negeri',
        'department_type' => self::OPD,
        'applicant_role'  => ['kabid_irban_kabag'],
        'destination'     => self::LUAR_NEGERI,
        'steps'           => [self::step('sekretaris_opd'), self::step('kepala_opd', sppd: true), ...$keWalikota],
      ],

      // ── Kecamatan & Kelurahan (tanpa jenjang Kabid) ─────────────────────
      [
        'name'            => 'Staf & Kasi Kecamatan/Kelurahan',
        'department_type' => self::WILAYAH,
        'applicant_role'  => ['staf', 'kasubid_kasubag'],
        'destination'     => self::NON_LN,
        'steps'           => [self::step('sekretaris_opd'), self::step('kepala_opd', spt: true, sppd: true)],
      ],
      [
        'name'            => 'Staf & Kasi Kecamatan/Kelurahan — Luar Negeri',
        'department_type' => self::WILAYAH,
        'applicant_role'  => ['staf', 'kasubid_kasubag'],
        'destination'     => self::LUAR_NEGERI,
        'steps'           => [self::step('sekretaris_opd'), self::step('kepala_opd', sppd: true), ...$keWalikota],
      ],

      // ── Sekretaris & Kepala unit (OPD, Kecamatan, Kelurahan) ────────────
      [
        'name'            => 'Sekretaris OPD, Sekcam & Sekretaris Lurah',
        'department_type' => [...self::OPD, ...self::WILAYAH],
        'applicant_role'  => ['sekretaris_opd', 'sekcam', 'seklur'],
        'destination'     => self::NON_LN,
        'steps'           => [self::step('kepala_opd', spt: true, sppd: true)],
      ],
      [
        'name'            => 'Sekretaris OPD, Sekcam & Sekretaris Lurah — Luar Negeri',
        'department_type' => [...self::OPD, ...self::WILAYAH],
        'applicant_role'  => ['sekretaris_opd', 'sekcam', 'seklur'],
        'destination'     => self::LUAR_NEGERI,
        'steps'           => [self::step('kepala_opd', sppd: true), ...$keWalikota],
      ],
      [
        'name'            => 'Kepala OPD, Camat & Lurah — Dalam Daerah',
        'department_type' => [...self::OPD, ...self::WILAYAH],
        'applicant_role'  => ['kepala_opd', 'camat', 'lurah'],
        'destination'     => self::DALAM_DAERAH,
        'steps'           => [self::step('sekretaris_opd'), self::step('kepala_opd', spt: true, sppd: true)],
      ],
      [
        'name'            => 'Kepala OPD, Camat & Lurah — Luar Daerah & Luar Negeri',
        'department_type' => [...self::OPD, ...self::WILAYAH],
        'applicant_role'  => ['kepala_opd', 'camat', 'lurah'],
        'destination'     => [...self::LUAR_DAERAH, ...self::LUAR_NEGERI],
        'steps'           => [self::step('sekretaris_opd'), self::step('kepala_opd', sppd: true), ...$keWalikota],
      ],

      // ── Puskesmas (tanpa Sekretaris; Kasubag TU bukan penyetuju) ────────
      [
        'name'            => 'Staf & Kasubag TU Puskesmas',
        'department_type' => self::PUSKESMAS,
        'applicant_role'  => ['staf', 'kasubid_kasubag'],
        'destination'     => self::NON_LN,
        'steps'           => [self::step('kepala_opd', spt: true, sppd: true)],
      ],
      [
        'name'            => 'Staf & Kasubag TU Puskesmas — Luar Negeri',
        'department_type' => self::PUSKESMAS,
        'applicant_role'  => ['staf', 'kasubid_kasubag'],
        'destination'     => self::LUAR_NEGERI,
        'steps'           => [self::step('kepala_opd', sppd: true), ...$keWalikota],
      ],
      [
        'name'            => 'Kepala Puskesmas — Dalam Daerah',
        'department_type' => self::PUSKESMAS,
        'applicant_role'  => ['kepala_opd', 'kapus'],
        'destination'     => self::DALAM_DAERAH,
        'steps'           => [self::step('kepala_opd', spt: true, sppd: true)],
      ],
      [
        'name'            => 'Kepala Puskesmas — Luar Daerah & Luar Negeri',
        'department_type' => self::PUSKESMAS,
        'applicant_role'  => ['kepala_opd', 'kapus'],
        'destination'     => [...self::LUAR_DAERAH, ...self::LUAR_NEGERI],
        'steps'           => [self::step('kepala_opd', sppd: true), ...$keWalikota],
      ],

      // ── Rumah Sakit (tanpa jenjang Kabid; Direktur memakai role Kepala OPD) ──
      [
        'name'            => 'Staf, Kasubag & Kabid Rumah Sakit',
        'department_type' => self::RUMAH_SAKIT,
        'applicant_role'  => ['staf', 'kasubid_kasubag', 'kabid_irban_kabag'],
        'destination'     => self::NON_LN,
        'steps'           => [self::step('sekretaris_opd'), self::step('kepala_opd', spt: true, sppd: true)],
      ],
      [
        'name'            => 'Staf, Kasubag & Kabid Rumah Sakit — Luar Negeri',
        'department_type' => self::RUMAH_SAKIT,
        'applicant_role'  => ['staf', 'kasubid_kasubag', 'kabid_irban_kabag'],
        'destination'     => self::LUAR_NEGERI,
        'steps'           => [self::step('sekretaris_opd'), self::step('kepala_opd', sppd: true), ...$keWalikota],
      ],
      [
        'name'            => 'Sekretaris Rumah Sakit',
        'department_type' => self::RUMAH_SAKIT,
        'applicant_role'  => ['sekretaris_opd'],
        'destination'     => self::NON_LN,
        'steps'           => [self::step('kepala_opd', spt: true, sppd: true)],
      ],
      [
        'name'            => 'Sekretaris Rumah Sakit — Luar Negeri',
        'department_type' => self::RUMAH_SAKIT,
        'applicant_role'  => ['sekretaris_opd'],
        'destination'     => self::LUAR_NEGERI,
        'steps'           => [self::step('kepala_opd', sppd: true), ...$keWalikota],
      ],
      [
        'name'            => 'Direktur Rumah Sakit — Dalam Daerah',
        'department_type' => self::RUMAH_SAKIT,
        'applicant_role'  => ['kepala_opd'],
        'destination'     => self::DALAM_DAERAH,
        'steps'           => [self::step('sekretaris_opd'), self::step('kepala_opd', spt: true, sppd: true)],
      ],
      [
        'name'            => 'Direktur Rumah Sakit — Luar Daerah',
        'department_type' => self::RUMAH_SAKIT,
        'applicant_role'  => ['kepala_opd'],
        'destination'     => self::LUAR_DAERAH,
        'steps'           => [self::step('sekretaris_opd'), self::step('kepala_opd', sppd: true), self::step('kepala_opd@dinkes', spt: true)],
      ],
      [
        'name'            => 'Direktur Rumah Sakit — Luar Negeri',
        'department_type' => self::RUMAH_SAKIT,
        'applicant_role'  => ['kepala_opd'],
        'destination'     => self::LUAR_NEGERI,
        'steps'           => [self::step('sekretaris_opd'), self::step('kepala_opd', sppd: true), self::step('kepala_opd@dinkes'), ...$keWalikota],
      ],

      // ── Sekretariat Daerah ──────────────────────────────────────────────
      [
        'name'            => 'Staf & Kasubag Setda',
        'department_type' => self::SETDA,
        'applicant_role'  => ['staf', 'kasubid_kasubag'],
        'destination'     => self::NON_LN,
        'steps'           => [$kabid, self::step('asisten'), self::step('sekda', spt: true, sppd: true)],
      ],
      [
        'name'            => 'Staf & Kasubag Setda — Luar Negeri',
        'department_type' => self::SETDA,
        'applicant_role'  => ['staf', 'kasubid_kasubag'],
        'destination'     => self::LUAR_NEGERI,
        'steps'           => [$kabid, self::step('asisten'), self::step('sekda', sppd: true), self::step('walikota', spt: true)],
      ],
      [
        'name'            => 'Kabag Setda',
        'department_type' => self::SETDA,
        'applicant_role'  => ['kabid_irban_kabag'],
        'destination'     => self::NON_LN,
        'steps'           => [self::step('asisten'), self::step('sekda', spt: true, sppd: true)],
      ],
      [
        'name'            => 'Kabag Setda — Luar Negeri',
        'department_type' => self::SETDA,
        'applicant_role'  => ['kabid_irban_kabag'],
        'destination'     => self::LUAR_NEGERI,
        'steps'           => [self::step('asisten'), self::step('sekda', sppd: true), self::step('walikota', spt: true)],
      ],
      // Kadis yang perjalanannya dibiayai anggaran Setda: akun keduanya tercatat di unit Setda
      // dengan role Kepala OPD (role bersama, config role_uniqueness.shared_in_unit_types).
      // Dalam daerah selesai di Sekda; luar daerah & luar negeri SPT-nya oleh Wali Kota.
      [
        'name'            => 'Kepala OPD Beranggaran Setda — Dalam Daerah',
        'department_type' => self::SETDA,
        'applicant_role'  => ['kepala_opd'],
        'destination'     => self::DALAM_DAERAH,
        'steps'           => [$kabid, self::step('asisten'), self::step('sekda', spt: true, sppd: true)],
      ],
      [
        'name'            => 'Kepala OPD Beranggaran Setda — Luar Daerah & Luar Negeri',
        'department_type' => self::SETDA,
        'applicant_role'  => ['kepala_opd'],
        'destination'     => [...self::LUAR_DAERAH, ...self::LUAR_NEGERI],
        'steps'           => [$kabid, self::step('asisten'), self::step('sekda', sppd: true), self::step('walikota', spt: true)],
      ],
      // Sekretaris OPD beranggaran Setda: perlakuan sama dengan Kadis di atas.
      [
        'name'            => 'Sekretaris OPD Beranggaran Setda — Dalam Daerah',
        'department_type' => self::SETDA,
        'applicant_role'  => ['sekretaris_opd'],
        'destination'     => self::DALAM_DAERAH,
        'steps'           => [$kabid, self::step('asisten'), self::step('sekda', spt: true, sppd: true)],
      ],
      [
        'name'            => 'Sekretaris OPD Beranggaran Setda — Luar Daerah & Luar Negeri',
        'department_type' => self::SETDA,
        'applicant_role'  => ['sekretaris_opd'],
        'destination'     => [...self::LUAR_DAERAH, ...self::LUAR_NEGERI],
        'steps'           => [$kabid, self::step('asisten'), self::step('sekda', sppd: true), self::step('walikota', spt: true)],
      ],
      [
        'name'            => 'Wali Kota, Wakil Wali Kota, Sekda & Asisten',
        'department_type' => self::SETDA,
        'applicant_role'  => ['walikota', 'wakil_walikota', 'sekda', 'asisten'],
        'destination'     => self::SEMUA,
        'steps'           => [self::step('sekda', sppd: true), self::step('walikota', spt: true)],
      ],

      // ── DPRD & Sekretariat DPRD ─────────────────────────────────────────
      [
        'name'            => 'Pimpinan & Anggota DPRD',
        'department_type' => self::DPRD,
        'applicant_role'  => ['anggota_dprd', 'pimpinan_dprd'],
        'destination'     => self::SEMUA,
        'steps'           => [self::step('sekwan', sppd: true), self::step('pimpinan_dprd', spt: true)],
      ],
      [
        'name'            => 'Staf & Kasubag Sekretariat DPRD',
        'department_type' => self::DPRD,
        'applicant_role'  => ['staf', 'kasubid_kasubag'],
        'destination'     => self::NON_LN,
        'steps'           => [$kabid, self::step('sekwan', spt: true, sppd: true)],
      ],
      [
        'name'            => 'Staf & Kasubag Sekretariat DPRD — Luar Negeri',
        'department_type' => self::DPRD,
        'applicant_role'  => ['staf', 'kasubid_kasubag'],
        'destination'     => self::LUAR_NEGERI,
        'steps'           => [$kabid, self::step('sekwan', sppd: true), ...$keWalikota],
      ],
      [
        'name'            => 'Kabag Sekretariat DPRD',
        'department_type' => self::DPRD,
        'applicant_role'  => ['kabid_irban_kabag'],
        'destination'     => self::NON_LN,
        'steps'           => [self::step('sekwan', spt: true, sppd: true)],
      ],
      [
        'name'            => 'Kabag Sekretariat DPRD — Luar Negeri',
        'department_type' => self::DPRD,
        'applicant_role'  => ['kabid_irban_kabag'],
        'destination'     => self::LUAR_NEGERI,
        'steps'           => [self::step('sekwan', sppd: true), ...$keWalikota],
      ],
      [
        'name'            => 'Sekwan — Dalam Daerah',
        'department_type' => self::DPRD,
        'applicant_role'  => ['sekwan'],
        'destination'     => self::DALAM_DAERAH,
        'steps'           => [self::step('sekwan', sppd: true), self::step('sekda', spt: true)],
      ],
      [
        'name'            => 'Sekwan — Luar Daerah & Luar Negeri',
        'department_type' => self::DPRD,
        'applicant_role'  => ['sekwan'],
        'destination'     => [...self::LUAR_DAERAH, ...self::LUAR_NEGERI],
        'steps'           => [self::step('sekwan', sppd: true), ...$keWalikota],
      ],
    ];

    return array_map(fn (array $wf) => $wf + ['is_active' => true], $workflows);
  }

  private static function step(string $role, bool $spt = false, bool $sppd = false): array
  {
    return ['role' => $role, 'signs_spt' => $spt, 'signs_sppd' => $sppd];
  }
}
