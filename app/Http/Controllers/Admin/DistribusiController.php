<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Barang;
use App\Models\DistribusiDetail;
use App\Models\Gudang;
use App\Models\MutasiBarang;
use App\Models\PengaturanSistem;
use App\Models\PermohonanBantuan;
use App\Models\StokBarang;
use App\Models\SuratDistribusi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DistribusiController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->get('search');

        // Whitelist kolom yang boleh di-sort
        $sortable = ['tanggal', 'nomor_surat', 'tujuan', 'kendaraan', 'petugas'];

        $sort = $request->get('sort', 'tanggal');
        if (! in_array($sort, $sortable, true)) {
            $sort = 'tanggal';
        }

        $direction = strtolower($request->get('direction', 'desc')) === 'asc' ? 'asc' : 'desc';

        $query = SuratDistribusi::withCount('distribusiDetail')
            ->with('pelaporanDistribusi');

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('nomor_surat', 'like', "%{$search}%")
                ->orWhere('tujuan', 'like', "%{$search}%")
                ->orWhere('kendaraan', 'like', "%{$search}%")
                ->orWhere('petugas', 'like', "%{$search}%");
            });
        }

        $perPage = (int) $request->get('per_page', 10);

        $query->orderBy($sort, $direction);

        // Tie-breaker supaya urutan stabil saat pagination
        if ($sort !== 'tanggal') {
            $query->orderBy('tanggal', 'desc');
        }
        $query->orderBy('id', 'desc');

        $distribusi = $query->paginate($perPage)->withQueryString();

        return view('admin.distribusi.index', compact('distribusi', 'search', 'perPage', 'sort', 'direction'));
    }

    public function create(Request $request)
    {
        // Distribusi hanya boleh keluar dari Gudang Induk dan Gudang Radjiman.
        $gudangList = Gudang::gudangUtama()
            ->orderBy('nama_gudang')
            ->get();

        $gudangUptList = Gudang::gudangUpt()
            ->orderBy('nama_gudang')
            ->get();

        $barangList = Barang::orderBy('nama_barang')->get();

        // Ambil stok berdasarkan gudang dan sumber BNPB/APBD.
        $stokMap = StokBarang::with('barang')
            ->whereIn('gudang_id', $gudangList->pluck('id'))
            ->whereIn('sumber', ['BNPB', 'APBD'])
            ->where('jumlah', '>', 0)
            ->get()
            ->groupBy('gudang_id')
            ->map(function ($rows) {
                return $rows->map(fn ($s) => [
                    'barang_id' => $s->barang_id,
                    'nama_barang' => $s->barang->nama_barang,
                    'satuan' => $s->barang->satuan,
                    'sumber' => $s->sumber,
                    'jumlah' => (int) $s->jumlah,
                ])->values();
            });

        $permohonan = null;
        $prefillItems = collect();
        $gudangTujuanId = null;

        if ($request->filled('permohonan_bantuan_id')) {
            $permohonan = PermohonanBantuan::with(
                'permohonanBantuanDetail.barang',
                'user'
            )
                ->whereIn('status', ['disetujui', 'sebagian'])
                ->find($request->get('permohonan_bantuan_id'));

            if ($permohonan) {
                // Barang yang belum ada di master (barang_id null) belum punya
                // stok, jadi tidak bisa ikut di-prefill ke surat distribusi.
                $prefillItems = $permohonan->permohonanBantuanDetail
                    ->where('status', 'disetujui')
                    ->filter(fn ($d) => $d->barang_id)
                    ->map(fn ($d) => [
                        'barang_id' => $d->barang_id,
                        'nama_barang' => $d->barang->nama_barang ?? '-',
                        'satuan' => $d->barang->satuan ?? '',
                        'jumlah' => $d->jumlah,
                    ])->values();

                $gudangTujuanId = $permohonan->user->gudang_id ?? null;
            }
        }

        return view('admin.distribusi.create', compact(
            'barangList',
            'gudangList',
            'gudangUptList',
            'stokMap',
            'permohonan',
            'prefillItems',
            'gudangTujuanId'
        ));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nomor_surat'            => 'required|string|max:100|unique:surat_distribusi,nomor_surat',
            'tanggal'                => 'required|date',
            'jam'                    => 'required',
            'kendaraan'              => 'nullable|string|max:100',
            'tujuan'                 => 'nullable|string|max:150',
            'nama_posko'             => 'nullable|string|max:150',
            'perihal'                => 'nullable|string|max:255',
            'tingkat_posko'          => 'nullable|string|max:100',
            'petugas'                => 'nullable|string|max:150',
            'permohonan_bantuan_id'  => 'nullable|exists:permohonan_bantuan,id',
            'jenis_tujuan'           => 'required|in:upt,desa',
            'gudang_tujuan_id'       => 'nullable|exists:gudang,id',
            'items'                  => 'required|array|min:1',
            'items.*.barang_id'      => 'required|exists:barang,id',
            'items.*.gudang_id'      => 'required|exists:gudang,id',
            'items.*.jumlah'         => 'required|integer|min:1',
            'items.*.sumber'         => 'required|in:BNPB,APBD',
            'items.*.keterangan'     => 'nullable|string|max:255',
        ]);

        // Validasi tujuan: UPT wajib memiliki gudang tujuan, sedangkan desa tidak.
        if ($validated['jenis_tujuan'] === 'upt') {
            if (empty($validated['gudang_tujuan_id']) || ! Gudang::gudangUpt()->whereKey($validated['gudang_tujuan_id'])->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'gudang_tujuan_id' => 'Pilih gudang UPT yang valid sebagai tujuan distribusi.',
                ]);
            }
        } else {
            $validated['gudang_tujuan_id'] = null;
        }

        // Jika berasal dari permohonan bantuan, distribusi harus tetap menuju UPT pemohon.
        if (! empty($validated['permohonan_bantuan_id'])) {
            $permohonan = PermohonanBantuan::with('user')
                ->whereIn('status', ['disetujui', 'sebagian'])
                ->find($validated['permohonan_bantuan_id']);

            if (! $permohonan) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'permohonan_bantuan_id' => 'Permohonan tidak ditemukan atau belum disetujui.',
                ]);
            }

            $gudangPemohonId = $permohonan->user->gudang_id ?? null;
            if ($validated['jenis_tujuan'] !== 'upt' || ! $gudangPemohonId || (int) $validated['gudang_tujuan_id'] !== (int) $gudangPemohonId) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'gudang_tujuan_id' => 'Distribusi dari permohonan bantuan harus menuju gudang UPT pemohon.',
                ]);
            }
        }

        // Sumber barang hanya boleh Gudang Induk atau Gudang Radjiman.
        $gudangSumberIds = Gudang::gudangUtama()->pluck('id')->map(fn ($id) => (int) $id)->all();
        foreach ($validated['items'] as $index => $item) {
            if (! in_array((int) $item['gudang_id'], $gudangSumberIds, true)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    "items.{$index}.gudang_id" => 'Gudang sumber harus Gudang Induk atau Gudang Radjiman.',
                ]);
            }
        }

        try {
            $surat = DB::transaction(function () use ($validated) {
                $surat = SuratDistribusi::create([
                    'nomor_surat'           => $validated['nomor_surat'],
                    'tanggal'               => $validated['tanggal'],
                    'jam'                   => $validated['jam'],
                    'kendaraan'             => $validated['kendaraan'] ?? null,
                    'tujuan'                => $validated['tujuan'] ?? null,
                    'nama_posko'            => $validated['nama_posko'] ?? null,
                    'perihal'               => $validated['perihal'] ?? null,
                    'tingkat_posko'         => $validated['tingkat_posko'] ?? null,
                    'petugas'               => $validated['petugas'] ?? null,
                    'user_id'               => auth()->id(),
                    'permohonan_bantuan_id' => $validated['permohonan_bantuan_id'] ?? null,
                    'gudang_tujuan_id'      => $validated['gudang_tujuan_id'] ?? null,
                ]);

                foreach ($validated['items'] as $item) {
                    $this->keluarkanStok($surat, $item['barang_id'], $item['gudang_id'], $item['jumlah'], $item['sumber'] ?? null, $item['keterangan'] ?? null, $validated['tanggal'], $validated['jam']);
                }

                return $surat;
            });
        } catch (\RuntimeException $e) {
            return back()->withInput()->withErrors(['items' => $e->getMessage()]);
        }

        return redirect()
            ->route('admin.distribusi.show', $surat->id)
            ->with('success', 'Surat distribusi berhasil dibuat.');
    }

    public function show(Request $request, SuratDistribusi $distribusi)
    {
        $distribusi->load(['user', 'pelaporanDistribusi', 'permohonanBantuan']);

        $itemSearch = $request->get('item_search');
        $itemPerPage = (int) $request->get('item_per_page', 10);

        $itemsQuery = DistribusiDetail::where('surat_distribusi_id', $distribusi->id)
            ->with(['barang', 'gudang']);

        if ($itemSearch) {
            $itemsQuery->where(function ($q) use ($itemSearch) {
                $q->whereHas('barang', fn ($b) => $b->where('nama_barang', 'like', "%{$itemSearch}%"))
                  ->orWhere('keterangan', 'like', "%{$itemSearch}%");
            });
        }

        $items = $itemsQuery->latest('id')->paginate($itemPerPage, ['*'], 'item_page')->withQueryString();

        return view('admin.distribusi.show', compact('distribusi', 'items', 'itemSearch', 'itemPerPage'));
    }

    public function edit(SuratDistribusi $distribusi)
    {
        $gudangUptList = Gudang::gudangUpt()->orderBy('nama_gudang')->get();

        return view('admin.distribusi.edit', compact('distribusi', 'gudangUptList'));
    }

    public function update(Request $request, SuratDistribusi $distribusi)
    {
        $validated = $request->validate([
            'nomor_surat'      => 'required|string|max:100|unique:surat_distribusi,nomor_surat,' . $distribusi->id,
            'tanggal'          => 'required|date',
            'jam'              => 'required',
            'kendaraan'        => 'nullable|string|max:100',
            'tujuan'           => 'nullable|string|max:150',
            'nama_posko'       => 'nullable|string|max:150',
            'perihal'          => 'nullable|string|max:255',
            'tingkat_posko'    => 'nullable|string|max:100',
            'petugas'          => 'nullable|string|max:150',
            'gudang_tujuan_id' => 'nullable|exists:gudang,id',
        ]);

        // Nilai NULL menandakan distribusi langsung ke desa. Jika terisi, harus gudang UPT.
        if (! empty($validated['gudang_tujuan_id']) && ! Gudang::gudangUpt()->whereKey($validated['gudang_tujuan_id'])->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'gudang_tujuan_id' => 'Gudang tujuan harus merupakan gudang UPT yang valid.',
            ]);
        }

        // Surat yang berasal dari permohonan tidak boleh dialihkan dari UPT pemohon.
        if ($distribusi->permohonan_bantuan_id) {
            $distribusi->loadMissing('permohonanBantuan.user');
            $gudangPemohonId = $distribusi->permohonanBantuan->user->gudang_id ?? null;
            if (! $gudangPemohonId || (int) $validated['gudang_tujuan_id'] !== (int) $gudangPemohonId) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'gudang_tujuan_id' => 'Tujuan surat dari permohonan harus tetap pada gudang UPT pemohon.',
                ]);
            }
        }

        $distribusi->update($validated);

        return redirect()
            ->route('admin.distribusi.show', $distribusi->id)
            ->with('success', 'Data surat distribusi berhasil diperbarui.');
    }

    public function destroy(SuratDistribusi $distribusi)
    {
        DB::transaction(function () use ($distribusi) {
            foreach ($distribusi->distribusiDetail as $detail) {
                $this->kembalikanStok($detail);
            }
            $distribusi->distribusiDetail()->delete();
            $distribusi->delete();
        });

        return redirect()
            ->route('admin.distribusi')
            ->with('success', 'Surat distribusi berhasil dihapus dan stok dikembalikan.');
    }

    public function cetak(SuratDistribusi $distribusi)
    {
        $distribusi->load(['distribusiDetail.barang', 'distribusiDetail.gudang']);
        $pengaturan = PengaturanSistem::current();

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('admin.distribusi.cetak', compact('distribusi', 'pengaturan'))
            ->setPaper('a4', 'portrait');

        $namaFile = str_replace(['/', '\\'], '-', $distribusi->nomor_surat);
        $namaFile = preg_replace('/\s+/', ' ', trim($namaFile));

        return $pdf->stream('Surat-Distribusi-' . $namaFile . '.pdf');
    }

    public function createDetail(SuratDistribusi $distribusi)
    {
        $gudangList = Gudang::gudangUtama()
            ->orderBy('nama_gudang')
            ->get();

        $stokMap = $this->getStokMap();

        return view('admin.distribusi.detail-create', compact(
            'distribusi',
            'gudangList',
            'stokMap'
        ));
    }

    public function storeDetail(Request $request, SuratDistribusi $distribusi)
    {
        $validated = $request->validate([
            'barang_id'  => 'required|exists:barang,id',
            'gudang_id'  => 'required|exists:gudang,id',
            'tanggal'    => 'required|date',
            'jam'        => 'required',
            'jumlah'     => 'required|integer|min:1',
            'sumber'=> 'required|in:BNPB,APBD',
            'keterangan' => 'nullable|string|max:255',
        ]);

        try {
            DB::transaction(function () use ($distribusi, $validated) {
                $this->keluarkanStok($distribusi, $validated['barang_id'], $validated['gudang_id'], $validated['jumlah'], $validated['sumber'] ?? null, $validated['keterangan'] ?? null, $validated['tanggal'], $validated['jam']);
            });
        } catch (\RuntimeException $e) {
            return back()->withInput()->withErrors(['jumlah' => $e->getMessage()]);
        }

        return redirect()
            ->route('admin.distribusi.show', $distribusi->id)
            ->with('success', 'Barang distribusi berhasil ditambahkan.');
    }

    public function editDetail(SuratDistribusi $distribusi, DistribusiDetail $detail)
    {
        $gudangList = Gudang::gudangUtama()
            ->orderBy('nama_gudang')
            ->get();

        $stokMap = $this->getStokMap($detail);

        return view('admin.distribusi.detail-edit', compact(
            'distribusi',
            'detail',
            'gudangList',
            'stokMap'
        ));
    }

    public function updateDetail(Request $request, SuratDistribusi $distribusi, DistribusiDetail $detail)
    {
        $validated = $request->validate([
            'barang_id'  => 'required|exists:barang,id',
            'gudang_id'  => 'required|exists:gudang,id',
            'tanggal'    => 'required|date',
            'jam'        => 'required',
            'jumlah'     => 'required|integer|min:1',
            'sumber'=> 'required|in:BNPB,APBD',
            'keterangan' => 'nullable|string|max:255',
        ]);

        try {
            DB::transaction(function () use ($distribusi, $detail, $validated) {
                $this->kembalikanStok($detail);
                $detail->delete();

                $this->keluarkanStok($distribusi, $validated['barang_id'], $validated['gudang_id'], $validated['jumlah'], $validated['sumber'] ?? null, $validated['keterangan'] ?? null, $validated['tanggal'], $validated['jam']);
            });
        } catch (\RuntimeException $e) {
            return back()->withInput()->withErrors(['jumlah' => $e->getMessage()]);
        }

        return redirect()
            ->route('admin.distribusi.show', $distribusi->id)
            ->with('success', 'Barang distribusi berhasil diperbarui.');
    }

    public function destroyDetail(SuratDistribusi $distribusi, DistribusiDetail $detail)
    {
        DB::transaction(function () use ($detail) {
            $this->kembalikanStok($detail);
            $detail->delete();
        });

        return redirect()
            ->route('admin.distribusi.show', $distribusi->id)
            ->with('success', 'Barang distribusi berhasil dihapus dan stok dikembalikan.');
    }

    protected function getStokMap(?DistribusiDetail $detail = null): array
    {
        $adminGudangIds = Gudang::gudangUtama()->pluck('id');

        $stokRows = StokBarang::with('barang')
            ->whereIn('gudang_id', $adminGudangIds)
            ->whereIn('sumber', ['BNPB', 'APBD'])
            ->where('jumlah', '>', 0)
            ->get();

        $map = [];

        foreach ($stokRows as $stok) {
            $key = $stok->gudang_id . '|'
                . $stok->barang_id . '|'
                . $stok->sumber;

            $map[$key] = [
                'gudang_id' => (int) $stok->gudang_id,
                'barang_id' => (int) $stok->barang_id,
                'nama_barang' => $stok->barang->nama_barang,
                'satuan' => $stok->barang->satuan,
                'sumber' => $stok->sumber,
                'jumlah' => (int) $stok->jumlah,
            ];
        }

        // Saat edit, stok dari transaksi lama ditambahkan kembali
        // secara sementara agar bisa dipilih ulang.
        if (
            $detail &&
            in_array($detail->sumber, ['BNPB', 'APBD'], true)
        ) {
            $barang = $detail->barang;

            if ($barang) {
                $key = $detail->gudang_id . '|'
                    . $detail->barang_id . '|'
                    . $detail->sumber;

                if (isset($map[$key])) {
                    $map[$key]['jumlah'] += (int) $detail->jumlah;
                } else {
                    $map[$key] = [
                        'gudang_id' => (int) $detail->gudang_id,
                        'barang_id' => (int) $detail->barang_id,
                        'nama_barang' => $barang->nama_barang,
                        'satuan' => $barang->satuan,
                        'sumber' => $detail->sumber,
                        'jumlah' => (int) $detail->jumlah,
                    ];
                }
            }
        }

        return collect($map)
            ->values()
            ->groupBy('gudang_id')
            ->map(fn ($rows) => $rows->values())
            ->toArray();
    }

    protected function keluarkanStok(
        SuratDistribusi $surat,
        int $barangId,
        int $gudangId,
        int $jumlah,
        string $sumber,
        ?string $keterangan,
        string $tanggal,
        string $jam
    ): void {
        if (! Gudang::gudangUtama()->whereKey($gudangId)->exists()) {
            throw new \RuntimeException(
                'Gudang sumber harus Gudang Induk atau Gudang Radjiman.'
            );
        }

        if (! in_array($sumber, ['BNPB', 'APBD'], true)) {
            throw new \RuntimeException('Sumber barang harus BNPB atau APBD.');
        }

        // Ambil stok sesuai barang, gudang, dan sumber.
        $stok = StokBarang::where('barang_id', $barangId)
            ->where('gudang_id', $gudangId)
            ->where('sumber', $sumber)
            ->lockForUpdate()
            ->first();

        if (! $stok || $stok->jumlah < $jumlah) {
            $barang = Barang::find($barangId);
            $tersedia = $stok?->jumlah ?? 0;

            throw new \RuntimeException(
                "Stok {$barang?->nama_barang} sumber {$sumber} tidak cukup di gudang (tersedia: {$tersedia})."
            );
        }

        $stok->decrement('jumlah', $jumlah);

        DistribusiDetail::create([
            'surat_distribusi_id' => $surat->id,
            'barang_id'           => $barangId,
            'gudang_id'           => $gudangId,
            'jumlah'              => $jumlah,
            'sumber'              => $sumber,
            'keterangan'          => $keterangan,
        ]);

        // Catat mutasi dengan sumber yang sama.
        MutasiBarang::create([
            'barang_id'  => $barangId,
            'gudang_id'  => $gudangId,
            'sumber'     => $sumber,
            'user_id'    => auth()->id(),
            'tanggal'    => $tanggal,
            'jam'        => $jam,
            'area'       => 'keluar',
            'jumlah'     => $jumlah,
            'keterangan' => 'Distribusi ' . $surat->nomor_surat
                . ($keterangan ? " - {$keterangan}" : ''),
        ]);
    }

    protected function kembalikanStok(DistribusiDetail $detail): void
    {
        $stok = StokBarang::firstOrCreate(
            [
                'barang_id' => $detail->barang_id,
                'gudang_id' => $detail->gudang_id,
                'sumber'    => $detail->sumber,
            ],
            [
                'jumlah' => 0,
            ]
        );

        $stok->increment('jumlah', $detail->jumlah);

        MutasiBarang::create([
            'barang_id'  => $detail->barang_id,
            'gudang_id'  => $detail->gudang_id,
            'sumber'     => $detail->sumber,
            'user_id'    => auth()->id(),
            'tanggal'    => now()->toDateString(),
            'jam'        => now()->toTimeString(),
            'area'       => 'masuk',
            'jumlah'     => $detail->jumlah,
            'keterangan' => 'Pembatalan/koreksi distribusi '
                . ($detail->suratDistribusi?->nomor_surat ?? ''),
        ]);
    }
}