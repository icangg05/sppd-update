# Kop surat yang belum di-HD-kan

Dibuat 20 November 2026 dari database lokal dan isi `storage/app/public/kop-surat`.
Kop versi HD yang sudah jadi ada di folder `kop-surat/` di root project.

## Ringkasan

| Kelompok | Jumlah |
|---|---|
| Punya kop sendiri, belum di-HD-kan | 0 |
| Kop tercatat di database, tetapi filenya tidak ada di lokal | 0 |
| Masih memakai kop bawaan "KOP SURAT" | 0 |
| Belum punya kop sendiri (memakai kop induk atau tanpa kop) | 8 |
| **Total belum di-HD-kan** | **8** |
| Sudah di-HD-kan (untuk acuan) | 123 |
| Bagian/subbagian/asisten Setda (memakai kop Setda, memang tidak perlu kop sendiri) | 55 |
| Data ganda (Kelurahan Wawombalata ID 219) | 1 |

Kop bawaan "KOP SURAT" versi baru sudah dibuat: `kop-surat/kop-default.png`. Belum dipasang ke unit mana pun.

Pemasangan ke aplikasi (21 November 2026, database lokal): 122 unit kerja sudah memakai kop HD, dengan total 123 file karena Sekretariat DPRD juga punya kop kedua. Nama filenya unik, `kop-surat/{id}_primary_{6 digit}.png` (kop kedua DPRD: `2_secondary_…`).
- Kop lama dipindahkan ke `storage/app/private/kop-lama-20261121/`, beserta `pemetaan-lama-baru.json` untuk mengembalikan.
- Backup database sebelum perubahan: `backup-db_sppd_update-20261121-120457.sql`.
- Dinas Perdagangan, Koperasi dan UKM (ID 34) menyusul di-HD-kan dan dipasang (`34_primary_476976.png`). Sekarang 123 unit memakai kop HD.
- Perubahan ini belum dikirim ke server.
- Belum dipasang ulang karena container Docker sedang mati: Sekretariat Daerah (ID 3, jarak garis ditambah) dan Puskesmas Lepo-lepo (ID 127, format terbaru). Database masih menunjuk versi sebelumnya.

Catatan data: kecamatan induk di database untuk Kelurahan Abeli Dalam (tercatat Abeli, seharusnya Puuwatu), Padaleu (tercatat Puuwatu, seharusnya Kambu), dan Wawombalata (tercatat Puuwatu, seharusnya Mandonga) tidak sesuai sumber resmi; kop dibuat dengan kecamatan yang benar, database belum diubah.

Ukuran kop kelurahan (2026-11-21): semua kop kelurahan disamakan ukurannya dengan kop Kel. Bonggoeya. Lebarnya 2480 px dengan tinggi sekitar 432 px, logo setinggi 341 px, dan blok teks setinggi 337 px yang diletakkan di tengah ruang antara logo dan ujung garis. Isi teks, font, dan gaya garis masing-masing kop tidak diubah.

Catatan: Badan Pelaksanaan Penyuluhan Pertanian, Perikanan dan Kehutanan (ID 129) dihapus dari daftar karena instansinya sudah tidak ada (fungsi penyuluhan kini UPTD di bawah Dinas Pertanian, Perwali No. 65/2020).

## 1. Punya kop sendiri, belum di-HD-kan (0)

Semua unit yang punya kop sendiri sudah di-HD-kan (lihat bagian 4).

## 2. Kop tercatat di database, file tidak ada di lokal (0)

Sudah tidak ada (BRIDA sudah dibuatkan dari referensi, lihat bagian 4).

## 3. Masih memakai kop bawaan "KOP SURAT" (0)

Sudah tidak ada. Semua kelurahan sudah dibuatkan kop sendiri (lihat bagian 4).

## 4. Belum punya kop sendiri (8)

Dicek ulang 21 November 2026 dari database lokal. Unit ini tidak punya file kop sendiri, jadi dokumennya memakai kop induk, atau dicetak tanpa kop sama sekali kalau tidak ada induk.

