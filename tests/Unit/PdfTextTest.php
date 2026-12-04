<?php

namespace Tests\Unit;

use App\Support\PdfText;
use PHPUnit\Framework\TestCase;

/** Nama penanda tangan di PDF: satu baris, tidak mepet ke kolom sebelah (PdfText::signerColumns). */
class PdfTextTest extends TestCase
{
    private const KPA = 'Dr. Sri Yusnita, ST., MM., CGCAE., CGRE.';

    private const BENDAHARA = 'Gusti Ayu Putu Putri Satriadani, S.Tr.IP';

    private const PENERIMA = 'Susianti Hafid, SH., MM';

    /** Lebar isi kuitansi: 21,5 cm − 2 × 1,5 cm. */
    private function kuitansiWidth(): float
    {
        return PdfText::contentWidth(1.5);
    }

    /** Setiap nama muat di kolomnya dengan jarak SIGNER_NAME_GAP dan jumlah kolom = 100%. */
    private function assertFits(array $names, array $columns, float $tableWidth): void
    {
        $this->assertEqualsWithDelta(100, array_sum(array_column($columns, 'percent')), 0.01);
        foreach (array_values($names) as $i => $name) {
            $columnWidth = $tableWidth * $columns[$i]['percent'] / 100;
            $this->assertLessThanOrEqual(
                $columnWidth - PdfText::SIGNER_NAME_GAP + 0.01,
                PdfText::width($name, $columns[$i]['size']),
                "nama kolom {$i} mepet ke kolom sebelah",
            );
        }
    }

    public function test_kertas_21_5_cm(): void
    {
        $this->assertEqualsWithDelta(524.41, $this->kuitansiWidth(), 0.01);
    }

    public function test_nama_pendek_kolom_tetap_sama_rata(): void
    {
        $columns = PdfText::signerColumns(['Budi, SE', 'Ani', 'Susianti Hafid, SH., MM'], $this->kuitansiWidth());

        foreach ($columns as $column) {
            $this->assertSame(9.0, $column['size']);
            $this->assertEqualsWithDelta(33.333, $column['percent'], 0.01);
        }
    }

    public function test_kuitansi_inspektorat_tidak_mepet_dan_ukuran_huruf_sama(): void
    {
        // Kasus laporan OPD: nama KPA (± 172 pt) memenuhi kolom 1/3 (± 175 pt) sehingga menempel ke nama Bendahara.
        $names = [self::KPA, self::BENDAHARA, self::PENERIMA];
        $columns = PdfText::signerColumns($names, $this->kuitansiWidth());

        $this->assertSame([9.0, 9.0, 9.0], array_column($columns, 'size'), 'cukup kolom dilebarkan, huruf tidak diperkecil');
        $this->assertGreaterThan(33.34, $columns[0]['percent']);
        $this->assertLessThan(33.33, $columns[2]['percent'], 'kolom Yang Menerima (nama pendek) menyumbang ruang');
        $this->assertFits($names, $columns, $this->kuitansiWidth());
    }

    public function test_nama_sangat_panjang_diperkecil_hanya_yang_panjang(): void
    {
        // Nama kotor di data pegawai (± 332 pt pada 9 pt): tiga kolom tak cukup tanpa memperkecil.
        $long = 'HERIBIRTUS AGUSTRIYANTO, SKM.,M.Kes ( Kasi Pelayanan Kesehatan Primer )';
        $names = [$long, self::BENDAHARA, self::PENERIMA];
        $columns = PdfText::signerColumns($names, $this->kuitansiWidth());

        $this->assertLessThan(9.0, $columns[0]['size']);
        $this->assertGreaterThan(6.0, $columns[0]['size']);
        $this->assertSame([9.0, 9.0], [$columns[1]['size'], $columns[2]['size']]);
        $this->assertFits($names, $columns, $this->kuitansiWidth());
    }

    public function test_pembagian_asal_55_45_dipertahankan_bila_muat(): void
    {
        $width = PdfText::contentWidth(1.8);
        $columns = PdfText::signerColumns([self::BENDAHARA, self::PENERIMA], $width, [0.55, 0.45]);

        $this->assertEqualsWithDelta(55, $columns[0]['percent'], 0.01);
        $this->assertEqualsWithDelta(45, $columns[1]['percent'], 0.01);
    }
}
