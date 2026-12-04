{{-- Nama penanda tangan di PDF: selalu satu baris walaupun panjang (permintaan OPD). Ukuran huruf ($size, pt)
     dan lebar kolomnya dihitung App\Support\PdfText::signerColumns agar tidak mepet ke kolom sebelah. --}}
@props(['name', 'size' => 9])
<span style="font-weight: bold; text-decoration: underline; white-space: nowrap; font-size: {{ $size }}pt;">{{ $name }}</span>
