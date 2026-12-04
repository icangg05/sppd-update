<!DOCTYPE html>
<html>

<head>
	<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
	<title>{{ 'SPT | ' . config('app.name') }}</title>
	<style>
		@page {
			/* margin-bottom diperbesar untuk ruang footer tetap (fixed) di tiap halaman. */
			margin: 1cm 2.5cm 2.2cm 2.5cm;
			size: 21.5cm 33cm;
		}

		body {
			font-family: 'Times New Roman', Times, serif;
			line-height: 1.5;
			font-size: 10pt;
			color: #000;
		}

		table {
			border-collapse: collapse;
		}

		.title {
			text-align: center;
			text-decoration: underline;
			font-weight: bold;
			font-size: 16pt;
			text-transform: uppercase;
		}

		.subtitle-left {
			text-align: left;
			margin-left: 179px;
		}

		.data-table {
			width: 100%;
			border: 1px solid #000;
			font-size: 9pt;
		}

		.data-table th,
		.data-table td {
			border: 1px solid #000;
			padding: 2.5px 8px;
		}

		.data-table th {
			background: #f5f5f5;
			font-weight: bold;
			text-align: center;
			font-size: 10pt;
		}

		/* Cegah satu baris peserta terpotong saat pindah halaman. */
		.data-table tr {
			page-break-inside: avoid;
		}

		/* Tanda tangan + tembusan satu paket yang tidak boleh terpotong: bila tidak muat, keduanya
		   pindah bersama ke halaman berikutnya, sehingga tembusan tidak pernah tertinggal sendirian.
		   Kalimat "Demikian" sengaja di luar paket (pilihan user 2026-11-17); jumlah halaman sama. */
		.closing-block {
			page-break-inside: avoid;
		}

		/* Tabel, bukan float: float di Dompdf tidak stabil saat blok pindah halaman. */
		.signature-table {
			width: 100%;
			margin-top: 25px;
		}

		.signature-table td {
			padding: 0;
			vertical-align: top;
		}

		/* Label & titik dua sejajar baris pertama saat nama tempat panjang (lebih dari satu baris). */
		.waktu-tempat-table td {
			vertical-align: top;
		}

		/* Footer dokumen: gaya lebih halus (abu-abu) khas footer dokumen,
		   position fixed => diulang Dompdf di SETIAP halaman. */
		.footer-note {
			position: fixed;
			bottom: -65px;
			left: 0;
			right: 0;
			font-size: 8pt;
			color: #6b7280;
			font-family: Arial, Helvetica, sans-serif;
		}
	</style>
</head>