| ID | Unit kerja | Pengguna | Kop yang dipakai sekarang |
|---|---|---|---|
| 116 | UPTD Puskesmas Kandai | 44 | Kop Dinas Kesehatan (induk) |
| 128 | Puskesmas Mekar | 37 | Kop Dinas Kesehatan (induk) |
| 58 | Kelurahan Anggalomelai | 5 | Kop Kecamatan Abeli (induk) |
| 40 | SMKN 1 Kendari | 84 | Tanpa kop |
| 41 | SMKN 2 Kendari | 118 | Tanpa kop |
| 42 | SMKN 3 Kendari | 71 | Tanpa kop |
| 43 | SMKN 4 Kendari | 55 | Tanpa kop |
| 44 | SMKN 6 Kendari | 1 | Tanpa kop |

Catatan SMKN: SMK negeri dikelola Pemerintah Provinsi Sulawesi Tenggara, bukan Pemerintah Kota Kendari, jadi kopnya kemungkinan memakai kop provinsi. Perlu dipastikan dulu sebelum dibuatkan.

Catatan data ganda: Kelurahan Wawombalata tercatat dua kali. ID 103 berinduk Kecamatan Puuwatu, punya 4 pengguna dan file kop. ID 219 dibuat 19 November 2026, berinduk Kecamatan Mandonga, tanpa pengguna dan tanpa kop. Kop HD `kop-kelurahan-wawombalata.png` sudah ada dan bisa dipakai untuk entri mana pun yang dipertahankan.

## 5. Sudah di-HD-kan (123), untuk acuan

