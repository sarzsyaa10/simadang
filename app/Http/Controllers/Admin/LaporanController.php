<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Barang;
use App\Models\DistribusiDetail;
use App\Models\MutasiBarang;
use App\Models\PengaturanSistem;
use App\Models\StokBarang;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class LaporanController extends Controller
{
    private const GUDANG_INDUK_ID = 1;

    private const SUMBER = ['BNPB', 'APBD'];

    public function index()
    {
        return view('admin.laporan.index', [
            'pageTitle' => 'Laporan Keadaan Stok',
            'bulanIni'  => now()->month,
            'tahunIni'  => now()->year,
        ]);
    }

    public function exportPdf(Request $request)
    {
        $data = $this->rakitData($request);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView(
            'admin.laporan.cetak',
            $data
        )->setPaper('a4', 'landscape');

        return $pdf->stream(
            'Laporan-Stok-' . $data['namaBulanTahunSlug'] . '.pdf'
        );
    }

    public function exportExcel(Request $request)
    {
        $data = $this->rakitData($request);

        return app(
            \App\Services\LaporanStokExcelExporter::class
        )->download($data);
    }

    private function rakitData(Request $request): array
    {
        $validated = $request->validate([
            'bulan'    => 'required|integer|min:1|max:12',
            'tahun'    => 'required|integer|min:2000|max:2100',
            'kategori' => 'required|in:logistik_non_permakanan,peralatan',
            'sumber'   => 'nullable|in:semua,BNPB,APBD',
        ]);

        $bulan    = (int) $validated['bulan'];
        $tahun    = (int) $validated['tahun'];
        $kategori = $validated['kategori'];
        $sumberDipilih = $validated['sumber'] ?? 'semua';

        $awalBulan = Carbon::create($tahun, $bulan, 1)->startOfDay();
        $akhirBulan = $awalBulan->copy()->endOfMonth()->endOfDay();
        $bulanLalu = $awalBulan->copy()->subMonth();

        $sampaiSekarang = now()->endOfDay();

        $pernahDidistribusikan = function ($s) {
            $s->select(DB::raw(1))
                ->from('distribusi_detail')
                ->whereColumn('distribusi_detail.barang_id', 'barang.id');
        };

        // Pengeluaran "asli", bukan catatan otomatis penghapusan stok.
        $pernahKeluar = function ($s) {
            $s->select(DB::raw(1))
                ->from('mutasi_barang')
                ->whereColumn('mutasi_barang.barang_id', 'barang.id')
                ->where('mutasi_barang.area', 'keluar')
                ->where(function ($k) {
                    $k->whereNull('mutasi_barang.keterangan')
                        ->orWhere(
                            'mutasi_barang.keterangan',
                            '!=',
                            'Penghapusan data stok'
                        );
                });
        };

        $barangList = Barang::withTrashed()
            ->where('kategori', $kategori)
            ->where(function ($q) use ($pernahDidistribusikan, $pernahKeluar) {
                // Barang aktif: tampil bila pernah punya stok/mutasi/distribusi.
                $q->where(function ($aktif) use ($pernahDidistribusikan) {
                    $aktif->whereNull('barang.deleted_at')
                        ->where(function ($a) use ($pernahDidistribusikan) {
                            $a->whereHas('stokBarang')
                                ->orWhereHas('mutasiBarang')
                                ->orWhereExists($pernahDidistribusikan);
                        });
                })
                // Barang yang sudah dihapus: tampil hanya bila pernah dipakai.
                ->orWhere(function ($dihapus) use ($pernahDidistribusikan, $pernahKeluar) {
                    $dihapus->whereNotNull('barang.deleted_at')
                        ->where(function ($p) use ($pernahDidistribusikan, $pernahKeluar) {
                            $p->whereExists($pernahDidistribusikan)
                                ->orWhereExists($pernahKeluar);
                        });
                });
            })
            ->orderBy('id')
            ->get();

        $barangIds = $barangList->pluck('id');

        /*
         * Jika memilih semua sumber, buat dua laporan terpisah.
         * Jika memilih satu sumber, buat satu laporan saja.
         */
        $daftarSumber = $sumberDipilih === 'semua'
            ? self::SUMBER
            : [$sumberDipilih];

        $laporanPerSumber = [];

        foreach ($daftarSumber as $sumber) {
            $laporanPerSumber[$sumber] = $this->rakitDataSumber(
                $barangList,
                $barangIds,
                $sumber,
                $awalBulan,
                $akhirBulan,
                $sampaiSekarang
            );
        }

        $hasil = [
            'bulan'              => $bulan,
            'tahun'              => $tahun,
            'kategori'           => $kategori,
            'kategoriLabel'      => $kategori === 'peralatan'
                ? 'Peralatan'
                : 'Logistik Non Permakanan',
            'sumberDipilih'      => $sumberDipilih,
            'daftarSumber'       => $daftarSumber,
            'laporanPerSumber'   => $laporanPerSumber,
            'namaBulanTahun'     => strtoupper(
                $awalBulan->locale('id')->translatedFormat('F Y')
            ),
            'namaBulanTahunSlug' => $awalBulan
                ->locale('id')
                ->translatedFormat('F_Y'),
            'namaBulanLalu'      => strtoupper(
                $bulanLalu->locale('id')->translatedFormat('F Y')
            ),
            'tanggalCetak'       => now()
                ->locale('id')
                ->translatedFormat('d F Y'),
            'barangList'         => $barangList,
            'pengaturan'         => PengaturanSistem::current(),
        ];

        /*
         * Untuk sementara, jika hanya satu sumber yang dipilih,
         * data sumber juga disediakan di level utama agar lebih
         * mudah digunakan oleh tampilan laporan.
         */
        if (count($daftarSumber) === 1) {
            $hasil = array_merge(
                $hasil,
                $laporanPerSumber[$daftarSumber[0]]
            );
        }

        return $hasil;
    }

    private function rakitDataSumber(
        $barangList,
        $barangIds,
        string $sumber,
        Carbon $awalBulan,
        Carbon $akhirBulan,
        Carbon $sampaiSekarang
    ): array {

    /*
         * DAFTAR BARANG PER SUMBER
         * Hanya barang yang punya stok, mutasi, atau distribusi
         * pada sumber ini yang menjadi kolom laporan. Barang yang
         * hanya ada di sumber lain tidak ikut tampil.
         */
        $idAktif = collect()
            ->merge(
                StokBarang::whereIn('barang_id', $barangIds)
                    ->where('sumber', $sumber)
                    ->pluck('barang_id')
            )
            ->merge(
                MutasiBarang::whereIn('barang_id', $barangIds)
                    ->where('sumber', $sumber)
                    ->pluck('barang_id')
            )
            ->merge(
                DistribusiDetail::whereIn('barang_id', $barangIds)
                    ->where('sumber', $sumber)
                    ->pluck('barang_id')
            )
            ->unique();

        $barangList = $barangList->whereIn('id', $idAktif)->values();
        $barangIds  = $barangList->pluck('id');


        /*
         * STOK SAAT INI
         * Hanya mengambil stok dengan sumber yang sedang diproses.
         * Stok dari gudang Induk, Radjiman, dan seluruh UPT
         * tetap digabungkan dalam laporan sumber tersebut.
         */
        $stokSaatIni = StokBarang::whereIn('barang_id', $barangIds)
            ->where('sumber', $sumber)
            ->select(
                'barang_id',
                DB::raw('SUM(jumlah) as total')
            )
            ->groupBy('barang_id')
            ->pluck('total', 'barang_id');

        /*
         * MUTASI SEJAK AWAL BULAN SAMPAI SEKARANG
         * Dipisahkan berdasarkan sumber untuk menghitung
         * perkiraan saldo awal bulan.
         */
        $mutasiSejakAwal = MutasiBarang::whereIn(
            'barang_id',
            $barangIds
        )
            ->where('sumber', $sumber)
            ->whereBetween('tanggal', [
                $awalBulan,
                $sampaiSekarang,
            ])
            ->get()
            ->groupBy('barang_id');

        $saldoAwal = [];

        foreach ($barangIds as $barangId) {
            $totalMasuk = 0;
            $totalKeluar = 0;

            foreach (
                $mutasiSejakAwal->get($barangId, collect())
                as $mutasi
            ) {
                if ($mutasi->area === 'masuk') {
                    $totalMasuk += (int) $mutasi->jumlah;
                } elseif ($mutasi->area === 'keluar') {
                    $totalKeluar += (int) $mutasi->jumlah;
                }
            }

            $saldoAwal[$barangId] =
                (int) ($stokSaatIni[$barangId] ?? 0)
                - $totalMasuk
                + $totalKeluar;
        }

        /*
         * PENAMBAHAN
         * Hanya mutasi masuk ke Gudang Induk (ID 1)
         * pada bulan laporan dan dengan sumber yang sesuai.
         */
        $penambahan = MutasiBarang::whereIn('barang_id', $barangIds)
            ->where('gudang_id', self::GUDANG_INDUK_ID)
            ->where('sumber', $sumber)
            ->where('area', 'masuk')
            ->whereBetween('tanggal', [
                $awalBulan,
                $akhirBulan,
            ])
            ->select(
                'barang_id',
                DB::raw('SUM(jumlah) as total')
            )
            ->groupBy('barang_id')
            ->pluck('total', 'barang_id');

        $jumlah = [];

        foreach ($barangIds as $barangId) {
            $jumlah[$barangId] =
                ($saldoAwal[$barangId] ?? 0)
                + (int) ($penambahan[$barangId] ?? 0);
        }

        /*
         * PENGELUARAN DARI DISTRIBUSI KE TUJUAN AKHIR
         * Distribusi ke gudang UPT tidak dihitung sebagai
         * pengeluaran akhir.
         *
         * Sumber diambil dari distribusi_detail.sumber.
         */
        $details = DistribusiDetail::whereIn('barang_id', $barangIds)
            ->where('sumber', $sumber)
            ->whereHas('suratDistribusi', function ($query) use (
                $awalBulan,
                $akhirBulan
            ) {
                $query->whereBetween('tanggal', [
                    $awalBulan,
                    $akhirBulan,
                ])->whereNull('gudang_tujuan_id');
            })
            ->with(['suratDistribusi', 'gudang'])
            ->get();

        $kelompokPengeluaran = [];
        $totalPengeluaran = array_fill_keys($barangIds->all(), 0);

        /*
         * Kelompokkan distribusi berdasarkan gudang asal dan surat.
         */
        $perSurat = $details->groupBy(
            fn ($detail) => $detail->gudang_id
                . '-'
                . $detail->surat_distribusi_id
        );

        foreach ($perSurat as $rows) {
            $first = $rows->first();
            $surat = $first->suratDistribusi;
            $gudang = $first->gudang;

            if (!$surat || !$gudang) {
                continue;
            }

            $gudangId = $gudang->id;

            if (!isset($kelompokPengeluaran[$gudangId])) {
                $kelompokPengeluaran[$gudangId] = [
                    'label' => $this->labelGudang(
                        $gudang->nama_gudang
                    ),
                    'entries' => [],
                    'subtotal' => array_fill_keys(
                        $barangIds->all(),
                        0
                    ),
                ];
            }

            $jumlahPerBarang = array_fill_keys(
                $barangIds->all(),
                0
            );

            foreach ($rows as $row) {
                $barangId = $row->barang_id;
                $nilai = (int) $row->jumlah;

                $jumlahPerBarang[$barangId] += $nilai;

                $kelompokPengeluaran[$gudangId]['subtotal'][$barangId]
                    += $nilai;

                $totalPengeluaran[$barangId] += $nilai;
            }

            $kelompokPengeluaran[$gudangId]['entries'][] = [
                'tanggal'   => $surat->tanggal,
                'tujuan'    => $surat->tujuan,
                'kecamatan' => '',
                'perihal'   => $surat->perihal ?: '-',
                'nomor'     => $surat->nomor_surat,
                'jumlah'    => $jumlahPerBarang,
            ];
        }

        /*
         * PENGELUARAN MANUAL DARI MENU MUTASI BARANG
         * Catatan yang diawali "Distribusi" tidak dimasukkan
         * kembali karena sudah dihitung dari distribusi_detail.
         *
         * Sumber diambil dari mutasi_barang.sumber.
         */
        $mutasiKeluarManual = MutasiBarang::whereIn(
            'barang_id',
            $barangIds
        )
            ->where('sumber', $sumber)
            ->where('area', 'keluar')
            ->whereBetween('tanggal', [
                $awalBulan,
                $akhirBulan,
            ])
            ->where(function ($query) {
                $query->whereNull('keterangan')
                    ->orWhereRaw(
                        "LOWER(TRIM(keterangan)) NOT LIKE ?",
                        ['distribusi%']
                    );
            })
            ->with(['barang', 'gudang'])
            ->orderBy('tanggal')
            ->orderBy('id')
            ->get();

        foreach ($mutasiKeluarManual as $mutasi) {
            if (!$mutasi->gudang) {
                continue;
            }

            $gudangId = $mutasi->gudang_id;
            $barangId = $mutasi->barang_id;
            $nilai = (int) $mutasi->jumlah;

            if (!isset($kelompokPengeluaran[$gudangId])) {
                $kelompokPengeluaran[$gudangId] = [
                    'label' => $this->labelGudang(
                        $mutasi->gudang->nama_gudang
                    ),
                    'entries' => [],
                    'subtotal' => array_fill_keys(
                        $barangIds->all(),
                        0
                    ),
                ];
            }

            $jumlahPerBarang = array_fill_keys(
                $barangIds->all(),
                0
            );

            $jumlahPerBarang[$barangId] = $nilai;

            $kelompokPengeluaran[$gudangId]['subtotal'][$barangId]
                += $nilai;

            $totalPengeluaran[$barangId] += $nilai;

            // UPT menyimpan tujuan dan kecamatan secara terpisah.
            $tujuan = trim((string) $mutasi->tujuan);
            $kecamatan = trim((string) $mutasi->kecamatan);

            $kecamatan = preg_replace(
                '/^(?:kecamatan|kec)\.?\s*/iu',
                '',
                $kecamatan
            );

            if ($kecamatan !== '') {
                $polaKecamatan = '/\s*,?\s*(?:kec(?:amatan)?\.?\s*)?'
                    . preg_quote($kecamatan, '/')
                    . '\s*$/iu';

                $tujuan = preg_replace(
                    $polaKecamatan,
                    '',
                    $tujuan
                );

                $tujuan = trim(
                    $tujuan,
                    " \,.-\t\n\r\0\x0B"
                );
            }

            $kelompokPengeluaran[$gudangId]['entries'][] = [
                'tanggal'   => $mutasi->tanggal,
                'tujuan'    => $tujuan !== '' ? $tujuan : '-',
                'kecamatan' => $kecamatan !== '' ? $kecamatan : '-',
                'perihal'   => $mutasi->perihal ?: '-',
                'no'        => '-',
                'jumlah'    => $jumlahPerBarang,
            ];
        }

        /*
         * Urutkan rincian berdasarkan tanggal dan beri nomor.
         */
        foreach ($kelompokPengeluaran as $gudangId => $kelompok) {
            usort(
                $kelompokPengeluaran[$gudangId]['entries'],
                fn ($a, $b) => strcmp(
                    (string) $a['tanggal'],
                    (string) $b['tanggal']
                )
            );

            foreach (
                $kelompokPengeluaran[$gudangId]['entries']
                as $index => $entry
            ) {
                $kelompokPengeluaran[$gudangId]['entries'][$index]['no']
                    = $index + 1;
            }
        }

        ksort($kelompokPengeluaran);

        /*
         * SALDO AKHIR LAPORAN
         */
        $saldoAkhir = [];

        foreach ($barangIds as $barangId) {
            $saldoAkhir[$barangId] =
                ($jumlah[$barangId] ?? 0)
                - ($totalPengeluaran[$barangId] ?? 0);
        }

        /*
         * Sembunyikan barang yang kosong dan tidak ada aktivitas
         * pada bulan laporan (saldo awal, penambahan, pengeluaran,
         * dan saldo akhir semuanya 0).
         */
        $barangList = $barangList->filter(function ($b) use (
            $saldoAwal,
            $penambahan,
            $totalPengeluaran,
            $saldoAkhir
        ) {
            $id = $b->id;

            return (int) ($saldoAwal[$id] ?? 0) !== 0
                || (int) ($penambahan[$id] ?? 0) !== 0
                || (int) ($totalPengeluaran[$id] ?? 0) !== 0
                || (int) ($saldoAkhir[$id] ?? 0) !== 0;
        })->values();


        return [
            'sumber'              => $sumber,
            'barangList'          => $barangList,
            'saldoAwal'           => $saldoAwal,
            'penambahan'          => $penambahan,
            'jumlah'              => $jumlah,
            'kelompokPengeluaran' => $kelompokPengeluaran,
            'totalPengeluaran'    => $totalPengeluaran,
            'saldoAkhir'          => $saldoAkhir,
        ];
    }

    private function labelGudang(string $namaGudang): string
    {
        return trim(
            strtoupper(str_replace('Gudang', '', $namaGudang))
        );
    }
}
