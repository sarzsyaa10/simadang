<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Barang;
use App\Models\Gudang;
use App\Models\MutasiBarang;
use App\Models\StokBarang;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class StokController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | INDEX
    |--------------------------------------------------------------------------
    */

    public function index(Request $request)
    {
        $kategori = $request->get(
            'kategori',
            'logistik_non_permakanan'
        );

        $gudangId = $request->get('gudang_id');

        $search = $request->get(
            'search',
            $request->get('q')
        );

        $perPage = (int) $request->get('per_page', 10);

        $perPage = in_array($perPage, [10, 25, 50, 100])
            ? $perPage
            : 10;

        $sort = $request->get('sort', 'nama_barang');

        $direction = $request->get('direction', 'asc');

        $allowedSorts = [
            'nama_barang',
            'stok',
            'satuan',
            'created_at',
        ];

        if (!in_array($sort, $allowedSorts)) {
            $sort = 'nama_barang';
        }

        if (!in_array($direction, ['asc', 'desc'])) {
            $direction = 'asc';
        }

        $query = Barang::with([
            'stokBarang' => function ($q) use ($gudangId) {
                $q->with('gudang');

                if ($gudangId) {
                    $q->where('gudang_id', $gudangId);
                }

                $q->orderBy('sumber');
            }
        ])
        ->withSum([
            'stokBarang as stok_total' => function ($q) use ($gudangId) {
                if ($gudangId) {
                    $q->where('gudang_id', $gudangId);
                }
            }
        ], 'jumlah')
        ->where('kategori', $kategori);

        if ($gudangId) {
            $query->whereHas('stokBarang', function ($q) use ($gudangId) {
                $q->where('gudang_id', $gudangId);
            });
        }

        if ($search) {
            $query->where(
                'nama_barang',
                'like',
                "%{$search}%" 
            );
        }

        if ($sort === 'stok') {
            $query->orderBy('stok_total', $direction);
        } else {
            $query->orderBy($sort, $direction);
        }

        $barang = $query->paginate($perPage)->withQueryString();

        $gudangList = Gudang::orderBy('nama_gudang')->get();

        return view('admin.stok.index', compact(
            'barang',
            'gudangList',
            'kategori',
            'gudangId',
            'search',
            'sort',
            'direction'
        ));
    }

    /*
    |--------------------------------------------------------------------------
    | CREATE
    |--------------------------------------------------------------------------
    */

    public function create(Request $request)
    {
        $kategori = $request->get(
            'kategori',
            'logistik_non_permakanan'
        );

        $gudangId = $request->get('gudang_id');

        $gudangList = Gudang::orderBy('nama_gudang')->get();

        return view('admin.stok.create', compact(
            'kategori',
            'gudangList',
            'gudangId'
        ));
    }

    /*
    |--------------------------------------------------------------------------
    | STORE
    |--------------------------------------------------------------------------
    */

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nama_barang'   => 'required|string|max:150',
            'kategori'      => 'required|in:logistik_non_permakanan,peralatan',
            'sumber'        => 'required|in:BNPB,APBD',
            'satuan'        => 'required|string|max:50',
            'satuan_custom' => 'nullable|string|max:50',
            'gudang_id'     => 'required|exists:gudang,id',
            'stok'          => 'required|integer|min:0',
            'tanggal'       => 'required|date',
            'jam'           => 'required',
            'foto'          => 'nullable|image|max:2048',
            'deskripsi'     => 'nullable|string',
        ]);

        // Proses satuan custom.
        $validated['satuan'] = $this->resolveSatuan($validated);

        $validated['nama_barang'] = trim($validated['nama_barang']);

        $fotoPath = null;
        $fotoDipakai = false;

        if ($request->hasFile('foto')) {
            $fotoPath = $request->file('foto')->store(
                'barang',
                'public'
            );
        }

        try {
            DB::transaction(function () use (
                $validated,
                $fotoPath,
                &$fotoDipakai
            ) {
                /*
                 * Cari master barang berdasarkan nama dan kategori.
                 * Sumber tidak disimpan di master barang.
                 */
                $barang = Barang::where(
                    'nama_barang',
                    $validated['nama_barang']
                )
                ->where('kategori', $validated['kategori'])
                ->lockForUpdate()
                ->first();

                // Master barang belum ada.
                if (!$barang) {
                    $barang = Barang::create([
                        'nama_barang' => $validated['nama_barang'],
                        'kategori'    => $validated['kategori'],
                        'satuan'      => $validated['satuan'],
                        'foto'        => $fotoPath,
                        'deskripsi'   => $validated['deskripsi'] ?? null,
                    ]);

                    $fotoDipakai = true;
                } else {
                    /*
                     * Master sudah ada.
                     * Satuan harus sama.
                     */
                    if (
                        strcasecmp(
                            trim($barang->satuan),
                            trim($validated['satuan'])
                        ) !== 0
                    ) {
                        throw ValidationException::withMessages([
                            'satuan' => 'Barang dengan nama tersebut sudah terdaftar menggunakan satuan '
                                . $barang->satuan . '.',
                        ]);
                    }

                    // Isi foto/deskripsi jika master belum memilikinya.
                    $perubahan = [];

                    if (!$barang->foto && $fotoPath) {
                        $perubahan['foto'] = $fotoPath;
                        $fotoDipakai = true;
                    }

                    if (
                        !$barang->deskripsi &&
                        !empty($validated['deskripsi'])
                    ) {
                        $perubahan['deskripsi'] = $validated['deskripsi'];
                    }

                    if (!empty($perubahan)) {
                        $barang->update($perubahan);
                    }
                }

                /*
                 * Stok dibedakan berdasarkan:
                 * barang + gudang + sumber.
                 */
                $stokBarang = StokBarang::firstOrCreate(
                    [
                        'barang_id' => $barang->id,
                        'gudang_id' => $validated['gudang_id'],
                        'sumber'    => $validated['sumber'],
                    ],
                    [
                        'jumlah' => 0,
                    ]
                );

                // Tambahkan jumlah stok.
                if ($validated['stok'] > 0) {
                    $stokBarang->increment(
                        'jumlah',
                        $validated['stok']
                    );

                    // Catat penambahan stok awal.
                    MutasiBarang::create([
                        'barang_id'  => $barang->id,
                        'gudang_id'  => $validated['gudang_id'],
                        'user_id'    => auth()->id(),
                        'sumber'     => $validated['sumber'],
                        'tanggal'    => $validated['tanggal'],
                        'jam'        => $validated['jam'],
                        'area'       => 'masuk',
                        'jumlah'     => $validated['stok'],
                        'keterangan' => 'Penambahan stok awal barang',
                    ]);
                }
            });
        } catch (\Throwable $e) {
            // Bersihkan foto jika proses gagal.
            if ($fotoPath) {
                Storage::disk('public')->delete($fotoPath);
            }

            throw $e;
        }

        // Bersihkan foto jika master sudah punya foto
        // sehingga foto baru tidak digunakan.
        if ($fotoPath && !$fotoDipakai) {
            Storage::disk('public')->delete($fotoPath);
        }

        return redirect()
            ->route('admin.stok.index', [
                'kategori'  => $validated['kategori'],
                'gudang_id' => $validated['gudang_id'],
            ])
            ->with('success', 'Barang dan stok berhasil ditambahkan.');
    }

    /*
    |--------------------------------------------------------------------------
    | HELPER SATUAN
    |--------------------------------------------------------------------------
    */

    private function resolveSatuan(array $validated): string
    {
        if ($validated['satuan'] !== 'lainnya') {
            return trim($validated['satuan']);
        }

        $satuanCustom = trim(
            $validated['satuan_custom'] ?? ''
        );

        if ($satuanCustom === '') {
            throw ValidationException::withMessages([
                'satuan_custom' => 'Satuan custom wajib diisi.',
            ]);
        }

        if (mb_strlen($satuanCustom) > 50) {
            throw ValidationException::withMessages([
                'satuan_custom' => 'Satuan maksimal 50 karakter.',
            ]);
        }

        return $satuanCustom;
    }

    /*
    |--------------------------------------------------------------------------
    | HELPER STOK
    |--------------------------------------------------------------------------
    */

    private function resolveStokBarang(
        Barang $barang,
        ?int $stokId
    ): StokBarang {
        abort_if(
            !$stokId,
            404,
            'ID stok tidak ditemukan.'
        );

        $stokBarang = StokBarang::where('barang_id', $barang->id)
            ->where('id', $stokId)
            ->first();

        abort_if(
            !$stokBarang,
            404,
            'Data stok barang tidak ditemukan.'
        );

        return $stokBarang;
    }

    /*
    |--------------------------------------------------------------------------
    | EDIT
    |--------------------------------------------------------------------------
    */

    public function edit(Request $request, Barang $stok)
    {
        $barang = $stok;

        $stokBarang = $this->resolveStokBarang(
            $barang,
            $request->integer('stok_id') ?: null
        );

        $gudangList = Gudang::orderBy('nama_gudang')->get();

        return view('admin.stok.edit', compact(
            'barang',
            'stokBarang',
            'gudangList'
        ));
    }

    /*
    |--------------------------------------------------------------------------
    | UPDATE
    |--------------------------------------------------------------------------
    */

    public function update(Request $request, Barang $stok)
    {
        $validated = $request->validate([
            'stok_id'       => 'required|exists:stok_barang,id',
            'nama_barang'   => 'required|string|max:150',
            'satuan'        => 'required|string|max:50',
            'satuan_custom' => 'nullable|string|max:50',
            'gudang_id'     => 'required|exists:gudang,id',
            'sumber'        => 'required|in:BNPB,APBD',
            'stok'          => 'required|integer|min:0',
            'foto'          => 'nullable|image|max:2048',
            'deskripsi'     => 'nullable|string',
        ]);

        // Proses satuan custom.
        $validated['satuan'] = $this->resolveSatuan($validated);

        $validated['nama_barang'] = trim($validated['nama_barang']);

        $stokBarang = $this->resolveStokBarang(
            $stok,
            (int) $validated['stok_id']
        );

        /*
         * Gudang tidak boleh diubah melalui Edit Stok.
         * Gunakan Mutasi Barang.
         */
        if (
            (int) $validated['gudang_id'] !==
            (int) $stokBarang->gudang_id
        ) {
            throw ValidationException::withMessages([
                'gudang_id' => 'Gudang tidak dapat diganti melalui Edit Stok. '
                    . 'Gunakan menu Mutasi Barang untuk memindahkan stok.',
            ]);
        }

        /*
         * Cegah nama master barang duplikat
         * pada kategori yang sama.
         */
        $barangDuplikat = Barang::where(
            'nama_barang',
            $validated['nama_barang']
        )
        ->where('kategori', $stok->kategori)
        ->where('id', '!=', $stok->id)
        ->exists();

        if ($barangDuplikat) {
            throw ValidationException::withMessages([
                'nama_barang' => 'Nama barang tersebut sudah terdaftar.',
            ]);
        }

        $fotoLama = $stok->foto;
        $fotoPathBaru = null;

        if ($request->hasFile('foto')) {
            $fotoPathBaru = $request->file('foto')->store(
                'barang',
                'public'
            );
        }

        $gudangId = $stokBarang->gudang_id;

        try {
            DB::transaction(function () use (
                $validated,
                $stok,
                $stokBarang,
                $fotoPathBaru
            ) {
                // Kunci stok agar tidak berubah bersamaan.
                $stokBarang = StokBarang::where(
                    'id',
                    $stokBarang->id
                )
                ->lockForUpdate()
                ->firstOrFail();

                $jumlahLama = (int) $stokBarang->jumlah;
                $jumlahBaru = (int) $validated['stok'];

                $sumberLama = $stokBarang->sumber;
                $sumberBaru = $validated['sumber'];

                $sumberBerubah = $sumberLama !== $sumberBaru;

                /*
                 * Perbarui master barang.
                 * Nama dan satuan berlaku untuk seluruh stok
                 * barang ini, di semua gudang dan sumber.
                 */
                $stok->update([
                    'nama_barang' => $validated['nama_barang'],
                    'satuan'      => $validated['satuan'],
                    'foto'        => $fotoPathBaru ?: $stok->foto,
                    'deskripsi'   => $validated['deskripsi'] ?? null,
                ]);

                /*
                 * SUMBER BERUBAH
                 *
                 * Stok dari sumber lama dihapus.
                 * Jumlah pada form dimasukkan ke sumber baru.
                 * Jika sumber baru sudah ada, stok digabung.
                 */
                if ($sumberBerubah) {
                    $stokTujuan = null;

                    if ($jumlahBaru > 0) {
                        $stokTujuan = StokBarang::where(
                            'barang_id',
                            $stok->id
                        )
                        ->where(
                            'gudang_id',
                            $stokBarang->gudang_id
                        )
                        ->where('sumber', $sumberBaru)
                        ->lockForUpdate()
                        ->first();

                        if (!$stokTujuan) {
                            $stokTujuan = StokBarang::create([
                                'barang_id' => $stok->id,
                                'gudang_id' => $stokBarang->gudang_id,
                                'sumber'    => $sumberBaru,
                                'jumlah'    => 0,
                            ]);
                        }

                        // Gabungkan ke sumber baru.
                        $stokTujuan->increment(
                            'jumlah',
                            $jumlahBaru
                        );
                    }

                    $sekarang = now();

                    // Catat pengurangan sumber lama.
                    if ($jumlahLama > 0) {
                        MutasiBarang::create([
                            'barang_id'  => $stok->id,
                            'gudang_id'  => $stokBarang->gudang_id,
                            'user_id'    => auth()->id(),
                            'sumber'     => $sumberLama,
                            'tanggal'    => $sekarang->toDateString(),
                            'jam'        => $sekarang->format('H:i:s'),
                            'area'       => 'penyesuaian',
                            'jumlah'     => $jumlahLama,
                            'keterangan' => 'Koreksi sumber stok: pengurangan dari sumber '
                                . ($sumberLama ?: 'Belum ditentukan'),
                        ]);
                    }

                    // Catat penambahan sumber baru.
                    if ($jumlahBaru > 0) {
                        MutasiBarang::create([
                            'barang_id'  => $stok->id,
                            'gudang_id'  => $stokBarang->gudang_id,
                            'user_id'    => auth()->id(),
                            'sumber'     => $sumberBaru,
                            'tanggal'    => $sekarang->toDateString(),
                            'jam'        => $sekarang->format('H:i:s'),
                            'area'       => 'penyesuaian',
                            'jumlah'     => $jumlahBaru,
                            'keterangan' => 'Koreksi sumber stok: penambahan ke sumber '
                                . $sumberBaru,
                        ]);
                    }

                    // Hapus baris stok dari sumber lama.
                    $stokBarang->delete();
                } else {
                    /*
                     * SUMBER TIDAK BERUBAH
                     *
                     * Stok opname.
                     * Jumlah stok diperbarui sesuai input.
                     */
                    $selisih = $jumlahBaru - $jumlahLama;

                    $stokBarang->update([
                        'jumlah' => $jumlahBaru,
                    ]);

                    // Catat penyesuaian jika ada selisih.
                    if ($selisih !== 0) {
                        $sekarang = now();

                        MutasiBarang::create([
                            'barang_id'  => $stok->id,
                            'gudang_id'  => $stokBarang->gudang_id,
                            'user_id'    => auth()->id(),
                            'sumber'     => $sumberBaru,
                            'tanggal'    => $sekarang->toDateString(),
                            'jam'        => $sekarang->format('H:i:s'),
                            'area'       => 'penyesuaian',
                            'jumlah'     => abs($selisih),
                            'keterangan' => $selisih > 0
                                ? 'Penyesuaian stok opname: penambahan sebanyak '
                                    . abs($selisih)
                                : 'Penyesuaian stok opname: pengurangan sebanyak '
                                    . abs($selisih),
                        ]);
                    }
                }
            });
        } catch (\Throwable $e) {
            // Bersihkan foto baru jika transaksi gagal.
            if ($fotoPathBaru) {
                Storage::disk('public')->delete($fotoPathBaru);
            }

            throw $e;
        }

        // Hapus foto lama setelah update berhasil.
        if ($fotoPathBaru && $fotoLama) {
            Storage::disk('public')->delete($fotoLama);
        }

        return redirect()
            ->route('admin.stok.index', [
                'kategori'  => $stok->kategori,
                'gudang_id' => $gudangId,
            ])
            ->with('success', 'Stok barang berhasil diperbarui.');
    }

    /*
    |--------------------------------------------------------------------------
    | DESTROY
    |--------------------------------------------------------------------------
    */

    public function destroy(Request $request, Barang $stok)
    {
        $kategori = $stok->kategori;

        $stokId = $request->integer('stok_id') ?: null;

        $fotoBarang = null;
        $gudangId = null;
        $masterDihapus = false;

        DB::transaction(function () use (
            $stok,
            $stokId,
            &$fotoBarang,
            &$gudangId,
            &$masterDihapus
        ) {
            /*
             * Jika master masih memiliki stok,
             * hapus hanya stok yang dipilih.
             */
            if ($stok->stokBarang()->exists()) {
                $stokBarang = $this->resolveStokBarang(
                    $stok,
                    $stokId
                );

                $stokBarang = StokBarang::where(
                    'id',
                    $stokBarang->id
                )
                ->lockForUpdate()
                ->firstOrFail();

                $gudangId = $stokBarang->gudang_id;

                $stokBarang->delete();

                // Jika stok lainnya masih ada, master dipertahankan.
                if ($stok->stokBarang()->exists()) {
                    return;
                }
            }

            /*
             * Master tanpa stok:
             * cek apakah masih digunakan histori.
             */
            $adaHistoriMutasi = MutasiBarang::where(
                'barang_id',
                $stok->id
            )->exists();

            $adaHistoriDistribusi = Schema::hasTable('distribusi_detail')
                && DB::table('distribusi_detail')
                    ->where('barang_id', $stok->id)
                    ->exists();

            $adaHistoriPermohonan = Schema::hasTable('permohonan_bantuan_detail')
                && DB::table('permohonan_bantuan_detail')
                    ->where('barang_id', $stok->id)
                    ->exists();

            /*
             * Master hanya dihapus jika tidak memiliki
             * stok maupun histori transaksi.
             */
            if (
                !$adaHistoriMutasi &&
                !$adaHistoriDistribusi &&
                !$adaHistoriPermohonan
            ) {
                $fotoBarang = $stok->foto;

                $stok->delete();

                $masterDihapus = true;
            }
        });

        // Hapus file foto hanya jika master berhasil dihapus.
        if ($masterDihapus && $fotoBarang) {
            Storage::disk('public')->delete($fotoBarang);
        }

        return redirect()
            ->route('admin.stok.index', array_filter([
                'kategori'  => $kategori,
                'gudang_id' => $gudangId,
            ]))
            ->with(
                'success',
                'Data stok berhasil dihapus.'
            );
    }
}