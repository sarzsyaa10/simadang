<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Barang;
use App\Models\Gudang;
use App\Models\MutasiBarang;
use App\Models\StokBarang;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MutasiController extends Controller
{
    public function index(Request $request)
    {
        $kategori = $request->get('kategori', 'logistik_non_permakanan');
        $gudangId = $request->get('gudang_id');
        $search   = $request->get('q');
        $perPage  = (int) $request->get('per_page', 10);
        $perPage  = in_array($perPage, [10, 25, 50, 100]) ? $perPage : 10;

        $sort      = $request->get('sort', 'tanggal');
        $direction = $request->get('direction', 'desc');

        $allowedSorts = ['tanggal', 'nama_barang', 'gudang', 'area', 'jumlah'];

        if (!in_array($sort, $allowedSorts)) {
            $sort = 'tanggal';
        }

        if (!in_array($direction, ['asc', 'desc'])) {
            $direction = 'desc';
        }

        $query = MutasiBarang::with(['barang', 'gudang'])
            ->whereHas('barang', function ($q) use ($kategori) {
                $q->withTrashed()->where('kategori', $kategori);
            });

        if ($gudangId) {
            $query->where('gudang_id', $gudangId);
        }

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
        } elseif ($sort === 'gudang') {
            $query->orderBy(
                Gudang::select('nama_gudang')
                    ->whereColumn('gudang.id', 'mutasi_barang.gudang_id')
                    ->limit(1),
                $direction
            );
        } else {
            $query->orderBy($sort, $direction)->orderBy('jam', $direction);
        }

        $mutasi     = $query->paginate($perPage)->withQueryString();
        $gudangList = Gudang::orderBy('nama_gudang')->get();

        return view('admin.mutasi.index', compact(
            'mutasi',
            'gudangList',
            'kategori',
            'gudangId',
            'search',
            'sort',
            'direction'
        ));
    }

    public function createMasuk(Request $request)
    {
        $kategori   = $request->get('kategori', 'logistik_non_permakanan');
        $gudangId   = $request->get('gudang_id');
        $barangList = Barang::where('kategori', $kategori)->orderBy('nama_barang')->get();
        $gudangList = Gudang::orderBy('nama_gudang')->get();
        $arah       = 'masuk';

        return view('admin.mutasi.create', compact('barangList', 'gudangList', 'gudangId', 'kategori', 'arah'));
    }


    public function createKeluar(Request $request)
    {
        $kategori = $request->get('kategori', 'logistik_non_permakanan');
        $gudangId = $request->get('gudang_id');

        $barangList = Barang::where('kategori', $kategori)
            ->whereHas('stokBarang', function ($q) {
                $q->where('jumlah', '>', 0)
                ->whereIn('sumber', ['BNPB', 'APBD']);
            })
            ->with(['stokBarang' => function ($q) {
                $q->where('jumlah', '>', 0)
                ->whereIn('sumber', ['BNPB', 'APBD']);
            }])
            ->orderBy('nama_barang')
            ->get();

        $barangList->each(function ($b) {
            $b->stok_per_gudang_sumber = $b->stokBarang
                ->groupBy('gudang_id')
                ->map(function ($stokGudang) {
                    return $stokGudang->mapWithKeys(function ($stok) {
                        return [$stok->sumber => $stok->jumlah];
                    })->all();
                })->all();
        });

        $gudangList = Gudang::orderBy('nama_gudang')->get();
        $arah = 'keluar';

        return view('admin.mutasi.create', compact(
            'barangList',
            'gudangList',
            'gudangId',
            'kategori',
            'arah'
        ));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'barang_id'  => 'required|exists:barang,id',
            'gudang_id'  => 'required|exists:gudang,id',
            'sumber'     => 'required|in:BNPB,APBD',
            'tanggal'    => 'required|date',
            'jam'        => 'required',
            'arah'       => 'required|in:masuk,keluar',
            'jumlah'     => 'required|integer|min:1',
            'keterangan' => 'nullable|string|max:255',
        ]);

        $kategori = Barang::findOrFail($validated['barang_id'])->kategori;
        $disesuaikan = false;

        DB::transaction(function () use ($validated, &$disesuaikan) {
            $stok = $this->ambilStokTerkunci(
                $validated['barang_id'],
                $validated['gudang_id'],
                $validated['sumber'],
                $validated['arah'] === 'masuk'
            );

            $jumlah = $validated['jumlah'];

            if ($validated['arah'] === 'keluar') {
                if (!$stok || $stok->jumlah <= 0) {
                    throw ValidationException::withMessages([
                        'jumlah' => 'Stok dengan sumber tersebut belum tersedia di gudang yang dipilih.',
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
                'barang_id'  => $validated['barang_id'],
                'gudang_id'  => $validated['gudang_id'],
                'sumber'     => $validated['sumber'],
                'user_id'    => auth()->id(),
                'tanggal'    => $validated['tanggal'],
                'jam'        => $validated['jam'],
                'area'       => $validated['arah'],
                'jumlah'     => $jumlah,
                'keterangan' => $validated['keterangan'] ?? null,
            ]);
        });

        $redirect = redirect()->route('admin.mutasi.index', [
            'kategori' => $kategori,
        ]);

        return $disesuaikan
            ? $redirect->with('warning', 'Jumlah melebihi stok tersedia. Jumlah otomatis disesuaikan dengan stok maksimal.')
            : $redirect->with('success', 'Mutasi barang berhasil disimpan.');
    }

    public function edit(MutasiBarang $mutasi)
    {
        if ($mutasi->barang?->trashed()) {
            return back()->with('error', 'Barang ini sudah dihapus, riwayat mutasinya tidak dapat diubah.');
        }

        $mutasi->load('barang', 'gudang');

        $barangList = Barang::where('kategori', $mutasi->barang->kategori)
            ->with(['stokBarang' => function ($q) {
                $q->where('jumlah', '>', 0);
            }])
            ->orderBy('nama_barang')
            ->get();

        $barangList->each(function ($b) use ($mutasi) {
            $stokPerGudangSumber = $b->stokBarang
                ->groupBy('gudang_id')
                ->map(function ($stokGudang) {
                    return $stokGudang->mapWithKeys(function ($stok) {
                        return [$stok->sumber => $stok->jumlah];
                    })->all();
                })->all();

            // Kembalikan jumlah transaksi keluar lama ke stok tersedia
            // agar transaksi tersebut tetap bisa dipilih saat diedit.
            if (
                $b->id == $mutasi->barang_id &&
                $mutasi->area === 'keluar'
            ) {
                $gudangId = $mutasi->gudang_id;
                $sumber = $mutasi->sumber;

                $stokPerGudangSumber[$gudangId] =
                    $stokPerGudangSumber[$gudangId] ?? [];

                $stokPerGudangSumber[$gudangId][$sumber] =
                    ($stokPerGudangSumber[$gudangId][$sumber] ?? 0)
                    + $mutasi->jumlah;
            }

            $b->stok_per_gudang_sumber = $stokPerGudangSumber;
        });

        $gudangList = Gudang::orderBy('nama_gudang')->get();

        return view('admin.mutasi.edit', compact(
            'mutasi',
            'barangList',
            'gudangList'
        ));
    }

    public function update(Request $request, MutasiBarang $mutasi)
    {
        if ($mutasi->barang?->trashed()) {
            return back()->with('error', 'Barang ini sudah dihapus, riwayat mutasinya tidak dapat diubah.');
        }

        $validated = $request->validate([
            'barang_id'  => 'required|exists:barang,id',
            'gudang_id'  => 'required|exists:gudang,id',
            'sumber'     => 'required|in:BNPB,APBD',
            'tanggal'    => 'required|date',
            'jam'        => 'required',
            'arah'       => 'required|in:masuk,keluar',
            'jumlah'     => 'required|integer|min:1',
            'keterangan' => 'nullable|string|max:255',
        ]);

        if (!in_array($mutasi->area, ['masuk', 'keluar'])) {
            return back()->with('error', 'Jenis mutasi ini tidak dapat diedit melalui form ini.');
        }

        $kategori = Barang::findOrFail($validated['barang_id'])->kategori;
        $disesuaikan = false;

        DB::transaction(function () use ($validated, $mutasi, &$disesuaikan) {

            // 1. Kembalikan dampak transaksi lama ke stok asal.
            $stokLama = $this->ambilStokTerkunci(
                $mutasi->barang_id,
                $mutasi->gudang_id,
                $mutasi->sumber,
                false
            );

            if (!$stokLama) {
                throw ValidationException::withMessages([
                    'sumber' => 'Data stok dari transaksi lama tidak ditemukan.',
                ]);
            }

            if ($mutasi->area === 'masuk') {
                if ($stokLama->jumlah < $mutasi->jumlah) {
                    throw ValidationException::withMessages([
                        'jumlah' => 'Stok saat ini tidak mencukupi untuk membatalkan transaksi masuk lama.',
                    ]);
                }

                $stokLama->decrement('jumlah', $mutasi->jumlah);
            } else {
                $stokLama->increment('jumlah', $mutasi->jumlah);
            }

            // 2. Terapkan transaksi baru ke sumber yang dipilih.
            $stokBaru = $this->ambilStokTerkunci(
                $validated['barang_id'],
                $validated['gudang_id'],
                $validated['sumber'],
                $validated['arah'] === 'masuk'
            );

            $jumlah = $validated['jumlah'];

            if ($validated['arah'] === 'keluar') {
                if (!$stokBaru || $stokBaru->jumlah <= 0) {
                    throw ValidationException::withMessages([
                        'jumlah' => 'Stok dari sumber yang dipilih tidak tersedia.',
                    ]);
                }

                if ($jumlah > $stokBaru->jumlah) {
                    $jumlah = $stokBaru->jumlah;
                    $disesuaikan = true;
                }

                $stokBaru->decrement('jumlah', $jumlah);
            } else {
                $stokBaru->increment('jumlah', $jumlah);
            }

            // 3. Perbarui riwayat transaksi.
            $mutasi->update([
                'barang_id'  => $validated['barang_id'],
                'gudang_id'  => $validated['gudang_id'],
                'sumber'     => $validated['sumber'],
                'tanggal'    => $validated['tanggal'],
                'jam'        => $validated['jam'],
                'area'       => $validated['arah'],
                'jumlah'     => $jumlah,
                'keterangan' => $validated['keterangan'] ?? null,
            ]);
        });

        $redirect = redirect()->route('admin.mutasi.index', [
            'kategori' => $kategori,
        ]);

        return $disesuaikan
            ? $redirect->with('warning', 'Jumlah melebihi stok tersedia. Jumlah otomatis disesuaikan dengan stok maksimal.')
            : $redirect->with('success', 'Mutasi barang berhasil diperbarui.');
    }

    public function destroy(MutasiBarang $mutasi)
    {
        if ($mutasi->barang?->trashed()) {
            return back()->with('error', 'Barang ini sudah dihapus, riwayat mutasinya tidak dapat diubah.');
        }

        $kategori = $mutasi->barang->kategori;

        DB::transaction(function () use ($mutasi) {
            $stok = $this->ambilStokTerkunci(
                $mutasi->barang_id,
                $mutasi->gudang_id,
                $mutasi->sumber,
                false
            );

            if (!$stok) {
                throw ValidationException::withMessages([
                    'sumber' => 'Data stok dari transaksi ini tidak ditemukan.',
                ]);
            }

            if ($mutasi->area === 'masuk') {
                if ($stok->jumlah < $mutasi->jumlah) {
                    throw ValidationException::withMessages([
                        'jumlah' => 'Stok tidak mencukupi untuk menghapus transaksi masuk ini.',
                    ]);
                }

                $stok->decrement('jumlah', $mutasi->jumlah);
            } elseif ($mutasi->area === 'keluar') {
                $stok->increment('jumlah', $mutasi->jumlah);
            }

            $mutasi->delete();
        });

        return redirect()
            ->route('admin.mutasi.index', ['kategori' => $kategori])
            ->with('success', 'Data mutasi berhasil dihapus.');
    }

    private function ambilStokTerkunci(
    $barangId,
    $gudangId,
    $sumber,
    $buatJikaTidakAda = false
    ) {
        $stok = StokBarang::where('barang_id', $barangId)
            ->where('gudang_id', $gudangId)
            ->where('sumber', $sumber)
            ->lockForUpdate()
            ->first();

        if (!$stok && $buatJikaTidakAda) {
            $stok = StokBarang::create([
                'barang_id' => $barangId,
                'gudang_id' => $gudangId,
                'sumber'    => $sumber,
                'jumlah'    => 0,
            ]);
        }

        return $stok;
    }
}