<body>
	@php
		$dasar = [
		    'Perda Kota Kendari No. 09 Tahun 2025 tentang APBD Kota Kendari tahun 2026;',
		    'Peraturan Tata Tertib Dewan Perwakilan Rakyat Daerah Kota Kendari;',
		    'Program Kerja DPRD Kota Kendari tahun 2026;',
		    'DPA-SKPD Sekretariat DPRD Kota Kendari;',
		];
	@endphp

	<div style="text-align: center; margin-bottom: 16px;">
		<img src="{{ storage_path('app/public/' . $pdfData['letterhead_url']) }}" style="width: 103%; height: auto;">
	</div>

	<div class="title">SURAT PERINTAH TUGAS</div>
	<div class="subtitle-left">NOMOR : {{ $sppd->document_number ?? '' }}</div>

	<div style="margin-top: 15px; line-height: 1.7;">
		<ol style="padding-left: 1.2rem; margin: 0;">

			<li style="margin-bottom: 15px;">
				Dasar :<br />
				<ol style="list-style: lower-alpha; padding-left: 1.2rem; margin: 0;">
					@foreach ($dasar as $item)
						<li>{{ $item }}</li>
					@endforeach
				</ol>
				<p style="margin-top: 5px;">
					Menugaskan Kepada Anggota DPRD Kota Kendari yang tercantum namanya di bawah ini:
				</p>
				<table class="data-table" style="margin-top: 10px; margin-bottom: 10px;">
					<thead>
						<tr>
							<th style="width: 5px;">No.</th>
							<th style="width: 200px;">Nama</th>
							<th>Jabatan</th>
							<th style="width: 70px;">Ket</th>
						</tr>
					</thead>
					<tbody>
						{{-- Fallback bila pemanggil lupa mengirim $participants (mis. draft TTE sebelum 16 Nov 2026). --}}
						@foreach ($participants ?? $sppd->sptDprdParticipants() as $index => $participant)
							<tr>
								<td style="text-align: center;">{{ $index + 1 }}.</td>
								<td>{{ $participant['name'] }}</td>
								<td style="text-transform: uppercase;">{{ $participant['jabatan'] }}</td>
								<td></td>
							</tr>
						@endforeach
					</tbody>
				</table>
			</li>

			<li style="margin-bottom: 15px;">
				Tujuan Perintah Tugas :
				<div style="text-align: justify;">{{ $sppd->purpose }}</div>
			</li>

			<li style="margin-bottom: 15px;">
				Waktu dan Tempat Pelaksanaan :<br />
				<table class="waktu-tempat-table">
					<tr>
						<td style="width: 90px;">Hari/Tanggal</td>
						<td style="padding: 0 10px;">:</td>
						{{-- Perjalanan satu hari tidak memakai "s/d": "Selama 1 hari, pada tanggal ...". --}}
						@php
							$mulai = \Carbon\Carbon::parse($sppd->start_date);
							$selesai = \Carbon\Carbon::parse($sppd->end_date);
						@endphp
						<td>{{ $mulai->isSameDay($selesai)
							? 'Selama 1 hari, pada tanggal ' . $mulai->translatedFormat('j F Y') . '.'
							: 'Selama ' . $pdfData['duration'] . ' hari dari tanggal ' . $mulai->translatedFormat('j F Y') . ' s/d ' . $selesai->translatedFormat('j F Y') . '.' }}</td>
					</tr>
					<tr>
						<td style="width: 90px;">Tempat</td>
						<td style="padding: 0 10px;">:</td>
						{{-- Nama tempat yang diketik manual, bukan nama kabupaten/kota; banyak tujuan cukup dipisah koma. --}}
						<td>{{ $sppd->destinations->pluck('full_address')->filter()->implode(', ') . '.' }}</td>
					</tr>
				</table>
			</li>

		</ol>
	</div>

	<div style="line-height: 1.7; text-align: justify;">
		Demikian Surat Perintah Tugas ini diberikan untuk dilaksanakan dengan penuh rasa tanggung jawab dan
		apabila Surat Perintah Tugas ini tidak dijalankan sesuai aturan Perundang-Undangan yang berlaku, maka yang
		bersangkutan dan/atau penerima Surat Perintah Tugas ini yang akan bertanggung jawab.
	</div>

	{{-- Tanda tangan + tembusan tidak boleh terpotong (lihat .closing-block). --}}
	<div class="closing-block">
		<table class="signature-table">
			<tr>
				<td></td>
				<td style="width: 270px; text-align: left;">
					<div>Kendari,
						{{ \Carbon\Carbon::parse($sppd->spt_date)->translatedFormat('j F Y') }}
					</div>
					<div style="text-transform: uppercase;">{{ $pdfData['approver_role'] ?? 'KETUA DPRD KOTA KENDARI' }}</div>
					@if ($pdfData['is_approved'] && $pdfData['qr_image'])
						<div style="margin-top: 11px;">
							<img src="{{ $pdfData['qr_image'] }}" style="width: 65px;">
						</div>
					@else
						<div style="height: 70px;"></div>
					@endif
					<p style="margin-top: 3px; line-height: 1.8;">
						{{-- Nama satu baris walaupun panjang (permintaan OPD); kolom kiri yang kosong menyesuaikan. --}}
						<span style="font-weight: bold; text-decoration: underline; white-space: nowrap;">{{ $pdfData['approver_name'] }}</span>
						@if ($pdfData['approver_nip'])
							<br>
							{{-- Penandatangan tanpa pangkat/golongan: barisnya tidak dicetak. --}}
							@if ($approverPangkat = \App\Models\Rank::pangkatGolongan($pdfData['approver_rank'] ?? null, $pdfData['approver_group'] ?? null))
								<span>
									{{ $approverPangkat }} <br>
								</span>
							@endif
							<span>
								NIP. {{ $pdfData['approver_nip'] }}
							</span>
						@endif
					</p>
				</td>
			</tr>
		</table>

		<div style="margin-top: 25px; font-size: 10pt;">
			<div>Tembusan Yth:</div>
			<ol style="margin: 0; padding-left: 20px;">
				<li>Walikota Kendari</li>
				<li>Arsip</li>
			</ol>
		</div>
	</div>

	<footer class="footer-note">
		<div style="font-style: italic; margin-bottom: 6px; text-align: center;">
			Tidak Menerima Gratifikasi Dalam Bentuk Apapun Selama Pelaksanaan Tugas
		</div>
		<div style="border-top: 1px solid #d1d5db; margin: 4px 0;"></div>
		<div style="font-style: italic; margin-top: 5px; text-align: right;">
			@include('exports.partials.tte-footer-note')
		</div>
	</footer>

</body>

</html>