| ID | Unit kerja | File HD di `kop-surat/` |
|---|---|---|
| 16 | Badan Kepegawaian dan Pengembangan Sumber Daya Manusia | `kop-bkpsdm.png` |
| 216 | Badan Riset dan Inovasi Daerah | `kop-brida.png` (logo BRIDA versi bersih: `kop-surat/logo/logo-brida.png`) |
| 13 | Badan Kesatuan Bangsa dan Politik | `kop-kesbangpol.png` |
| 15 | Badan Pendapatan Daerah | `kop-bapenda.png` |
| 10 | Dinas Kependudukan dan Pencatatan Sipil | `kop-disdukcapil.png` |
| 27 | Dinas Pendidikan dan Kebudayaan | `kop-disdikbud.png` (dibuat baru dari teks; sebelumnya kop bawaan) |
| 9 | Dinas Lingkungan Hidup dan Kehutanan | `kop-dlhk.png` |
| 4 | Dinas Pekerjaan Umum dan Penataan Ruang | `kop-dinas-pupr.png` |
| 35 | Dinas Pengendalian Penduduk dan KB | `kop-dinas-ppkb.png` |
| 32 | Dinas Pariwisata dan Ekonomi Kreatif Kota Kendari | `kop-dinas-pariwisata.png` |
| 34 | Dinas Perdagangan, Koperasi dan Ukm | `kop-dinas-perdagangan.png` (di-HD-kan 21 Nov 2026 dari kop 879 px; font Carlito dipertebal, logo Kota Kendari baru) |
| 8 | Dinas Perhubungan | `kop-dinas-perhubungan.png` |
| 37 | Dinas Tenaga Kerja dan Perindustrian | `kop-disnaker.png` (teks kop: "Tenaga Kerja dan Transmigrasi") |
| 33 | Dinas Perikanan | `kop-dinas-perikanan.png` (teks kop: "Dinas Kelautan dan Perikanan") |
| 30 | Dinas Perpustakaan dan Kearsipan | `kop-dinas-perpustakaan.png` |
| 31 | Dinas Pertanian | `kop-dinas-pertanian.png` |
| 14 | Satuan Polisi Pamong Praja | `kop-satpol-pp.png` |
| 51 | Sekretariat KORPRI | `kop-sekretariat-korpri.png` |
| 21 | Kecamatan Kendari Barat | `kop-kecamatan-kendari-barat.png` |
| 22 | Kecamatan Abeli | `kop-kecamatan-abeli.png` (dibuat baru, gaya kop Kec. Mandonga; alamat: hanya kelurahan (Anggalomelai)) |
| 20 | Kecamatan Baruga | `kop-kecamatan-baruga.png` (dibuat baru, gaya kop Kec. Mandonga; alamat kantor tidak ditemukan di sumber publik) |
| 23 | Kecamatan Kadia | `kop-kecamatan-kadia.png` (dibuat baru, gaya kop Kec. Mandonga; alamat: Jln. Budi Utomo (direktori idalamat)) |
| 49 | Kecamatan Kambu | `kop-kecamatan-kambu.png` (dibuat baru, gaya kop Kec. Mandonga; alamat: Jln. Orinunggu, Kel. Padaleu (direktori idalamat)) |
| 17 | Kecamatan Kendari | `kop-kecamatan-kendari.png` (dibuat baru, gaya kop Kec. Mandonga; alamat: hanya kelurahan (Kandai, ibukota kecamatan)) |
| 38 | Kecamatan Nambo | `kop-kecamatan-nambo.png` (dibuat baru, gaya kop Kec. Mandonga; alamat kantor tidak ditemukan di sumber publik) |
| 19 | Kecamatan Poasia | `kop-kecamatan-poasia.png` (dibuat baru, gaya kop Kec. Mandonga; alamat: hanya kelurahan (Rahandouna, dari Waze)) |
| 130 | Kecamatan Puuwatu | `kop-kecamatan-puuwatu.png` (dibuat baru, gaya kop Kec. Mandonga; alamat: Jln. Pattimura (satu sumber, idalamat), perlu dicek) |
| 24 | Kecamatan Wua-wua | `kop-kecamatan-wua-wua.png` (dibuat baru, gaya kop Kec. Mandonga; alamat: Jln. Anawai, Kel. Anawai (idalamat + Waze)) |
| 59 | Kelurahan Anggilowu | `kop-kelurahan-anggilowu.png` |
| 65 | Kelurahan Bonggoeya | `kop-kelurahan-bonggoeya.png` |
| 73 | Kelurahan Kessilampe | `kop-kelurahan-kessilampe.png` |
| 47 | Kelurahan Korumba | `kop-kelurahan-korumba.png` |
| 82 | Kelurahan Mangga Dua | `kop-kelurahan-mangga-dua.png` |
| 85 | Kelurahan Mataiwoi | `kop-kelurahan-mataiwoi.png` |
| 109 | Kelurahan Tobimeita | `kop-kelurahan-tobimeita.png` |
| 67 | Kelurahan Gunung Jati | `kop-kelurahan-gunung-jati.png` (dibuat baru; file lama di storage ternyata kop Sekretariat Daerah; alamat jalan & kode pos belum dicantumkan) |
| 52 | Kelurahan Abeli | `kop-kelurahan-abeli.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Abeli) |
| 53 | Kelurahan Abeli Dalam | `kop-kelurahan-abeli-dalam.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Puuwatu (dikoreksi; kecamatan di database: Abeli)) |
| 54 | Kelurahan Alolama | `kop-kelurahan-alolama.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Mandonga) |
| 55 | Kelurahan Anaiwoi | `kop-kelurahan-anaiwoi.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Kadia) |
| 56 | Kelurahan Anawai | `kop-kelurahan-anawai.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Wua-Wua) |
| 57 | Kelurahan Anduonohu | `kop-kelurahan-anduonohu.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Poasia) |
| 60 | Kelurahan Anggoeya | `kop-kelurahan-anggoeya.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Poasia) |
| 61 | Kelurahan Baruga | `kop-kelurahan-baruga.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Baruga) |
| 62 | Kelurahan Bende | `kop-kelurahan-bende.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Kadia) |
| 63 | Kelurahan Benu-Benua | `kop-kelurahan-benu-benua.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Kendari Barat) |
| 64 | Kelurahan Benua Nirae | `kop-kelurahan-benua-nirae.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Abeli) |
| 111 | Kelurahan Bungkutoko | `kop-kelurahan-bungkutoko.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Nambo) |
| 66 | Kelurahan Dapu-Dapura | `kop-kelurahan-dapu-dapura.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Kendari Barat) |
| 68 | Kelurahan Jati Mekar | `kop-kelurahan-jati-mekar.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Wua-Wua) |
| 69 | Kelurahan Kadia | `kop-kelurahan-kadia.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Kadia) |
| 70 | Kelurahan Kambu | `kop-kelurahan-kambu.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Kambu) |
| 71 | Kelurahan Kampung Salo | `kop-kelurahan-kampung-salo.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Kendari) |
| 72 | Kelurahan Kandai | `kop-kelurahan-kandai.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Kendari) |
| 74 | Kelurahan Kemaraya | `kop-kelurahan-kemaraya.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Kendari Barat) |
| 75 | Kelurahan Kendari Caddi | `kop-kelurahan-kendari-caddi.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Kendari) |
| 76 | Kelurahan Labibia | `kop-kelurahan-labibia.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Mandonga) |
| 77 | Kelurahan Lahundape | `kop-kelurahan-lahundape.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Kendari Barat) |
| 78 | Kelurahan Lalodati | `kop-kelurahan-lalodati.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Puuwatu) |
| 79 | Kelurahan Lalolara | `kop-kelurahan-lalolara.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Kambu) |
| 80 | Kelurahan Lapulu | `kop-kelurahan-lapulu.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Abeli) |
| 81 | Kelurahan Lepo-Lepo | `kop-kelurahan-lepo-lepo.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Baruga) |
| 46 | Kelurahan Mandonga | `kop-kelurahan-mandonga.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Mandonga) |
| 83 | Kelurahan Mata | `kop-kelurahan-mata.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Kendari) |
| 84 | Kelurahan Matabubu | `kop-kelurahan-matabubu.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Poasia) |
| 86 | Kelurahan Mokoau | `kop-kelurahan-mokoau.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Kambu) |
| 108 | Kelurahan Nambo | `kop-kelurahan-nambo.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Nambo) |
| 87 | Kelurahan Padaleu | `kop-kelurahan-padaleu.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Kambu (dikoreksi; kecamatan di database: Puuwatu)) |
| 110 | Kelurahan Petoaha | `kop-kelurahan-petoaha.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Nambo) |
| 88 | Kelurahan Poasia | `kop-kelurahan-poasia.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Abeli) |
| 89 | Kelurahan Pondambea | `kop-kelurahan-pondambea.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Kadia) |
| 90 | Kelurahan Puday | `kop-kelurahan-puday.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Abeli) |
| 91 | Kelurahan Punggaloba | `kop-kelurahan-punggaloba.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Kendari Barat) |
| 92 | Kelurahan Punggolaka | `kop-kelurahan-punggolaka.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Puuwatu) |
| 93 | Kelurahan Purirano | `kop-kelurahan-purirano.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Kendari) |
| 131 | Kelurahan Puuwatu | `kop-kelurahan-puuwatu.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Puuwatu) |
| 94 | Kelurahan Rahandouna | `kop-kelurahan-rahandouna.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Poasia) |
| 112 | Kelurahan Sambuli | `kop-kelurahan-sambuli.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Nambo) |
| 95 | Kelurahan Sanua | `kop-kelurahan-sanua.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Kendari Barat) |
| 96 | Kelurahan Sodohoa | `kop-kelurahan-sodohoa.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Kendari Barat) |
| 97 | Kelurahan Talia | `kop-kelurahan-talia.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Abeli) |
| 98 | Kelurahan Tipulu | `kop-kelurahan-tipulu.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Kendari Barat) |
| 99 | Kelurahan Tobuuha | `kop-kelurahan-tobuuha.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Puuwatu) |
| 113 | Kelurahan Tondonggeu | `kop-kelurahan-tondonggeu.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Nambo) |
| 100 | Kelurahan Watu-Watu | `kop-kelurahan-watu-watu.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Kendari Barat) |
| 101 | Kelurahan Watubangga | `kop-kelurahan-watubangga.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Baruga) |
| 102 | Kelurahan Watulondo | `kop-kelurahan-watulondo.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Puuwatu) |
| 103 | Kelurahan Wawombalata | `kop-kelurahan-wawombalata.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Mandonga (dikoreksi; kecamatan di database: Puuwatu)) |
| 104 | Kelurahan Wowawanggu | `kop-kelurahan-wowawanggu.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Kadia) |
| 105 | Kelurahan Wua-Wua | `kop-kelurahan-wua-wua.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Wua-Wua) |
| 106 | Kelurahan Wundudopi | `kop-kelurahan-wundudopi.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Baruga) |
| 107 | Kelurahan Wundumbatu | `kop-kelurahan-wundumbatu.png` (dibuat baru, pola kop Kel. Gunung Jati; Kec. Poasia) |
| 115 | Puskesmas Jatiraya | `kop-puskesmas-jatiraya.png` |
| 119 | Puskesmas Mokoau | `kop-puskesmas-mokoau.png` |
| 120 | Puskesmas Nambo | `kop-puskesmas-nambo.png` |
| 126 | Puskesmas Poasia | `kop-puskesmas-poasia.png` |
| 118 | Puskesmas Mata | `kop-puskesmas-mata.png` |
| 123 | Puskesmas Wua-wua | `kop-puskesmas-wua-wua.png` |
| 114 | UPTD Puskesmas Abeli | `kop-puskesmas-abeli.png` |
| 124 | UPTD Puskesmas Benu-benua | `kop-puskesmas-benu-benua.png` |
| 1 | Badan Keuangan dan Aset Daerah | `kop-bkad.png` |
| 28 | Badan Penanggulangan Bencana Daerah | `kop-bpbd.png` |
| 7 | Badan Perencanaan Pembangunan Daerah | `kop-bappeda.png` |
| 25 | Dinas Kesehatan | `kop-dinkes.png` |
| 29 | Dinas Ketahanan Pangan | `kop-dinas-pangan.png` |
| 36 | Dinas Komunikasi dan Informatika | `kop-dinas-kominfo.png` |
| 5 | Dinas Pemadam Kebakaran dan Penyelamatan | `kop-dinas-damkar.png` |
| 11 | Dinas Pemberdayaan Perempuan dan Perlindungan Anak Kota Kendari | `kop-dinas-dp3a.png` |
| 218 | Dinas Pemuda dan Olahraga Kota Kendari | `kop-dinas-dispora.png` |
| 39 | Dinas Penanaman Modal dan Pelayanan Terpadu Satu Pintu | `kop-dinas-dpmptsp.png` |
| 6 | Dinas Perumahan, Kawasan Permukiman dan Pertanahan | `kop-dinas-perumahan.png` |
| 12 | Dinas Sosial | `kop-dinas-sosial.png` |
| 48 | Inspektorat | `kop-inspektorat.png` |
| 18 | Kecamatan Mandonga | `kop-kecamatan-mandonga.png` |
| 127 | Puskesmas Lepo-lepo | `kop-puskesmas-lepo-lepo.png` (format terbaru 23 Nov 2026: 5 baris, font Kanit; belum dipasang ulang di database) |
| 121 | Puskesmas Perumnas | `kop-puskesmas-perumnas.png` |
| 122 | Puskesmas Puuwatu | `kop-puskesmas-puuwatu.png` |
| 217 | RSUD Antero Hamra | `kop-rsud-antero-hamra.png` |
| 26 | Rumah Sakit Umum Daerah Kota Kendari | `kop-rsud-kota-kendari.png` |
| 2 | Sekretariat DPRD | `kop-sekretariat-dprd.png + kop-anggota-dprd.png` |
| 3 | Sekretariat Daerah | `kop-sekretariat-daerah.png` |
| 125 | UPTD Puskesmas Kemaraya | `kop-puskesmas-kemaraya.png` |
| 117 | UPTD Puskesmas Labibia | `kop-puskesmas-labibia.png` |

Catatan: database lokal untuk Dinas Pemuda dan Olahraga Kota Kendari, Dinas Sosial, Kecamatan Mandonga, UPTD Puskesmas Labibia menunjuk ke file yang tidak ada di lokal (sama seperti bagian 2). Versi HD-nya tetap ada di `kop-surat/`.
