@php
	// Data pegawai yang dicetak: beku sejak SPPD disetujui (lihat SppdRequest::personFor).
	$person = $sppd->personFor($user);

	// Membuat closure untuk mengubah angka menjadi romawi
	$toRoman = function ($number) {
	    $map = [
	        'M' => 1000,
	        'CM' => 900,
	        'D' => 500,
	        'CD' => 400,
	        'C' => 100,
	        'XC' => 90,
	        'L' => 50,
	        'XL' => 40,
	        'X' => 10,
	        'IX' => 9,
	        'V' => 5,
	        'IV' => 4,
	        'I' => 1,
	    ];
	    $returnValue = '';
	    while ($number > 0) {
	        foreach ($map as $roman => $int) {
	            if ($number >= $int) {
	                $number -= $int;
	                $returnValue .= $roman;
	                break;
	            }
	        }
	    }
	    return $returnValue;
	};
@endphp

<!DOCTYPE html>
<html>

<head>
	<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
	<title>{{ config('app.name') }}</title>
	<style>
		@page {
			margin: 0.7cm 1cm;
			size: 33cm 24.14cm;
		}

		body {
			font-family: Arial, Helvetica, sans-serif;
			font-size: 9pt;
			line-height: 1.2;
			color: #000;
		}

		.container {
			width: 100%;
			clear: both;
		}

		.left-column {
			width: 54%;
			float: left;
		}

		.right-column {
			padding-top: 8px;
			width: 44%;
			float: right;
			padding-left: 1%;
		}

		.header-table {
			width: 100%;
		}

		.logo {
			width: 45px;
		}

		.title {
			text-align: center;
			font-weight: bold;
			font-size: 9pt;
			margin: 8px 0;
			margin-bottom: 14px;
			text-decoration: underline;
		}

		.main-table {
			width: 100%;
			border-collapse: collapse;
			margin-bottom: 10px;
			font-size: 7pt;
		}

		.main-table th,
		.main-table td {
			border: 1px solid #000;
			padding: 1px 4px;
			vertical-align: top;
		}

		/* Poin a./b./c.: huruf di kolom selebar tetap, isian panjang turun baris sejajar dengan
		   teksnya (indentasi gantung), bukan kembali ke bawah huruf. Baris <br> di dalamnya ikut sejajar. */
		.pt {
			padding-left: 10pt;
			text-indent: -10pt;
		}

		.pt .lt {
			display: inline-block;
			width: 10pt;
			text-indent: 0;
			vertical-align: top;
		}

		/* Satu nomor yang dipecah per poin (baris 6, 7, 9): tiap poin satu <tr> agar label kiri
		   dan isian kanan tetap sejajar walau isian turun baris. Garis & jarak antar-poin dihapus
		   supaya tampak seperti satu sel. */
		.main-table tr.sub-first td.sub {
			border-bottom: none;
			padding-bottom: 0;
		}

		.main-table tr.sub-mid td.sub {
			border-top: none;
			border-bottom: none;
			padding-top: 0;
			padding-bottom: 0;
		}

		.main-table tr.sub-last td.sub {
			border-top: none;
			padding-top: 0;
		}

		.no-col {
			width: 20px;
			text-align: center;
		}

		.label-col {
			width: 180px;
		}

		.signature-section {
			width: 100%;
			margin-top: 20px;
			font-size: 7pt;
		}

		.sig-box {
			float: right;
			width: 307px;
			text-align: left;
		}

		.clear {
			clear: both;
		}

		/* Back Page Styles */
		.back-table {
			width: 100%;
			border-collapse: collapse;
		}

		.back-table td {
			border: 1px solid #000;
			width: 50%;
			padding: 1px;
			vertical-align: top;
			font-size: 7pt;
		}

		.table-right tr,
		.table-right td {
			border: none;
			padding: 0;
		}

		/* Kotak tanda tangan II-V: baris keterangan (Tiba di, Pada Tanggal, Jabatan, ...) dirapatkan
		   agar ruang tanda tangan & nama di atas garis lebih lega. Jarak mendatar 2px (bawaan dompdf)
		   dipertahankan supaya kolom tetap sejajar dengan baris I dan VI. */
		.sign-box {
			border-spacing: 2px 0;
			margin-top: 2px;
		}

		.sign-box td {
			line-height: 1.1;
		}

		.bline {
			border: 1px solid red !important;
		}
	</style>
