<?php

return [
  /*
  |--------------------------------------------------------------------------
  | Keunikan Role / Jabatan Otentikasi
  |--------------------------------------------------------------------------
  |
  | Menentukan role yang hanya boleh dipegang satu pegawai aktif. Berbeda
  | dengan jabatan struktural (position), role di sini adalah kewenangan
  | sistem (mis. kepala_opd yang menyetujui SPPD).
  |
  |   system     => hanya satu pemegang di seluruh sistem.
  |   department => hanya satu pemegang per OPD / unit kerja (department_id).
  |
  | Role yang tidak terdaftar di sini boleh dipegang banyak pegawai
  | (mis. staf, admin_opd, kabid_irban_kabag, pimpinan_dprd, anggota_dprd).
  |
  */

  'system' => [
    // Administrator SPPD hanya satu akun di seluruh sistem.
    'super_admin',
    'walikota',
    'wakil_walikota',
    'sekda',
    'sekwan',
  ],

  'department' => [
    'kepala_opd',
    'sekretaris_opd',
    'camat',
    'sekcam',
    'lurah',
    'seklur',
    'kapus',
  ],

  /*
  |--------------------------------------------------------------------------
  | Role bersama per tipe unit (pengecualian 'department')
  |--------------------------------------------------------------------------
  |
  | Role berikut boleh dipegang banyak pegawai di unit bertipe ini. Pimpinan
  | unit Setda adalah Sekda, Asisten, dan Kabag, jadi Kepala OPD dan Sekretaris
  | OPD yang tercatat di sana adalah akun kedua pejabat OPD yang perjalanannya
  | dibiayai anggaran Setda (keputusan user 2026-11-25). Mereka punya alur
  | sendiri dan tidak pernah menjadi penyetuju atau atasan pegawai Setda
  | (SppdWorkflowService).
  |
  */
  'shared_in_unit_types' => [
    'kepala_opd'     => ['setda', 'asisten', 'bagian', 'subbagian'],
    'sekretaris_opd' => ['setda', 'asisten', 'bagian', 'subbagian'],
  ],
];
