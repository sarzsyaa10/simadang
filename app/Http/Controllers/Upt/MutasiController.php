<?php

namespace App\Http\Controllers\Upt;

use App\Http\Controllers\Controller;
use App\Models\Barang;
use App\Models\MutasiBarang;
use App\Models\StokBarang;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MutasiController extends Controller
{
    private function gudangId(): int
    {
        $gudangId = auth()->user()->gudang_id;

        abort_if(!$gudangId, 403, 'Akun anda belum ditautkan ke gudang manapun.');

        return $gudangId;
    }

    public function index(Request $request)
    {
        $gudangId = $this->gudangId();
        $kategori = $request->get('kategori', 'logistik_non_permakanan');

        if (!in_array($kategori, ['logistik_non_permakanan', 'peralatan'])) {
            $kategori = 'logistik_non_permakanan';
        }
        $search = $request->get('q');
        $perPage = (int) $request->get('per_page', 10);
        $perPage = in_array($perPage, [10, 25, 50, 100]) ? $perPage : 10;

        $sort = $request->get('sort', 'tanggal');
        $direction = $request->get('direction', 'desc');

        $allowedSorts = [
            'tanggal', 'jam', 'nama_barang', 'area', 'jumlah',
        ];

        if (!in_array($sort, $allowedSorts)) {
            $sort = 'tanggal';
        }

        if (!in_array($direction, ['asc', 'desc'])) {
            $direction = 'desc';
        }

        $query = MutasiBarang::with('barang')
            ->where('gudang_id', $gudangId);

        if ($search) {
            $query->whereHas('barang', function ($q) use ($search) {
                $q->withTrashed()->where('nama_barang', 'like', "%{$search}%");
            });
        }

        if ($sort === 'nama_barang') {
            $query->orderBy(
                Barang::withTrashed()->select('nama_barang')
                    ->whereColumn('barang.id', 'mutasi_barang.barang_id')
                    ->limit(1),
                $direction
            );
        } elseif ($sort === 'tanggal') {
            $query->orderBy('tanggal', $direction)
                ->orderBy('jam', $direction)
                ->orderBy('id', $direction);
        } else {
            $query->orderBy($sort, $direction);
        }

        $mutasi = $query->paginate($perPage)->withQueryString();
        $gudang = auth()->user()->gudang;

        return view('upt.mutasi.index', compact(
            'mutasi', 'gudang', 'search', 'sort', 'direction', 'kategori'
        ));
    }

    public function createMasuk()
    {
        $this->gudangId();

        $barangList = Barang::orderBy('nama_barang')->get();
        $gudang = auth()->user()->gudang;
        $arah = 'masuk';

        return view('upt.mutasi.create', compact(
            'barangList', 'gudang', 'arah'
        ));
    }

    public function createKeluar()
    {
        $gudangId = $this->gudangId();

        $barangList = Barang::whereHas('stokBarang', function ($q) use ($gudangId) {
                $q->where('gudang_id', $gudangId)
                    ->where('jumlah', '>', 0)
                    ->whereIn('sumber', ['BNPB', 'APBD']);
            })
            ->with(['stokBarang' => function ($q) use ($gudangId) {
                $q->where('gudang_id', $gudangId)
                    ->whereIn('sumber', ['BNPB', 'APBD']);
            }])
            ->orderBy('nama_barang')
            ->get();

        // Siapkan jumlah stok berdasarkan masing-masing sumber.
        $barangList->each(function ($barang) {
            $barang->stok_map = [
                'BNPB' => (int) ($barang->stokBarang
                    ->firstWhere('sumber', 'BNPB')->jumlah ?? 0),

                'APBD' => (int) ($barang->stokBarang
                    ->firstWhere('sumber', 'APBD')->jumlah ?? 0),
            ];
        });

        $gudang = auth()->user()->gudang;
        $arah = 'keluar';

        return view('upt.mutasi.create', compact(
            'barangList', 'gudang', 'arah'
        ));
    }

    /**
     * Mengambil stok berdasarkan barang, gudang, dan sumber.
     */
    private function ambilStok(int $barangId, int $gudangId, string $sumber): StokBarang
    {
        $stok = StokBarang::where('barang_id', $barangId)
            ->where('gudang_id', $gudangId)
            ->where('sumber', $sumber)
            ->lockForUpdate()
            ->first();

        if (!$stok) {
            $stok = StokBarang::create([
                'barang_id' => $barangId,
                'gudang_id' => $gudangId,
                'sumber' => $sumber,
                'jumlah' => 0,
            ]);
        }

        return $stok;
    }

    private function validasiMutasi(Request $request): array
    {
        return $request->validate([
            'barang_id' => 'required|exists:barang,id',
            'sumber' => 'required|in:BNPB,APBD',
            'tanggal' => 'required|date',
            'jam' => 'required',
            'arah' => 'required|in:masuk,keluar',
            'jumlah' => 'required|integer|min:1',
            'keterangan' => 'nullable|string|max:255',

            'tujuan' => 'required_if:arah,keluar|nullable|string|max:150',
            'kecamatan' => 'required_if:arah,keluar|nullable|string|max:100',
            'perihal' => 'required_if:arah,keluar|nullable|string|max:255',
        ]);
    }

    /**
     * Simpan mutasi keluar untuk banyak barang sekaligus.
     * Setiap barang disimpan sebagai satu baris mutasi.
     */
    private function storeKeluar(Request $request, int $gudangId)
    {
        $validated = $request->validate([
            'tanggal' => 'required|date',
            'jam' => 'required',
            'keterangan' => 'nullable|string|max:255',
            'tujuan' => 'required|string|max:150',
            'kecamatan' => 'required|string|max:100',
            'perihal' => 'required|string|max:255',

            'barang' => 'required|array|min:1',
            'barang.*.barang_id' => 'required|exists:barang,id',
            'barang.*.sumber' => 'required|in:BNPB,APBD',
            'barang.*.jumlah' => 'required|integer|min:1',
        ], [
            'barang.required' => 'Tambahkan minimal satu barang.',
            'barang.*.barang_id.required' => 'Pilih barang pada setiap baris.',
            'barang.*.sumber.required' => 'Pilih sumber pada setiap baris.',
            'barang.*.jumlah.required' => 'Isi jumlah pada setiap baris.',
        ]);

        $disesuaikan = false;
        $total = 0;

        DB::transaction(function () use (
            $validated, $gudangId, &$disesuaikan, &$total
        ) {
            foreach ($validated['barang'] as $index => $item) {
                $stok = $this->ambilStok(
                    $item['barang_id'],
                    $gudangId,
                    $item['sumber']
                );

                if ($stok->jumlah <= 0) {
                    throw ValidationException::withMessages([
                        "barang.{$index}.jumlah" => 'Baris '
                            . ((int) $index + 1)
                            . ': stok dari sumber yang dipilih sudah habis.',
                    ]);
                }

                $jumlah = $item['jumlah'];

                if ($jumlah > $stok->jumlah) {
                    $jumlah = $stok->jumlah;
                    $disesuaikan = true;
                }

                $stok->decrement('jumlah', $jumlah);

                MutasiBarang::create([
                    'barang_id' => $item['barang_id'],
                    'gudang_id' => $gudangId,
                    'user_id' => auth()->id(),
                    'tanggal' => $validated['tanggal'],
                    'jam' => $validated['jam'],
                    'area' => 'keluar',
                    'jumlah' => $jumlah,
                    'sumber' => $item['sumber'],
                    'keterangan' => $validated['keterangan'] ?? null,
                    'tujuan' => $validated['tujuan'],
                    'kecamatan' => $validated['kecamatan'],
                    'perihal' => $validated['perihal'],
                ]);

                $total++;
            }
        });

        $redirect = redirect()->route('upt.mutasi.index');

        return $disesuaikan
            ? $redirect->with('warning', 'Ada jumlah yang melebihi stok sumber yang tersedia. Jumlah tersebut otomatis disesuaikan dengan stok maksimal.')
            : $redirect->with('success', "{$total} barang keluar berhasil disimpan.");
    }

    public function store(Request $request)
    {
        $gudangId = $this->gudangId();

        // Mutasi keluar dikirim sebagai banyak barang sekaligus.
        if ($request->input('arah') === 'keluar') {
            return $this->storeKeluar($request, $gudangId);
        }

        $validated = $this->validasiMutasi($request);

        $disesuaikan = false;

        DB::transaction(function () use (
            $validated, $gudangId, &$disesuaikan
        ) {
            $stok = $this->ambilStok(
                $validated['barang_id'],
                $gudangId,
                $validated['sumber']
            );

            $jumlah = $validated['jumlah'];

            if ($validated['arah'] === 'keluar') {
                if ($stok->jumlah <= 0) {
                    throw ValidationException::withMessages([
                        'jumlah' => 'Stok dari sumber yang dipilih sudah habis.',
                    ]);
                }

                if ($jumlah > $stok->jumlah) {
                    $jumlah = $stok->jumlah;
                    $disesuaikan = true;
                }

                $stok->decrement('jumlah', $jumlah);
            } else {
                $stok->increment('jumlah', $jumlah);
            }

            MutasiBarang::create([
                'barang_id' => $validated['barang_id'],
                'gudang_id' => $gudangId,
                'user_id' => auth()->id(),
                'tanggal' => $validated['tanggal'],
                'jam' => $validated['jam'],
                'area' => $validated['arah'],
                'jumlah' => $jumlah,
                'sumber' => $validated['sumber'],
                'keterangan' => $validated['keterangan'] ?? null,

                'tujuan' => $validated['arah'] === 'keluar'
                    ? $validated['tujuan'] : null,

                'kecamatan' => $validated['arah'] === 'keluar'
                    ? $validated['kecamatan'] : null,

                'perihal' => $validated['arah'] === 'keluar'
                    ? $validated['perihal'] : null,
            ]);
        });

        $redirect = redirect()->route('upt.mutasi.index');

        return $disesuaikan
            ? $redirect->with('warning', 'Jumlah melebihi stok sumber yang tersedia. Jumlah otomatis disesuaikan dengan stok maksimal.')
            : $redirect->with('success', 'Mutasi barang berhasil disimpan.');
    }

    private function mutasiMilikSendiri(MutasiBarang $mutasi): MutasiBarang
    {
        abort_if(
            $mutasi->gudang_id !== $this->gudangId(),
            403,
            'Data mutasi ini bukan milik gudang UPT anda.'
        );

        return $mutasi;
    }

    public function edit(MutasiBarang $mutasi)
    {
        $mutasi = $this->mutasiMilikSendiri($mutasi);

        if ($mutasi->barang?->trashed()) {
            return back()->with('error', 'Barang ini sudah dihapus, riwayat mutasinya tidak dapat diubah.');
        }
        $gudangId = $this->gudangId();

        $barangList = Barang::with(['stokBarang' => function ($q) use ($gudangId) {
                $q->where('gudang_id', $gudangId)
                    ->whereIn('sumber', ['BNPB', 'APBD']);
            }])
            ->orderBy('nama_barang')
            ->get();

        // Tambahkan kembali stok mutasi lama jika arahnya keluar.
        $barangList->each(function ($barang) use ($mutasi) {
            foreach ($barang->stokBarang as $stok) {
                if (
                    $barang->id == $mutasi->barang_id &&
                    $stok->sumber === $mutasi->sumber &&
                    $mutasi->area === 'keluar'
                ) {
                    $stok->jumlah += $mutasi->jumlah;
                }
            }
        });

        $gudang = auth()->user()->gudang;

        return view('upt.mutasi.edit', compact(
            'mutasi', 'barangList', 'gudang'
        ));
    }

    public function update(Request $request, MutasiBarang $mutasi)
    {
        $mutasi = $this->mutasiMilikSendiri($mutasi);

        if ($mutasi->barang?->trashed()) {
            return back()->with('error', 'Barang ini sudah dihapus, riwayat mutasinya tidak dapat diubah.');
        }

        if (!in_array($mutasi->area, ['masuk', 'keluar'])) {
            return back()->with(
                'error',
                'Jenis mutasi ini tidak dapat diedit melalui form ini.'
            );
        }

        $gudangId = $this->gudangId();

        $validated = $request->validate([
            'barang_id' => 'required|exists:barang,id',
            'sumber' => 'required|in:BNPB,APBD',
            'tanggal' => 'required|date',
            'jam' => 'required',
            'arah' => 'required|in:masuk,keluar',
            'jumlah' => 'required|integer|min:1',
            'keterangan' => 'nullable|string|max:255',
            'tujuan' => 'required_if:arah,keluar|nullable|string|max:150',
            'kecamatan' => 'required_if:arah,keluar|nullable|string|max:100',
            'perihal' => 'required_if:arah,keluar|nullable|string|max:255',
        ]);

        DB::transaction(function () use ($mutasi, $validated, $gudangId) {

            $stokLama = StokBarang::where('barang_id', $mutasi->barang_id)
                ->where('gudang_id', $gudangId)
                ->where('sumber', $mutasi->sumber)
                ->lockForUpdate()
                ->first();

            if (!$stokLama) {
                throw ValidationException::withMessages([
                    'jumlah' => 'Data stok dari mutasi sebelumnya tidak ditemukan.',
                ]);
            }

            // Kembalikan pengaruh mutasi sebelumnya.
            if ($mutasi->area === 'masuk') {
                if ($stokLama->jumlah < $mutasi->jumlah) {
                    throw ValidationException::withMessages([
                        'jumlah' => 'Stok tidak mencukupi untuk mengubah mutasi masuk ini. Periksa transaksi berikutnya terlebih dahulu.',
                    ]);
                }

                $stokLama->decrement('jumlah', $mutasi->jumlah);
            } else {
                $stokLama->increment('jumlah', $mutasi->jumlah);
            }

            // Ambil stok berdasarkan data mutasi yang baru.
            $stokBaru = $this->ambilStok(
                $validated['barang_id'],
                $gudangId,
                $validated['sumber']
            );

            $jumlah = $validated['jumlah'];

            // Terapkan pengaruh mutasi yang baru.
            if ($validated['arah'] === 'keluar') {
                if ($stokBaru->jumlah < $jumlah) {
                    throw ValidationException::withMessages([
                        'jumlah' => 'Jumlah barang melebihi stok yang tersedia.',
                    ]);
                }

                $stokBaru->decrement('jumlah', $jumlah);
            } else {
                $stokBaru->increment('jumlah', $jumlah);
            }

            // Perbarui data mutasi.
            $mutasi->update([
                'barang_id' => $validated['barang_id'],
                'gudang_id' => $gudangId,
                'sumber' => $validated['sumber'],
                'tanggal' => $validated['tanggal'],
                'jam' => $validated['jam'],
                'area' => $validated['arah'],
                'jumlah' => $jumlah,
                'keterangan' => $validated['keterangan'] ?? null,
                'tujuan' => $validated['arah'] === 'keluar'
                    ? $validated['tujuan'] : null,
                'kecamatan' => $validated['arah'] === 'keluar'
                    ? $validated['kecamatan'] : null,
                'perihal' => $validated['arah'] === 'keluar'
                    ? $validated['perihal'] : null,
            ]);
        });

        return redirect()
            ->route('upt.mutasi.index')
            ->with('success', 'Data mutasi berhasil diperbarui.');
    }

    public function destroy(MutasiBarang $mutasi)
    {
        $mutasi = $this->mutasiMilikSendiri($mutasi);

        if ($mutasi->barang?->trashed()) {
            return back()->with('error', 'Barang ini sudah dihapus, riwayat mutasinya tidak dapat diubah.');
        }

        if (!in_array($mutasi->area, ['masuk', 'keluar'])) {
            return back()->with(
                'error',
                'Mutasi penyesuaian tidak dapat dihapus melalui halaman ini.'
            );
        }

        $gudangId = $this->gudangId();

        DB::transaction(function () use ($mutasi, $gudangId) {
            $stok = $this->ambilStok(
                $mutasi->barang_id,
                $gudangId,
                $mutasi->sumber
            );

            if ($mutasi->area === 'keluar') {
                $stok->increment('jumlah', $mutasi->jumlah);
            } else {
                if ($stok->jumlah < $mutasi->jumlah) {
                    throw ValidationException::withMessages([
                        'jumlah' => 'Stok tidak mencukupi untuk menghapus mutasi masuk ini. Periksa transaksi berikutnya terlebih dahulu.',
                    ]);
                }

                $stok->decrement('jumlah', $mutasi->jumlah);
            }

            $mutasi->delete();
        });

        return redirect()
            ->route('upt.mutasi.index')
            ->with('success', 'Data mutasi berhasil dihapus.');
    }
}