</head>

<body>
	<div class="container">
		<!-- FRONT PAGE (LEFT COLUMN) -->
		{{-- Render ukur App\Support\SppdPdf hanya butuh halaman belakang; halaman depan
		     (kop surat dsb.) dilewati agar lebih cepat. Kedua kolom float sehingga posisi
		     halaman belakang tidak bergantung pada isi halaman depan. --}}
		<div class="left-column">
			@if (empty($measureBackOnly))
			{{-- Kop gambar diberi jarak kiri-kanan agar tidak terlalu rapat ke tepi kertas. --}}
			<div class="header-container"
				style="{{ !empty($pdfData['letterhead_url']) && \Illuminate\Support\Str::contains($pdfData['letterhead_url'], '/') ? 'border-bottom: none; margin-bottom: 0; padding: 0 14px;' : 'border-bottom: 2px solid #000; padding-bottom: 3px; margin-bottom: 8px;' }}">
				@if (!empty($pdfData['letterhead_url']) && \Illuminate\Support\Str::contains($pdfData['letterhead_url'], '/'))
					<img src="{{ storage_path('app/public/' . $pdfData['letterhead_url']) }}" style="width: 100%; height: auto;">
				@else
					<table class="header-table" style="border-bottom: none; margin-bottom: 0;">
						<tr>
							<td class="logo">
								<img src="{{ public_path('images/logo-pemkot.png') }}" style="width: 100%;">
							</td>
							<td style="text-align: center;">
								<div style="font-size: 14pt; font-weight: bold;">PEMERINTAH KOTA KENDARI</div>
								<div style="font-size: 20pt; font-weight: bold; text-transform: uppercase;">{{ $sppd->documentDepartmentFor($user)?->getRootDepartment()?->name }}</div>
								<div style="font-size: 7pt;">{{ $sppd->documentDepartmentFor($user)?->getRootDepartment()?->address ?? 'Jl. Drs. H. Abd Silondae No. 8 Kendari' }}</div>
							</td>
						</tr>
					</table>
				@endif
			</div>

			<div style="float: right; width: {{ $sppd->document_number ? '195' : '150' }}px; font-size: 7pt; margin-top: 10px;">
				<table style="width: 100%;">
					<tr>
						<td style="padding: 0 0; width: 60px;">Lampiran</td>
						<td style="padding: 0 0;">:</td>
						<td style="padding: 0 0;"></td>
					</tr>
					<tr>
						<td style="padding: 0; width: 60px;">Lembar Ke</td>
						<td style="padding: 0;">:</td>
						<td style="padding: 0;">I, II, III, IV</td>
					</tr>
					<tr>
						<td style="padding: 0 0; width: 60px;">Kode No</td>
						<td style="padding: 0 0;">:</td>
						<td style="padding: 0 0;"></td>
					</tr>
					<tr>
						<td style="padding: 0 0; width: 60px;">Nomor</td>
						<td style="padding: 0 0;">:</td>
						<td style="padding: 0 0;">{{ $sppd->document_number }}</td>
					</tr>
				</table>
			</div>
			<div class="clear"></div>

			<div class="title">SURAT PERINTAH PERJALANAN DINAS (SPPD)</div>

			<table class="main-table">
				<tr>
					<td style="width: 1%; text-align: center;">1.</td>
					<td style="width: 46%">Pejabat berwenang yang memberi perintah</td>
					<td style="width: 54%">
						{{ App\Helpers\SmartTitle::convert($pdfData['approver_role'] ?? 'Kepala Dinas') }}</td>
				</tr>
				<tr>
					<td style="width: 1%; text-align: center;">2.</td>
					<td>Nama Pegawai yang diperintahkan</td>
					<td>{{ $person->name }}</td>
				</tr>
				<tr>
					<td rowspan="3" style="width: 1%; text-align: center; vertical-align: top;">3.</td>
					<td style="width: 46%; border-bottom: none;">
						<div class="pt"><span class="lt">a. </span>Pangkat dan Golongan ruang gaji<br>menurut PP No. 5 Tahun 2024<br>dan PP No. 11 Tahun 2024</div>
					</td>
					<td style="width: 54%; border-bottom: none;">
						<div class="pt"><span class="lt">a. </span>{{ filled($person->rankName) || filled($person->rankGroup) ? $person->rankName . ' - ' . $person->rankGroup : '-' }}</div>
					</td>
				</tr>
				<tr>
					<td style="border-top: none; border-bottom: none;"><div class="pt"><span class="lt">b. </span>Jabatan / Instansi</div></td>
					<td style="border-top: none; border-bottom: none;">
						<div class="pt"><span class="lt">b. </span><span style="text-transform: uppercase">{{ $person->isDprdMember() ? $person->dprdJabatanLabel() : ($pdfData['travel_position'] ?: $person->jabatanLabel()) }}</span></div>
					</td>
				</tr>
				<tr>
					<td style="border-top: none;"><div class="pt"><span class="lt">c. </span>Tingkat Biaya Perjalanan Dinas</div></td>
					<td style="border-top: none;"><div class="pt"><span class="lt">c. </span>-</div></td>
				</tr>
				<tr>
					<td style="width: 1%; text-align: center;">4.</td>
					<td>Maksud Perjalanan Dinas</td>
					<td style="text-align: justify;">{{ $sppd->purpose }}</td>
				</tr>
				<tr>
					<td style="width: 1%; text-align: center;">5.</td>
					<td>Alat angkutan yang dipergunakan</td>
					<td>{{ $sppd->transport_name }}</td>
				</tr>
				<tr class="sub-first">
					<td rowspan="2" style="width: 1%; text-align: center;">6.</td>
					<td class="sub"><div class="pt"><span class="lt">a. </span>Tempat Berangkat</div></td>
					<td class="sub"><div class="pt"><span class="lt">a. </span>{{ $sppd->departure_place ?? '-' }}</div></td>
				</tr>
				<tr class="sub-last">
					<td class="sub"><div class="pt"><span class="lt">b. </span>Tempat Tujuan</div></td>
					{{-- Tujuan luar negeri sudah memuat koma ("Alamat, Kota, Negara"), jadi antartujuan dipisah titik koma. --}}
					<td class="sub"><div class="pt"><span class="lt">b. </span>{{ $sppd->destinations->pluck('full_address')->filter()->implode($sppd->domain === \App\Enums\SppdDomain::LUAR_NEGERI ? '; ' : ', ') }}</div></td>
				</tr>
				<tr class="sub-first">
					<td rowspan="3" style="width: 1%; text-align: center;">7.</td>
					<td class="sub"><div class="pt"><span class="lt">a. </span>Lamanya Perjalanan Dinas</div></td>
					<td class="sub"><div class="pt"><span class="lt">a. </span>{{ $pdfData['duration'] }} Hari</div></td>
				</tr>
				<tr class="sub-mid">
					<td class="sub"><div class="pt"><span class="lt">b. </span>Tanggal berangkat</div></td>
					<td class="sub"><div class="pt"><span class="lt">b. </span>{{ \Carbon\Carbon::parse($sppd->start_date)->translatedFormat('d F Y') }}</div></td>
				</tr>
				<tr class="sub-last">
					<td class="sub"><div class="pt"><span class="lt">c. </span>Tanggal harus kembali</div></td>
					<td class="sub"><div class="pt"><span class="lt">c. </span>{{ \Carbon\Carbon::parse($sppd->end_date)->translatedFormat('d F Y') }}</div></td>
				</tr>
				<tr>
					<td style="width: 1%; text-align: center;">8.</td>
					<td>Pengikut</td>
					<td>
						Keterangan
					</td>
				</tr>
				<tr class="sub-first">
					<td rowspan="3" style="width: 1%; text-align: center;">9.</td>
					<td class="sub">Pembebanan Anggaran</td>
					<td class="sub"></td>
				</tr>
				<tr class="sub-mid">
					<td class="sub"><div class="pt"><span class="lt">a. </span>Instansi</div></td>
					<td class="sub"><div class="pt"><span class="lt">a. </span>{{ $sppd->documentDepartmentFor($user)?->name }}</div></td>
				</tr>
				<tr class="sub-last">
					<td class="sub"><div class="pt"><span class="lt">b. </span>Mata Anggaran</div></td>
					<td class="sub"><div class="pt"><span class="lt">b. </span>{{ $sppd->budget->account_code ?? '-' }}<br>{{ $sppd->budget->source }}</div></td>
				</tr>
				<tr>
					<td style="width: 1%; text-align: center;">10.</td>
					<td>Keterangan lain-lain</td>
					<td>-</td>
				</tr>
			</table>

			<div class="signature-section">
				<div class="sig-box">
					<table>
						<tr>
							<td style="padding: 0.5px 0; width: 120px;">Dikeluarkan di</td>
							<td style="padding: 0.5px 0;">: Kendari</td>
						</tr>
						<tr>
							<td style="padding: 0.5px 0; width: 120px;">Tanggal</td>
							<td style="padding: 0.5px 0;">: {{ $sppd->sppd_date->translatedFormat('d F Y') }}</td>
						</tr>
						<tr>
							<td style="padding: 3px 0; text-transform: uppercase;" colspan="2">
								{{ $pdfData['approver_role'] }}
							</td>
						</tr>
						<tr>
							<td style="padding: {{ $pdfData['is_approved'] && $pdfData['qr_image'] ? '2px' : '30px' }} 0;" colspan="2">
								@if ($pdfData['is_approved'] && $pdfData['qr_image'])
									<div style="margin-top: 2px;">
										<img src="{{ $pdfData['qr_image'] }}">
									</div>
								@endif
							</td>
						</tr>
						<tr>
							<td style="padding: 3px 0 0 0; font-weight: bold; text-decoration: underline;"
								colspan="2">
								{{ $pdfData['approver_name'] }}
							</td>
						</tr>
						@if ($pdfData['approver_nip'])
							<tr>
								<td style="padding: 0;" colspan="2">
									{{ $pdfData['approver_rank'] }}, Gol. {{ $pdfData['approver_group'] }}
								</td>
							</tr>
							<tr>
								<td style="padding: 0;" colspan="2">
									NIP. {{ $pdfData['approver_nip'] }}
								</td>
							</tr>
						@endif
					</table>
				</div>
			</div>
			@endif
		</div>

		<!-- BACK PAGE (RIGHT COLUMN) -->
		<div class="right-column">
			<table class="back-table">
				<!-- Baris I -->
				{{-- Kolom label/titik dua/isian dibuat tetap (sama dengan baris II-V). Tanpa itu,
				     jabatan panjang (colspan) melebarkan kolom label dan tanggal ikut patah baris. --}}
				<tr>
					<td></td>
					<td>
						<table class="table-right" style="width: 100%;">
							<tr>
								<td style="width: 14px;">I.</td>
								<td style="width: 96px;">Berangkat dari <br>(Tempat Kedudukan)</td>
								<td style="width: 6px;">:</td>
								<td>Kendari</td>
							</tr>
							<tr>
								<td style="width: 14px;"></td>
								<td>Pada Tanggal</td>
								<td>:</td>
								<td>{{ \Carbon\Carbon::parse($sppd->start_date)->translatedFormat('d F Y') }}</td>
							</tr>
							<tr>
								<td style="width: 14px;"></td>
								<td colspan="3" style="text-transform: uppercase; padding: 3px 0;">
									{{ $pdfData['approver_role'] }}</td>
							</tr>
							<tr>
								<td style="width: 14px;"></td>
								<td colspan="3" style="padding: {{ $pdfData['is_approved'] && $pdfData['qr_image'] ? '2px' : '25px' }} 0;">
									@if ($pdfData['is_approved'] && $pdfData['qr_image'])
										<img src="{{ $pdfData['qr_image'] }}">
									@endif
								</td>
							</tr>
							<tr>
								<td style="width: 14px;"></td>
								<td colspan="3" style="text-decoration: underline; font-weight: bold;">
									{{ $pdfData['approver_name'] }}</td>
							</tr>
							@if ($pdfData['approver_nip'])
								<tr>
									<td style="width: 14px;"></td>
									<td colspan="3">
										NIP. {{ $pdfData['approver_nip'] }}</td>
								</tr>
							@endif
						</table>
					</td>
				</tr>

				<!-- Baris II - V (Dinamis berdasarkan destinasi, maks 4 tujuan) -->
				{{-- Perjalanan dalam daerah: dari tempat kedudukan (I) langsung berakhir di
				     tempat kedudukan (VI), jadi baris II-V dikosongkan (template saja). --}}
				{{-- Tinggi kotak tanda tangan II-V diisi App\Support\SppdPdf agar tabel mengisi sisa
				     ruang sampai di atas footer (jabatan 1 baris atau lebih). 92px = nilai aman bila
				     view dirender langsung tanpa pengukuran.
				     Garis nama berjarak $signLineBottom px dari dasar kotak: nama ditulis di atas garis,
				     NIP di bawahnya (permintaan APIP agar ruang NIP tulisan tangan tidak terhimpit). --}}
				@php
					$isDalamDaerah = $sppd->domain === \App\Enums\SppdDomain::DALAM_DAERAH;
					$signBoxHeight = $signBoxHeight ?? 92;
					$signLineBottom = \App\Support\SppdPdf::SIGN_LINE_BOTTOM;
				@endphp
				@for ($i = 2; $i <= 5; $i++)
					@php
						$destIndex = $i - 2; // index 0 = destinasi pertama (untuk baris II)
						$dest = $isDalamDaerah ? null : $sppd->destinations->get($destIndex);
						$nextDest = $isDalamDaerah ? null : $sppd->destinations->get($destIndex + 1);
					@endphp
					{{-- Titik dua punya kolom sendiri agar isian yang panjang (mis. "Kota, Negara")
					     turun baris tetap sejajar dengan awal teks, bukan di bawah titik dua. --}}
					<tr>
						<td style="height: {{ $signBoxHeight }}px; position: relative;">
							<table class="table-right sign-box">
								<tr>
									<td style="width: 14px;">{{ $toRoman($i) }}.</td>
									<td style="width: 96px;">Tiba di</td>
									<td style="width: 6px;">:</td>
									<td>{{ $dest?->place_name ?? '' }}</td>
								</tr>
								<tr>
									<td style="width: 14px;"></td>
									<td>Pada Tanggal</td>
									<td>:</td>
									<td>
										@if ($dest && $i == 2)
											{{ \Carbon\Carbon::parse($sppd->start_date)->translatedFormat('d F Y') }}
										@endif
									</td>
								</tr>
								<tr>
									<td style="width: 14px;"></td>
									<td>Jabatan</td>
									<td>:</td>
									<td></td>
								</tr>
								<tr>
									<td style="width: 14px;"></td>
									<td colspan="3">
										<div style="width: 75%; height: 0.5px; background: black; position: absolute; bottom: {{ $signLineBottom }}px;"></div>
									</td>
								</tr>
							</table>
						</td>
						<td style="height: {{ $signBoxHeight }}px; position: relative;">
							<table class="table-right sign-box">
								<tr>
									<td style="width: 14px;"></td>
									<td style="width: 96px;">Berangkat dari</td>
									<td style="width: 6px;">:</td>
									<td>{{ $dest?->place_name ?? '' }}</td>
								</tr>
								<tr>
									<td style="width: 14px;"></td>
									<td>Ke</td>
									<td>:</td>
									<td>{{ $nextDest?->place_name ?? '' }}</td>
								</tr>
								<tr>
									<td style="width: 14px;"></td>
									<td>Pada Tanggal</td>
									<td>:</td>
									<td></td>
								</tr>
								<tr>
									<td style="width: 14px;"></td>
									<td>Jabatan</td>
									<td>:</td>
									<td></td>
								</tr>
								<tr>
									<td style="width: 14px;"></td>
									<td colspan="3">
										<div style="width: 75%; height: 0.5px; background: black; position: absolute; bottom: {{ $signLineBottom }}px;"></div>
									</td>
								</tr>
							</table>
						</td>
					</tr>
				@endfor

				<!-- Baris VI -->
				{{-- Dipecah dua baris tabel tanpa garis di antaranya: bagian atas (Tiba di | Telah
				     diperiksa) lalu blok tanda tangan. Dengan begitu blok tanda tangan kiri dan kanan
				     selalu mulai di ketinggian yang sama, sehingga nama tetap sejajar walau nama
				     jabatan lebih dari satu baris. --}}
				<tr>
					<td style="border-bottom-style: hidden;">
						<table class="table-right" style="width: 100%;">
							<tr>
								<td style="width: 14px;">VI.</td>
								<td style="width: 96px;">Tiba di <br>(Tempat Kedudukan)</td>
								<td style="width: 6px;">:</td>
								<td>Kendari</td>
							</tr>
							<tr>
								<td style="width: 14px;"></td>
								<td>Pada Tanggal</td>
								<td>:</td>
								<td>{{ \Carbon\Carbon::parse($sppd->end_date)->translatedFormat('d F Y') }}</td>
							</tr>
						</table>
					</td>
					<td style="border-bottom-style: hidden; text-align: justify;">
						Telah diperiksa dengan keterangan bahwa perjalanan tersebut di atas telah benar dilakukan atas perintahnya
						semata-mata untuk kepentingan jabatan dalam waktu yang sesingkat-singkatnya.
					</td>
				</tr>
				<tr>
					@for ($side = 0; $side < 2; $side++)
						<td>
							<table class="table-right" style="width: 100%;">
								<tr>
									<td style="width: 14px;"></td>
									<td style="padding: 6px 0 0 0;">
										Pejabat yang memberi perintah<br>
										<span style="text-transform: uppercase;">{{ $pdfData['approver_role'] }}</span>
									</td>
								</tr>
								<tr>
									<td style="width: 14px;"></td>
									<td style="padding: 25px 0;"></td>
								</tr>
								<tr>
									<td style="width: 14px;"></td>
									<td style="text-decoration: underline; font-weight: bold;">
										{{ $pdfData['approver_name'] }}</td>
								</tr>
								@if ($pdfData['approver_nip'])
									<tr>
										<td style="width: 14px;"></td>
										<td>NIP. {{ $pdfData['approver_nip'] }}</td>
									</tr>
								@endif
							</table>
						</td>
					@endfor
				</tr>

				<!-- Baris VII -->
				<tr>
					<td colspan="2">
						<table class="table-right">
							<tr>
								<td style="width: 14px;">VII.</td>
								<td style="width: 100%;">Keterangan Lain-lain</td>
							</tr>
						</table>
					</td>
				</tr>

				<!-- Baris VIII -->
				<tr>
					<td colspan="2">
						<table class="table-right">
							<tr>
								<td style="width: 14px;">VIII.</td>
								<td style="width: 100%;">PERHATIAN</td>
							</tr>
						</table>
					</td>
				</tr>
				<tr>
					<td colspan="2">
						<table class="table-right">
							<tr>
								<td style="width: 100%; text-align: justify;">
									Pejabat yang berwenang memberi SPPD pegawai yang melakukan
									Perjalanan Dinas, para
									pejabat yang mengesahkan tanggal berangkat/tiba, serta bendaharawan bertanggung jawab berdasarkan
									peraturan-peraturan Keuangan Negara, apabila Negara menderita rugi akibat kesalahan, kelalaian dan kealpaan
									(Lampiran SK. Menteri Keuangan tanggal 30-4-1974 Nomor B-296/MK/I/1974).</td>
							</tr>
						</table>
					</td>
				</tr>
			</table>
			{{-- Penanda akhir tabel belakang; posisinya diukur App\Support\SppdPdf. --}}
			<div id="sppd-back-end"></div>
		</div>
		<div class="clear"></div>
	</div>

	{{-- Footer dokumen: garis di atas, lalu teks gratifikasi (kiri) sejajar dengan
	     teks tanda tangan elektronik (kanan). Gaya selaras dengan cetak SPT. --}}
	<footer style="position: fixed; bottom: -8px; left: 0; right: 0; width: 100%; font-size: 8pt; color: #6b7280; font-family: Arial, Helvetica, sans-serif;">
		<div style="border-top: 1px solid #d1d5db; margin: 0 0 5px 0"></div>
		<table style="width: 100%; font-style: italic;">
			<tr>
				<td style="text-align: left;">
					Tidak Menerima Gratifikasi Dalam Bentuk Apapun Selama Pelaksanaan Tugas
				</td>
				<td style="text-align: right;">
					@include('exports.partials.tte-footer-note')
				</td>
			</tr>
		</table>
	</footer>
</body>

</html>
