<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Alur Sekretaris OPD yang perjalanannya dibiayai anggaran Setda (keputusan user 2026-11-25),
 * sama dengan alur Kadis beranggaran Setda (migrasi 2026_11_25_000001).
 *
 * Akun kedua Sekretaris dicatat di unit Setda (mis. Bagian Umum) dengan role Sekretaris OPD. Di unit
 * Setda role itu boleh dipegang banyak orang dan tidak menjadi penyetuju/atasan pegawai Setda
 * (config role_uniqueness.shared_in_unit_types). Sebelumnya tidak ada alur untuk Sekretaris OPD di
 * unit Setda, sehingga SPPD-nya tidak bisa diajukan.
 *
 *  - Dalam daerah: Kabag → Asisten → Sekda (SPT & SPPD).
 *  - Luar daerah & luar negeri: Kabag → Asisten → Sekda (SPPD) → Wali Kota (SPT).
 *
 * Alur di database sudah dikustom Super Admin, jadi hanya disisipkan bila belum ada; instalasi
 * baru (tabel alur kosong) memakai SppdWorkflowSeeder.
 */
return new class extends Migration
{
  private const SETDA = ['setda', 'asisten', 'bagian', 'subbagian'];

  private function step(string $role, bool $spt = false, bool $sppd = false): array
  {
    return ['role' => $role, 'signs_spt' => $spt, 'signs_sppd' => $sppd];
  }

  /** @return array<int, array{0: string, 1: array<int, string>, 2: array<int, array<string, mixed>>}> */
  private function workflows(): array
  {
    $verifikasi = [$this->step('kabid_irban_kabag'), $this->step('asisten')];

    return [
      ['Sekretaris OPD Beranggaran Setda — Dalam Daerah', ['dalam_daerah'],
        [...$verifikasi, $this->step('sekda', spt: true, sppd: true)]],
      ['Sekretaris OPD Beranggaran Setda — Luar Daerah & Luar Negeri', ['lddp', 'ldlp', 'luar_negeri'],
        [...$verifikasi, $this->step('sekda', sppd: true), $this->step('walikota', spt: true)]],
    ];
  }

  public function up(): void
  {
    if (! DB::table('sppd_workflows')->exists()) {
      return;
    }

    DB::transaction(function () {
      foreach ($this->workflows() as [$name, $destination, $steps]) {
        if (DB::table('sppd_workflows')->where('name', $name)->exists()) {
          continue;
        }

        DB::table('sppd_workflows')->insert([
          'name'            => $name,
          'department_type' => json_encode(self::SETDA),
          'applicant_role'  => json_encode(['sekretaris_opd']),
          'destination'     => json_encode($destination),
          'steps'           => json_encode($steps),
          'is_active'       => true,
          'created_at'      => now(),
          'updated_at'      => now(),
        ]);
      }
    });
  }

  public function down(): void
  {
    DB::table('sppd_workflows')->whereIn('name', array_column($this->workflows(), 0))->delete();
  }
};
