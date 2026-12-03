<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LaporanStokExcelExporter
{
    private const LABEL_COLS = 4;
    private const ABU_ABU = 'D9D9D9';
    private const FONT = 'Arial';

    public function download(array $data): StreamedResponse
    {
        $spreadsheet = new Spreadsheet();

        $spreadsheet->getDefaultStyle()
            ->getFont()
            ->setName(self::FONT)
            ->setSize(10);

        $laporanPerSumber = $data['laporanPerSumber'] ?? [];

        if (empty($laporanPerSumber)) {
            throw new \RuntimeException(
                'Data laporan berdasarkan sumber tidak ditemukan.'
            );
        }

        $indexSheet = 0;

        foreach ($laporanPerSumber as $sumber => $dataSumber) {

            $dataSheet = array_merge($data, $dataSumber);

            if ($indexSheet === 0) {
                $sheet = $spreadsheet->getActiveSheet();
            } else {
                $sheet = $spreadsheet->createSheet();
            }

            $sheet->setTitle($sumber);
            $sheet->setShowGridlines(false);

            $this->buatSheet($sheet, $dataSheet);

            $indexSheet++;
        }

        $spreadsheet->setActiveSheetIndex(0);

        $sumberFile = ($data['sumberDipilih'] ?? 'semua') === 'semua'
            ? 'Semua-Sumber'
            : $data['sumberDipilih'];

        $namaFile = 'Laporan-Stok-'
            . $sumberFile
            . '-'
            . $data['namaBulanTahunSlug']
            . '.xlsx';

        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(
            function () use ($writer) {
                $writer->save('php://output');
            },
            $namaFile,
            [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]
        );
    }

    private function buatSheet($sheet, array $data): void
    {
        $barangList = $data['barangList'];
        $totalKolom = self::LABEL_COLS + $barangList->count();

        $lastColLetter = Coordinate::stringFromColumnIndex($totalKolom);
        $itemColStart = self::LABEL_COLS + 1;
        $itemColLetter = Coordinate::stringFromColumnIndex($itemColStart);

        $row = 1;

        /*
        |--------------------------------------------------------------------------
        | JUDUL LAPORAN
        |--------------------------------------------------------------------------
        */

        $sheet->setCellValue(
            "A{$row}",
            'LAPORAN KEADAAN STOK ' . strtoupper($data['kategoriLabel'])
        );

        $sheet->mergeCells("A{$row}:{$lastColLetter}{$row}");

        $sheet->getStyle("A{$row}")
            ->getFont()
            ->setBold(true)
            ->setSize(16);

        $sheet->getStyle("A{$row}")
            ->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->getRowDimension($row)->setRowHeight(22);

        $row++;

        $sheet->setCellValue("A{$row}", 'BPBD KABUPATEN CILACAP');
        $sheet->mergeCells("A{$row}:{$lastColLetter}{$row}");

        $sheet->getStyle("A{$row}")
            ->getFont()
            ->setBold(true)
            ->setSize(14);

        $sheet->getStyle("A{$row}")
            ->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $row++;

        $sheet->setCellValue(
            "A{$row}",
            'BULAN ' . $data['namaBulanTahun']
        );

        $sheet->mergeCells("A{$row}:{$lastColLetter}{$row}");

        $sheet->getStyle("A{$row}")
            ->getFont()
            ->setBold(true)
            ->setSize(14);

        $sheet->getStyle("A{$row}")
            ->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $row += 2;

        /*
        |--------------------------------------------------------------------------
        | HEADER NAMA BARANG
        |--------------------------------------------------------------------------
        */

        $headerBarangRow = $row;

        $col = $itemColStart;

        foreach ($barangList as $b) {
            $letter = Coordinate::stringFromColumnIndex($col);

            $sheet->setCellValue(
                "{$letter}{$headerBarangRow}",
                $b->nama_barang
            );

            $sheet->getStyle("{$letter}{$headerBarangRow}")
                ->getFont()
                ->setBold(true)
                ->setSize(9);

            $sheet->getStyle("{$letter}{$headerBarangRow}")
                ->getAlignment()
                ->setTextRotation(90)
                ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                ->setVertical(Alignment::VERTICAL_CENTER)
                ->setWrapText(true);

            $sheet->getColumnDimension($letter)->setWidth(5);

            $col++;
        }

        $sheet->getRowDimension($headerBarangRow)->setRowHeight(125);

        $row++;

        /*
        |--------------------------------------------------------------------------
        | SATUAN BARANG
        |--------------------------------------------------------------------------
        */

        $satuanRow = $row;

        $col = $itemColStart;

        foreach ($barangList as $b) {
            $letter = Coordinate::stringFromColumnIndex($col);

            $sheet->setCellValue(
                "{$letter}{$satuanRow}",
                $b->satuan
            );

            $col++;
        }

        $sheet->getStyle("A{$satuanRow}:{$lastColLetter}{$satuanRow}")
            ->getFont()
            ->setSize(8);

        $sheet->getStyle("A{$satuanRow}:{$lastColLetter}{$satuanRow}")
            ->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER);

        $row++;

        /*
        |--------------------------------------------------------------------------
        | NOMOR URUT BARANG
        |--------------------------------------------------------------------------
        */

        $nomorBarangRow = $row;

        $col = $itemColStart;
        $nomor = 1;

        foreach ($barangList as $b) {
            $letter = Coordinate::stringFromColumnIndex($col);

            $sheet->setCellValue(
                "{$letter}{$nomorBarangRow}",
                $nomor
            );

            $col++;
            $nomor++;
        }

        $sheet->getStyle("A{$nomorBarangRow}:{$lastColLetter}{$nomorBarangRow}")
            ->getFont()
            ->setSize(8);

        $sheet->getStyle("A{$nomorBarangRow}:{$lastColLetter}{$nomorBarangRow}")
            ->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER);

        $row++;

        /*
        |--------------------------------------------------------------------------
        | SALDO AWAL, PENAMBAHAN, DAN JUMLAH
        |--------------------------------------------------------------------------
        */

        $row = $this->barisRingkasan(
            $sheet,
            $row,
            'SALDO AKHIR ' . $data['namaBulanLalu'],
            $data['saldoAwal'],
            $barangList,
            $itemColStart,
            $lastColLetter,
            false
        );

        $row = $this->barisRingkasan(
            $sheet,
            $row,
            'PENAMBAHAN',
            $data['penambahan'],
            $barangList,
            $itemColStart,
            $lastColLetter,
            false
        );

        $row = $this->barisRingkasan(
            $sheet,
            $row,
            'JUMLAH',
            $data['jumlah'],
            $barangList,
            $itemColStart,
            $lastColLetter,
            true
        );

        /*
        |--------------------------------------------------------------------------
        | BAGIAN PENGELUARAN
        |--------------------------------------------------------------------------
        */

        $sheet->setCellValue("A{$row}", 'PENGELUARAN');
        $sheet->mergeCells("A{$row}:{$lastColLetter}{$row}");

        $sheet->getStyle("A{$row}:{$lastColLetter}{$row}")
            ->getFont()
            ->setBold(true);

        $sheet->getStyle("A{$row}:{$lastColLetter}{$row}")
            ->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER);

        $row++;

        /*
        |--------------------------------------------------------------------------
        | HEADER TRANSAKSI
        |--------------------------------------------------------------------------
        */

        $headerTransaksiRow = $row;

        $sheet->setCellValue("A{$row}", 'NO');
        $sheet->setCellValue("B{$row}", 'TANGGAL');
        $sheet->setCellValue("C{$row}", 'TUJUAN');
        $sheet->setCellValue("D{$row}", 'PERIHAL');

        $sheet->getStyle("A{$row}:D{$row}")
            ->getFont()
            ->setBold(true);

        $sheet->getStyle("A{$row}:D{$row}")
            ->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER)
            ->setWrapText(true);

        $sheet->getRowDimension($row)->setRowHeight(22);

        $row++;

        /*
        |--------------------------------------------------------------------------
        | DATA PENGELUARAN PER GUDANG
        |--------------------------------------------------------------------------
        */

        $adaPengeluaran = false;

        foreach ($data['kelompokPengeluaran'] as $kel) {

            // Nama gudang

            $sheet->setCellValue("A{$row}", $kel['label']);

            $sheet->mergeCells("A{$row}:{$lastColLetter}{$row}");

            $sheet->getStyle("A{$row}:{$lastColLetter}{$row}")
                ->getFont()
                ->setBold(true);

            $sheet->getStyle("A{$row}:{$lastColLetter}{$row}")
                ->getFill()
                ->setFillType(Fill::FILL_SOLID)
                ->getStartColor()
                ->setRGB(self::ABU_ABU);

            $sheet->getStyle("A{$row}:{$lastColLetter}{$row}")
                ->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                ->setVertical(Alignment::VERTICAL_CENTER);

            $row++;

            if (empty($kel['entries'])) {
                continue;
            }

            foreach ($kel['entries'] as $entry) {

                $adaPengeluaran = true;

                $r1 = $row;
                $r2 = $row + 1;

                // Nomor transaksi

                $sheet->setCellValue(
                    "A{$r1}",
                    $entry['no'] ?? '-'
                );

                // Tanggal

                $sheet->setCellValue(
                    "B{$r1}",
                    Carbon::parse($entry['tanggal'])->translatedFormat('d M Y')
                );

                // Tujuan

                $sheet->setCellValue(
                    "C{$r1}",
                    $entry['tujuan'] ?: '-'
                );

                // Perihal

                $sheet->setCellValue(
                    "D{$r1}",
                    $entry['perihal'] ?: '-'
                );

                // Gabungkan nomor, tanggal, dan perihal menjadi dua baris.

                $sheet->mergeCells("A{$r1}:A{$r2}");
                $sheet->mergeCells("B{$r1}:B{$r2}");
                $sheet->mergeCells("D{$r1}:D{$r2}");

                // Jumlah masing-masing barang

                $col = $itemColStart;

                foreach ($barangList as $b) {

                    $letter = Coordinate::stringFromColumnIndex($col);
                    $qty = $entry['jumlah'][$b->id] ?? 0;

                    if ($qty > 0) {
                        $sheet->setCellValue(
                            "{$letter}{$r1}",
                            $qty
                        );
                    }

                    $sheet->mergeCells(
                        "{$letter}{$r1}:{$letter}{$r2}"
                    );

                    $col++;
                }

                // Kecamatan ditampilkan di bawah tujuan.

                if (!empty($entry['kecamatan'])) {

                    $kecamatan = preg_replace(
                        '/^kec\.?\s*/i',
                        '',
                        $entry['kecamatan']
                    );

                    $sheet->setCellValue(
                        "C{$r2}",
                        'Kec. ' . $kecamatan
                    );
                }

                // Format baris transaksi

                $sheet->getStyle("A{$r1}:{$lastColLetter}{$r2}")
                    ->getFont()
                    ->setSize(10);

                $sheet->getStyle("A{$r1}:{$lastColLetter}{$r2}")
                    ->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                    ->setVertical(Alignment::VERTICAL_CENTER)
                    ->setWrapText(true);

                $sheet->getStyle("C{$r1}:C{$r2}")
                    ->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_LEFT)
                    ->setVertical(Alignment::VERTICAL_CENTER);

                $sheet->getStyle("D{$r1}")
                    ->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_LEFT)
                    ->setVertical(Alignment::VERTICAL_CENTER);

                $sheet->getRowDimension($r1)->setRowHeight(23);
                $sheet->getRowDimension($r2)->setRowHeight(18);

                $row += 2;
            }
        }

        /*
        |--------------------------------------------------------------------------
        | JIKA TIDAK ADA PENGELUARAN
        |--------------------------------------------------------------------------
        */

        if (!$adaPengeluaran) {

            $sheet->setCellValue(
                "A{$row}",
                'Tidak ada pengeluaran pada periode ini.'
            );

            $sheet->mergeCells("A{$row}:{$lastColLetter}{$row}");

            $sheet->getStyle("A{$row}")
                ->getFont()
                ->setItalic(true);

            $sheet->getStyle("A{$row}")
                ->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $row++;
        }

        /*
        |--------------------------------------------------------------------------
        | TOTAL PENGELUARAN
        |--------------------------------------------------------------------------
        */

        $row = $this->barisRingkasan(
            $sheet,
            $row,
            'TOTAL PENGELUARAN',
            $data['totalPengeluaran'],
            $barangList,
            $itemColStart,
            $lastColLetter,
            false
        );

        /*
        |--------------------------------------------------------------------------
        | SALDO AKHIR
        |--------------------------------------------------------------------------
        */

        $sheet->setCellValue(
            "C{$row}",
            'SALDO AKHIR ' . $data['namaBulanTahun']
        );

        $sheet->mergeCells("C{$row}:D{$row}");

        $col = $itemColStart;

        foreach ($barangList as $b) {

            $letter = Coordinate::stringFromColumnIndex($col);

            $sheet->setCellValue(
                "{$letter}{$row}",
                $data['saldoAkhir'][$b->id] ?? 0
            );

            $col++;
        }

        $sheet->getStyle("A{$row}:{$lastColLetter}{$row}")
            ->getFont()
            ->setBold(true);

        $sheet->getStyle("A{$row}:{$lastColLetter}{$row}")
            ->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()
            ->setRGB(self::ABU_ABU);

        $sheet->getStyle("A{$row}:{$lastColLetter}{$row}")
            ->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER);

        $sheet->getStyle("{$itemColLetter}{$row}:{$lastColLetter}{$row}")
            ->getNumberFormat()
            ->setFormatCode('#,##0');

        $gridEndRow = $row;

        /*
        |--------------------------------------------------------------------------
        | BORDER TABEL
        |--------------------------------------------------------------------------
        */

        $sheet->getStyle("A{$headerBarangRow}:{$lastColLetter}{$gridEndRow}")
            ->getBorders()
            ->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN);

        /*
        |--------------------------------------------------------------------------
        | INFORMASI CETAK
        |--------------------------------------------------------------------------
        */

        $row += 2;

        $sheet->setCellValue(
            "A{$row}",
            'Dicetak otomatis oleh SIAP MADANG pada ' . $data['tanggalCetak'] . '.'
        );

        $sheet->getStyle("A{$row}")
            ->getFont()
            ->setItalic(true)
            ->setSize(9);

        $row += 2;

        /*
        |--------------------------------------------------------------------------
        | TANDA TANGAN
        |--------------------------------------------------------------------------
        */

        $pengaturan = $data['pengaturan'];

        $c1 = 'A';

        $c2 = Coordinate::stringFromColumnIndex(
            (int) floor($totalKolom / 3) + 1
        );

        $c3 = Coordinate::stringFromColumnIndex(
            (int) floor(($totalKolom * 2) / 3) + 1
        );

        $sheet->setCellValue("{$c1}{$row}", 'Mengetahui,');
        $row++;

        $sheet->setCellValue("{$c1}{$row}", 'Kepala Pelaksana');

        $sheet->setCellValue(
            "{$c2}{$row}",
            'Kepala Bidang Kedaruratan dan Logistik'
        );

        $sheet->setCellValue("{$c3}{$row}", 'Pengurus Barang');

        $row++;

        $sheet->setCellValue(
            "{$c1}{$row}",
            'BPBD Kabupaten Cilacap'
        );

        $sheet->setCellValue(
            "{$c2}{$row}",
            'BPBD Kabupaten Cilacap'
        );

        $sheet->setCellValue(
            "{$c3}{$row}",
            'BPBD Kabupaten Cilacap'
        );

        $row += 4;

        $sheet->setCellValue(
            "{$c1}{$row}",
            $pengaturan->nama_kepala_pelaksana_bpbd ?: '-'
        );

        $sheet->setCellValue(
            "{$c2}{$row}",
            $pengaturan->nama_kabid_kedaruratan_logistik ?: '-'
        );

        $sheet->setCellValue(
            "{$c3}{$row}",
            $pengaturan->nama_pengurus_barang ?: '-'
        );

        foreach ([$c1, $c2, $c3] as $c) {

            $sheet->getStyle("{$c}{$row}")
                ->getFont()
                ->setBold(true)
                ->setUnderline(true);
        }

        $row++;

        $sheet->setCellValue(
            "{$c1}{$row}",
            'NIP. ' . ($pengaturan->nip_kepala_pelaksana_bpbd ?: '-')
        );

        $sheet->setCellValue(
            "{$c2}{$row}",
            'NIP. ' . ($pengaturan->nip_kabid_kedaruratan_logistik ?: '-')
        );

        $sheet->setCellValue(
            "{$c3}{$row}",
            'NIP. ' . ($pengaturan->nip_pengurus_barang ?: '-')
        );

        /*
        |--------------------------------------------------------------------------
        | LEBAR KOLOM IDENTITAS TRANSAKSI
        |--------------------------------------------------------------------------
        */

        $sheet->getColumnDimension('A')->setWidth(5);
        $sheet->getColumnDimension('B')->setWidth(13);
        $sheet->getColumnDimension('C')->setWidth(24);
        $sheet->getColumnDimension('D')->setWidth(22);
    }

    /*
    |--------------------------------------------------------------------------
    | HELPER BARIS RINGKASAN
    |--------------------------------------------------------------------------
    */

    private function barisRingkasan(
        $sheet,
        int $row,
        string $label,
        $dataPerBarang,
        $barangList,
        int $itemColStart,
        string $lastColLetter,
        bool $abuAbu
    ): int {

        // Kolom A dan B dikosongkan.
        // Label ringkasan berada pada kolom C dan D.

        $sheet->setCellValue("C{$row}", $label);
        $sheet->mergeCells("C{$row}:D{$row}");

        $col = $itemColStart;

        foreach ($barangList as $b) {

            $letter = Coordinate::stringFromColumnIndex($col);

            $sheet->setCellValue(
                "{$letter}{$row}",
                $dataPerBarang[$b->id] ?? 0
            );

            $col++;
        }

        $sheet->getStyle("A{$row}:{$lastColLetter}{$row}")
            ->getFont()
            ->setBold(true)
            ->setSize(10);

        $sheet->getStyle("A{$row}:{$lastColLetter}{$row}")
            ->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER);

        $sheet->getStyle("C{$row}")
            ->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER);

        if ($abuAbu) {

            $sheet->getStyle("A{$row}:{$lastColLetter}{$row}")
                ->getFill()
                ->setFillType(Fill::FILL_SOLID)
                ->getStartColor()
                ->setRGB(self::ABU_ABU);
        }

        $itemColLetter = Coordinate::stringFromColumnIndex($itemColStart);

        $sheet->getStyle("{$itemColLetter}{$row}:{$lastColLetter}{$row}")
            ->getNumberFormat()
            ->setFormatCode('#,##0');

        return $row + 1;
    }
}
