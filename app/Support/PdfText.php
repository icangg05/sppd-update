<?php

namespace App\Support;

use Dompdf\Dompdf;
use Dompdf\FontMetrics;

/**
 * Ukuran teks di PDF (dompdf), diukur dengan metrik font dompdf sendiri sehingga sama dengan hasil cetak.
 *
 * Dipakai untuk nama penanda tangan: nama selalu satu baris walaupun panjang (permintaan OPD, 2026-12-01)
 * dan tidak boleh mepet ke kolom tanda tangan di sebelahnya. Lihat signerColumns().
 */
final class PdfText
{
    /** Lebar kertas dokumen (21,5 cm; @page size di template exports). */
    public const PAGE_WIDTH_CM = 21.5;

    /** Jarak minimal (pt, ± 5 mm) antara ujung nama dan batas kanan kolomnya. */
    public const SIGNER_NAME_GAP = 14.0;

    private static ?FontMetrics $metrics = null;

    public static function cm(float $cm): float
    {
        return $cm * 72 / 2.54;
    }

    /** Lebar area isi (pt) halaman 21,5 cm dengan margin kiri & kanan masing-masing $marginCm. */
    public static function contentWidth(float $marginCm): float
    {
        return self::cm(self::PAGE_WIDTH_CM - 2 * $marginCm);
    }

    /** Lebar teks (pt) dalam Times (font template exports) pada ukuran $size pt. */
    public static function width(string $text, float $size, bool $bold = true): float
    {
        $metrics = self::$metrics ??= (new Dompdf)->getFontMetrics();

        return (float) $metrics->getTextWidth($text, $metrics->getFont('times', $bold ? 'bold' : 'normal'), $size);
    }

    /**
     * Lebar kolom & ukuran huruf nama untuk satu baris tabel tanda tangan, agar setiap nama muat satu baris
     * dengan jarak SIGNER_NAME_GAP ke kolom sebelahnya.
     *
     * 1. Semua nama muat pada ukuran asal: kolom tetap selebar pembagian asal ($fractions); kolom yang namanya
     *    lebih panjang dilebarkan secukupnya, diambil dari sisa ruang kolom lain (sebanding sisanya).
     * 2. Tidak muat: nama terpanjang diperkecil bersama sampai lebarnya sama (water-filling), nama pendek
     *    tetap ukuran asal; kolom selebar namanya ditambah jarak.
     *
     * @param  array<int, ?string>  $names  nama per kolom, kiri ke kanan
     * @param  float  $tableWidth  lebar tabel tanda tangan (pt)
     * @param  array<int, float>|null  $fractions  pembagian kolom asal (jumlah 1); null = sama rata
     * @return list<array{percent: float, size: float}> lebar kolom (% lebar tabel) & ukuran huruf nama (pt)
     */
    public static function signerColumns(array $names, float $tableWidth, ?array $fractions = null, float $size = 9.0): array
    {
        $names = array_values($names);
        $count = count($names);
        $fractions = array_values($fractions ?? array_fill(0, $count, 1 / $count));
        $gap = self::SIGNER_NAME_GAP;

        $text = array_map(fn (?string $name) => self::width(trim((string) $name), $size), $names);
        $need = array_map(fn (float $width) => $width + $gap, $text);
        $base = array_map(fn (float $fraction) => $tableWidth * $fraction, $fractions);
        $sizes = array_fill(0, $count, $size);

        if (array_sum($need) <= $tableWidth) {
            $surplus = array_map(fn (float $b, float $n) => max(0, $b - $n), $base, $need);
            $deficit = array_sum(array_map(fn (float $b, float $n) => max(0, $n - $b), $base, $need));
            $totalSurplus = array_sum($surplus);
            $widths = array_map(
                fn (int $i) => $need[$i] > $base[$i]
                    ? $need[$i]
                    : $base[$i] - ($totalSurplus > 0 ? $deficit * $surplus[$i] / $totalSurplus : 0),
                range(0, $count - 1),
            );
        } else {
            $cap = self::waterLevel($text, $tableWidth - $count * $gap);
            $widths = array_map(fn (float $width) => min($width, $cap) + $gap, $text);
            foreach ($text as $i => $width) {
                if ($width > $cap) {
                    $sizes[$i] = floor($size * $cap / $width * 10) / 10;
                }
            }
        }

        return array_map(
            fn (float $width, float $fontSize) => ['percent' => round($width / $tableWidth * 100, 3), 'size' => $fontSize],
            $widths,
            $sizes,
        );
    }

    /** Batas lebar C sehingga jumlah min(lebar, C) = $available. */
    private static function waterLevel(array $widths, float $available): float
    {
        sort($widths);
        $remaining = count($widths);
        foreach ($widths as $width) {
            if ($width * $remaining >= $available) {
                break;
            }
            $available -= $width;
            $remaining--;
        }

        return $available / max(1, $remaining);
    }
}
