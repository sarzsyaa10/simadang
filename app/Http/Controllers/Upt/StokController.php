<?php

namespace App\Http\Controllers\Upt;

use App\Http\Controllers\Controller;
use App\Models\Barang;
use App\Models\StokBarang;
use App\Models\MutasiBarang;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class StokController extends Controller
{
    private function gudangId(): int
    {
        $gudangId = auth()->user()->gudang_id;

        abort_if(!$gudangId, 403, 'Akun anda belum ditautkan ke gudang manapun.');

        return $gudangId;
    }

    /**
     * Menampilkan stok barang berdasarkan gudang UPT
     * dan sumber BNPB/APBD.
     */
    public function index(Request $request)
    {
        $kategori = $request->get('kategori', 'logistik_non_permakanan');
        $search   = $request->get('search', $request->get('q'));
        $perPage  = (int) $request->get('per_page', 10);
        $perPage  = in_array($perPage, [10, 25, 50, 100]) ? $perPage : 10;
        $gudangId = $this->gudangId();

        $sort = $request->get('sort', 'nama_barang');
        $direction = $request->get('direction', 'asc');

        $allowedSorts = ['nama_barang', 'stok', 'satuan', 'created_at'];

        if (!in_array($sort, $allowedSorts)) {
            $sort = 'nama_barang';
        }

        if (!in_array($direction, ['asc', 'desc'])) {
            $direction = 'asc';
        }

        $query = Barang::with([
            'stokBarang' => function ($q) use ($gudangId) {
                $q->where('gudang_id', $gudangId)
                    ->orderByRaw("
                        CASE
                            WHEN sumber = 'BNPB' THEN 1
                            WHEN sumber = 'APBD' THEN 2
                            ELSE 3
                        END
                    ");
            }
        ])
            ->whereHas('stokBarang', function ($q) use ($gudangId) {
                $q->where('gudang_id', $gudangId);
            })
            ->where('kategori', $kategori);

        if ($search) {
            $query->where('nama_barang', 'like', "%{$search}%");
        }

        if ($sort === 'stok') {
            $query->orderBy(
                StokBarang::selectRaw('COALESCE(SUM(jumlah), 0)')
                    ->whereColumn('stok_barang.barang_id', 'barang.id')
                    ->where('gudang_id', $gudangId),
                $direction
            );
        } else {
            $query->orderBy($sort, $direction);
        }

        $barang = $query->paginate($perPage)->withQueryString();

        return view('upt.stok.index', compact(
            'barang',
            'kategori',
            'search',
            'sort',
            'direction'
        ));
    }

    /**
     * Form tambah barang.
     */
    public function create(Request $request)
    {
        $kategori = $request->get('kategori', 'logistik_non_permakanan');
        $gudang   = auth()->user()->gudang;

        return view('upt.stok.create', compact('kategori', 'gudang'));
    }


    public function store(Request $request)
    {
        $gudangId = $this->gudangId();

        $request->merge([
            'nama_barang' => trim((string) $request->input('nama_barang')),
            'satuan' => trim((string) $request->input('satuan')),
        ]);

        if (
            !$request->filled('satuan') &&
            $request->filled('satuan_custom')
        ) {
            $request->merge([
                'satuan' => trim($request->input('satuan_custom'))
            ]);
        }

        $validated = $request->validate([
            'nama_barang' => 'required|string|max:150',
            'kategori'    => 'required|in:logistik_non_permakanan,peralatan',
            'sumber'      => 'required|in:BNPB,APBD',
            'satuan'      => 'required|string|max:50',
            'stok'        => 'required|integer|min:0',
            'tanggal'     => 'required|date',
            'jam'         => 'required|date_format:H:i',
            'foto'        => 'nullable|image|max:2048',
            'deskripsi'   => 'nullable|string',
        ]);

        // Normalisasi nama dan satuan.
        $validated['nama_barang'] = trim($validated['nama_barang']);
        $validated['satuan'] = trim($validated['satuan']);

        $fotoPath = null;

        try {
            DB::transaction(function () use (
                $validated,
                $gudangId,
                $request,
                &$fotoPath
            ) {
                $namaNormal = mb_strtolower(
                    trim($validated['nama_barang'])
                );

                // Cari master barang yang sudah memiliki stok
                // pada gudang UPT yang sedang login terlebih dahulu.
                $barang = Barang::whereRaw(
                    'LOWER(TRIM(nama_barang)) = ?',
                    [$namaNormal]
                )
                    ->where('kategori', $validated['kategori'])
                    ->whereHas('stokBarang', function ($q) use ($gudangId) {
                        $q->where('gudang_id', $gudangId);
                    })
                    ->first();

                if (!$barang) {
                    $barang = Barang::whereRaw(
                        'LOWER(TRIM(nama_barang)) = ?',
                        [$namaNormal]
                    )
                        ->where('kategori', $validated['kategori'])
                        ->first();
                }

                if ($barang) {
                    // Bandingkan satuan setelah spasi dibersihkan.
                    $satuanLama = mb_strtolower(
                        trim((string) $barang->satuan)
                    );

                    $satuanBaru = mb_strtolower(
                        trim($validated['satuan'])
                    );

                    if ($satuanLama !== $satuanBaru) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'satuan' => 'Satuan barang yang sudah terdaftar adalah ' . $barang->satuan . '.'
                        ]);
                    }
                } else {
                    // Buat master barang jika benar-benar belum ada.
                    if ($request->hasFile('foto')) {
                        $fotoPath = $request->file('foto')
                            ->store('barang', 'public');
                    }

                    $barang = Barang::create([
                        'nama_barang' => $validated['nama_barang'],
                        'kategori'    => $validated['kategori'],
                        'satuan'      => $validated['satuan'],
                        'foto'        => $fotoPath,
                        'deskripsi'   => $validated['deskripsi'] ?? null,
                    ]);
                }

                $stokSudahAda = StokBarang::where('barang_id', $barang->id)
                    ->where('gudang_id', $gudangId)
                    ->where('sumber', $validated['sumber'])
                    ->exists();

                if ($stokSudahAda) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'sumber' => 'Stok barang dengan sumber ' . $validated['sumber'] . ' sudah tersedia. Silakan gunakan menu edit stok.'
                    ]);
                }

                // Tambahkan baris stok baru dengan sumber berbeda.
                StokBarang::create([
                    'barang_id' => $barang->id,
                    'gudang_id' => $gudangId,
                    'sumber'    => $validated['sumber'],
                    'jumlah'    => $validated['stok'],
                ]);

                // Catat penambahan stok awal ke riwayat mutasi.
                if ($validated['stok'] > 0) {
                    MutasiBarang::create([
                        'barang_id'  => $barang->id,
                        'gudang_id'  => $gudangId,
                        'user_id'    => auth()->id(),
                        'sumber'     => $validated['sumber'],
                        'tanggal'    => $validated['tanggal'],
                        'jam'        => $validated['jam'] . ':00',
                        'area'       => 'masuk',
                        'jumlah'     => $validated['stok'],
                        'keterangan' => 'Penambahan stok awal barang',
                    ]);
                }
            });
        } catch (\Throwable $e) {
            if ($fotoPath) {
                Storage::disk('public')->delete($fotoPath);
            }

            throw $e;
        }

        return redirect()
            ->route('upt.stok.index', [
                'kategori' => $validated['kategori']
            ])
            ->with(
                'success',
                'Barang dan stok sumber ' . $validated['sumber'] . ' berhasil ditambahkan.'
            );
    }

    /**
     * Mengambil stok milik gudang UPT berdasarkan barang dan sumber.
     */
    private function stokMilikSendiri(
        Barang $barang,
        ?string $sumber = null
    ): StokBarang {
        $gudangId = $this->gudangId();

        $query = $barang->stokBarang()
            ->where('gudang_id', $gudangId);

        if ($sumber) {
            abort_if(
                !in_array($sumber, ['BNPB', 'APBD']),
                422,
                'Sumber stok tidak valid.'
            );

            $query->where('sumber', $sumber);
        }

        $daftarStok = $query->get();

        abort_if(
            $daftarStok->isEmpty(),
            403,
            'Stok barang ini bukan milik gudang UPT anda.'
        );

        // Jika belum ada parameter sumber, hanya boleh otomatis
        // memilih apabila barang tersebut memiliki satu sumber.
        abort_if(
            $daftarStok->count() > 1,
            422,
            'Barang memiliki lebih dari satu sumber. Silakan pilih sumber stok terlebih dahulu.'
        );

        return $daftarStok->first();
    }

    /**
     * Form edit stok barang.
     */
    public function edit(Request $request, Barang $stok)
    {
        $sumber = $request->query('sumber');

        $stokBarang = $this->stokMilikSendiri($stok, $sumber);

        $barang = $stok;
        $gudang = auth()->user()->gudang;

        $daftarSatuan = [
            'Buah',
            'Lembar',
            'Batang',
            'Dus',
            'Paket',
            'Set',
            'Unit',
        ];

        $satuanLama = $request->session()->get(
            '_old_input.satuan',
            $barang->satuan
        );

        $satuanTerpilih = in_array($satuanLama, $daftarSatuan)
            ? $satuanLama
            : 'lainnya';

        $satuanCustom = $request->session()->get(
            '_old_input.satuan_custom',
            $satuanTerpilih === 'lainnya' ? $satuanLama : ''
        );

        return view('upt.stok.edit', compact(
            'barang',
            'stokBarang',
            'gudang',
            'satuanTerpilih',
            'satuanCustom'
        ));
    }

    /**
     * Memperbarui data barang dan stok berdasarkan sumber.
     */
    public function update(Request $request, Barang $stok)
    {
        $sumberLama = $request->input('sumber_lama', $request->query('sumber'));

        $stokBarang = $this->stokMilikSendiri($stok, $sumberLama);

        $request->merge([
            'sumber' => $request->input('sumber', $stokBarang->sumber),
        ]);

        if (
            !$request->filled('satuan') &&
            $request->filled('satuan_custom')
        ) {
            $request->merge([
                'satuan' => trim($request->input('satuan_custom'))
            ]);
        }

        $validated = $request->validate([
            'nama_barang' => [
                'required',
                'string',
                'max:150',
                Rule::unique('barang', 'nama_barang')
                    ->ignore($stok->id)
                    ->whereNull('deleted_at'),
            ],
            'sumber'      => 'required|in:BNPB,APBD',
            'satuan'      => 'required|string|max:50',
            'stok'        => 'required|integer|min:0',
            'foto'        => 'nullable|image|max:2048',
            'deskripsi'   => 'nullable|string',
        ]);

        $gudangId = $this->gudangId();

        $sumberSudahAda = StokBarang::where('barang_id', $stok->id)
            ->where('gudang_id', $gudangId)
            ->where('sumber', $validated['sumber'])
            ->where('id', '!=', $stokBarang->id)
            ->exists();

        if ($sumberSudahAda) {
            return back()
                ->withInput()
                ->withErrors([
                    'sumber' => 'Barang dengan sumber ' . $validated['sumber'] . ' sudah tersedia di gudang ini.'
                ]);
        }

        $fotoPathLama = $stok->foto;
        $fotoPathBaru = $fotoPathLama;

        if ($request->hasFile('foto')) {
            $fotoPathBaru = $request->file('foto')->store('barang', 'public');
        }

        try {
            DB::transaction(function () use (
                $stok,
                $stokBarang,
                $validated,
                $fotoPathBaru,
                $gudangId
            ) {
                $stokTerkunci = StokBarang::where('id', $stokBarang->id)
                    ->where('barang_id', $stok->id)
                    ->where('gudang_id', $gudangId)
                    ->lockForUpdate()
                    ->firstOrFail();

                $jumlahLama = (int) $stokTerkunci->jumlah;
                $jumlahBaru = (int) $validated['stok'];

                $sumberLama = $stokTerkunci->sumber;
                $sumberBaru = $validated['sumber'];

                $sumberBerubah = $sumberLama !== $sumberBaru;

                $stok->update([
                    'nama_barang' => $validated['nama_barang'],
                    'satuan'      => $validated['satuan'],
                    'foto'        => $fotoPathBaru,
                    'deskripsi'   => $validated['deskripsi'] ?? null,
                ]);

                $sekarang = now();

                if ($sumberBerubah) {
                    if ($jumlahLama > 0) {
                        MutasiBarang::create([
                            'barang_id'  => $stok->id,
                            'gudang_id'  => $gudangId,
                            'user_id'    => auth()->id(),
                            'sumber'     => $sumberLama,
                            'tanggal'    => $sekarang->toDateString(),
                            'jam'        => $sekarang->format('H:i:s'),
                            'area'       => 'penyesuaian',
                            'jumlah'     => $jumlahLama,
                            'keterangan' => 'Koreksi sumber stok: pengurangan dari sumber ' . $sumberLama,
                        ]);
                    }

                    if ($jumlahBaru > 0) {
                        MutasiBarang::create([
                            'barang_id'  => $stok->id,
                            'gudang_id'  => $gudangId,
                            'user_id'    => auth()->id(),
                            'sumber'     => $sumberBaru,
                            'tanggal'    => $sekarang->toDateString(),
                            'jam'        => $sekarang->format('H:i:s'),
                            'area'       => 'penyesuaian',
                            'jumlah'     => $jumlahBaru,
                            'keterangan' => 'Koreksi sumber stok: penambahan ke sumber ' . $sumberBaru,
                        ]);
                    }
                } else {
                    $selisih = $jumlahBaru - $jumlahLama;

                    if ($selisih !== 0) {
                        MutasiBarang::create([
                            'barang_id'  => $stok->id,
                            'gudang_id'  => $gudangId,
                            'user_id'    => auth()->id(),
                            'sumber'     => $sumberBaru,
                            'tanggal'    => $sekarang->toDateString(),
                            'jam'        => $sekarang->format('H:i:s'),
                            'area'       => 'penyesuaian',
                            'jumlah'     => abs($selisih),
                            'keterangan' => $selisih > 0
                                ? 'Penyesuaian stok opname: penambahan sebanyak ' . abs($selisih)
                                : 'Penyesuaian stok opname: pengurangan sebanyak ' . abs($selisih),
                        ]);
                    }
                }

                $stokTerkunci->update([
                    'sumber' => $sumberBaru,
                    'jumlah' => $jumlahBaru,
                ]);
            });
        } catch (\Throwable $e) {
            if ($request->hasFile('foto') && $fotoPathBaru) {
                Storage::disk('public')->delete($fotoPathBaru);
            }

            throw $e;
        }

        if (
            $request->hasFile('foto') &&
            $fotoPathLama &&
            $fotoPathLama !== $fotoPathBaru
        ) {
            Storage::disk('public')->delete($fotoPathLama);
        }

        return redirect()
            ->route('upt.stok.index', ['kategori' => $stok->kategori])
            ->with('success', 'Barang dan stok sumber ' . $validated['sumber'] . ' berhasil diperbarui.');
    }

    /**
     * Menghapus stok berdasarkan sumber.
     */
    public function destroy(Request $request, Barang $stok)
    {
        $sumber = $request->input('sumber', $request->query('sumber'));

        $stokBarang = $this->stokMilikSendiri($stok, $sumber);

        $kategori = $stok->kategori;

        DB::transaction(function () use ($stokBarang, $stok) {
            // Catat sebagai mutasi keluar agar riwayat tetap seimbang.
            MutasiBarang::catatPenghapusanStok($stokBarang);

            $stokBarang->delete();

            // Master ditandai dihapus (soft delete) hanya bila sudah
            // tidak ada stok di gudang mana pun. Riwayat tetap tersimpan.
            if ($stok->stokBarang()->doesntExist()) {
                $stok->delete();
            }
        });

        return redirect()
            ->route('upt.stok.index', ['kategori' => $kategori])
            ->with('success', 'Stok sumber ' . ($sumber ?? '') . ' berhasil dihapus.');
    }
}