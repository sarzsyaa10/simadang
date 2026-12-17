@extends('layouts.upt')

@php
    $pageTitle = $arah === 'keluar' ? 'Tambah Stok Barang Keluar' : 'Tambah Stok Barang Masuk';
@endphp

@section('title', $pageTitle)

@section('content')

<div class="flex items-center gap-2 mb-5">
    <a href="{{ route('upt.mutasi.index') }}"
       class="text-[#0f1f3d] hover:text-blue-700 transition translate-y-1">
        <iconify-icon icon="mdi:arrow-left" width="28" height="28"></iconify-icon>
    </a>

    <h1 class="text-2xl md:text-3xl font-bold text-[#0f1f3d]">
        {{ $pageTitle }}
    </h1>
</div>

<div class="bg-white rounded-lg shadow p-6 overflow-hidden">
    <div class="bg-[#0f1f3d] text-white px-6 py-3.5 -mx-6 -mt-6 mb-5 rounded-t-lg">
        <h2 class="font-semibold">
            {{ $arah === 'keluar' ? 'Tambah Stok Barang Keluar' : 'Tambah Stok Barang Masuk' }}
        </h2>
    </div>

    <form method="POST" action="{{ route('upt.mutasi.store') }}" class="space-y-4"
          x-data="{{ $arah === 'keluar' ? 'mutasiKeluarForm()' : '{}' }}">
        @csrf

        <input type="hidden" name="arah" value="{{ $arah }}">

        @if ($arah === 'keluar' && $errors->any())
            <div class="bg-red-50 border border-red-200 text-red-700 text-sm rounded px-4 py-3">
                <ul class="list-disc pl-5 space-y-1">
                    @foreach (array_unique($errors->all()) as $pesan)
                        <li>{{ $pesan }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($arah !== 'keluar')
        {{-- Nama Barang --}}
        <div>
            <label class="block text-sm font-semibold text-gray-700 mb-1">
                Nama Barang
            </label>

            <select name="barang_id" id="barang_id" required
                    class="w-full border border-gray-300 rounded px-3 py-2 text-sm">
                <option value="">Pilih Barang</option>

                @foreach ($barangList as $b)
                    <option
                        value="{{ $b->id }}"
                        @if ($arah === 'keluar')
                            data-stok-map='@json($b->stok_map ?? [])'
                        @endif
                        data-satuan="{{ $b->satuan }}"
                        @selected(old('barang_id') == $b->id)
                    >
                        {{ $b->nama_barang }} ({{ $b->satuan }})
                    </option>
                @endforeach
            </select>

            @if ($arah === 'keluar')
                <p class="text-xs text-gray-400 mt-1">
                    Hanya menampilkan barang yang memiliki stok di gudang Anda.
                </p>

                <p id="stok-tersedia-hint"
                   class="text-xs font-semibold text-blue-700 mt-1 hidden"></p>
            @endif

            @error('barang_id')
                <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
            @enderror
        </div>

        {{-- Sumber Barang --}}
        <div>
            <label class="block text-sm font-semibold text-gray-700 mb-1">
                Sumber Barang
            </label>

            <select name="sumber" id="sumber" required
                    class="w-full border border-gray-300 rounded px-3 py-2 text-sm">
                <option value="">Pilih Sumber</option>
                <option value="BNPB" @selected(old('sumber') === 'BNPB')>
                    BNPB
                </option>
                <option value="APBD" @selected(old('sumber') === 'APBD')>
                    APBD
                </option>
            </select>

            @error('sumber')
                <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
            @enderror
        </div>
        @endif

        {{-- Tanggal dan Jam --}}
        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1">
                    Tanggal
                </label>

                <input type="date" name="tanggal"
                       value="{{ old('tanggal', now()->format('Y-m-d')) }}"
                       required
                       class="w-full border border-gray-300 rounded px-3 py-2 text-sm">

                @error('tanggal')
                    <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1">
                    Jam
                </label>

                <input type="time" name="jam"
                       value="{{ old('jam', now()->format('H:i')) }}"
                       required
                       class="w-full border border-gray-300 rounded px-3 py-2 text-sm">

                @error('jam')
                    <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
                @enderror
            </div>
        </div>

        @if ($arah === 'keluar')
            {{-- Daftar Barang --}}
            <div class="border-t border-gray-200 pt-4">
                <h3 class="text-sm font-bold text-[#0f1f3d] mb-1">
                    Daftar Barang
                </h3>

                <p class="text-xs text-gray-400 mb-3">
                    Hanya menampilkan barang yang memiliki stok di gudang Anda.
                    Pilih sumber terlebih dahulu agar daftar barang menyesuaikan.
                </p>

                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-[#0f1f3d] text-white text-left">
                            <tr>
                                <th class="p-2 font-semibold w-1/4">Sumber</th>
                                <th class="p-2 font-semibold">Nama Barang</th>
                                <th class="p-2 font-semibold w-1/4">Jumlah</th>
                                <th class="p-2 font-semibold w-16">Aksi</th>
                            </tr>
                        </thead>

                        <tbody>
                            <template x-for="(row, index) in rows" :key="index">
                                <tr class="border-b border-gray-300 align-top">
                                    <td class="p-2">
                                        <select :name="'barang[' + index + '][sumber]'"
                                                x-model="row.sumber"
                                                @change="sumberBerubah(row)"
                                                required
                                                class="w-full border border-gray-300 rounded px-3 py-2 text-sm bg-white">
                                            <option value="">Pilih Sumber</option>
                                            <option value="BNPB">BNPB</option>
                                            <option value="APBD">APBD</option>
                                        </select>
                                    </td>

                                    <td class="p-2">
                                        <select :name="'barang[' + index + '][barang_id]'"
                                                x-model="row.barang_id"
                                                required
                                                class="w-full border border-gray-300 rounded px-3 py-2 text-sm bg-white">
                                            <option value="">Pilih Barang</option>
                                            <template x-for="b in barangTersedia(row)" :key="b.id">
                                                <option :value="b.id"
                                                        :selected="String(b.id) === String(row.barang_id)"
                                                        x-text="b.nama + ' (' + b.satuan + ')'"></option>
                                            </template>
                                        </select>

                                        <p x-show="stokTersedia(row) !== null"
                                           class="text-xs font-semibold text-blue-700 mt-1"
                                           x-text="'Stok ' + row.sumber + ' tersedia: ' + stokTersedia(row) + ' ' + satuan(row)"></p>
                                    </td>

                                    <td class="p-2">
                                        <input type="number"
                                               :name="'barang[' + index + '][jumlah]'"
                                               x-model="row.jumlah"
                                               :max="stokTersedia(row)"
                                               min="1" placeholder="Jumlah" required
                                               class="w-full border border-gray-300 rounded px-3 py-2 text-sm">
                                    </td>

                                    <td class="p-2">
                                        <button type="button" @click="removeRow(index)"
                                                class="text-red-500 hover:text-red-700 mt-1"
                                                title="Hapus baris">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 inline" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" />
                                            </svg>
                                        </button>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                <button type="button" @click="addRow()"
                        class="px-4 py-2.5 rounded bg-[#0f1f3d] hover:bg-[#16305c] text-white text-sm font-semibold transition mt-3">
                    + Tambah Barang
                </button>
            </div>
        @endif

        @if ($arah !== 'keluar')
        {{-- Jumlah Barang --}}
        <div>
            <label class="block text-sm font-semibold text-gray-700 mb-1">
                Jumlah Barang
            </label>

            <input type="number" name="jumlah" id="jumlah"
                   min="1" value="{{ old('jumlah') }}" required
                   class="w-full border border-gray-300 rounded px-3 py-2 text-sm">

            @error('jumlah')
                <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
            @enderror
        </div>
        @endif

        {{-- Informasi Tujuan: hanya untuk Mutasi Keluar --}}
        @if ($arah === 'keluar')
            <div class="border-t border-gray-200 pt-4 space-y-4">
                <h3 class="text-sm font-bold text-[#0f1f3d]">
                    Informasi Penyaluran Barang
                </h3>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1">
                        Nama Desa
                    </label>

                    <input type="text" name="tujuan"
                           value="{{ old('tujuan') }}"
                           placeholder="Contoh: Desa Panulisan Timur"
                           required maxlength="150"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm">

                    @error('tujuan')
                        <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1">
                        Kecamatan
                    </label>

                    <input type="text" name="kecamatan"
                           value="{{ old('kecamatan') }}"
                           placeholder="Masukkan nama kecamatan"
                           required maxlength="100"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm">

                    @error('kecamatan')
                        <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1">
                        Perihal
                    </label>

                    <textarea name="perihal" rows="3"
                              placeholder="Contoh: Penanganan longsor tebing rumah"
                              required maxlength="255"
                              class="w-full border border-gray-300 rounded px-3 py-2 text-sm">{{ old('perihal') }}</textarea>

                    @error('perihal')
                        <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        @endif

        {{-- Keterangan --}}
        <div>
            <label class="block text-sm font-semibold text-gray-700 mb-1">
                Keterangan
            </label>

            <textarea name="keterangan" rows="3"
                      class="w-full border border-gray-300 rounded px-3 py-2 text-sm">{{ old('keterangan') }}</textarea>

            @error('keterangan')
                <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
            @enderror
        </div>

        {{-- Gudang --}}
        <div>
            <label class="block text-sm font-semibold text-gray-700 mb-1">
                Gudang
            </label>

            <div class="relative">
                <input type="text"
                       value="{{ $gudang->nama_gudang ?? '-' }}"
                       disabled
                       class="w-full border border-gray-300 rounded pl-3 pr-9 py-2 text-sm bg-gray-100 text-gray-600 cursor-not-allowed">

                <x-icon name="lock"
                        class="w-3.5 h-3.5 text-gray-400 absolute right-3 top-1/2 -translate-y-1/2" />
            </div>
        </div>

        {{-- Tombol --}}
        <div class="flex justify-end gap-3 pt-2">
            <a href="{{ route('upt.mutasi.index') }}"
               class="px-5 py-2.5 rounded bg-red-500 hover:bg-red-600 text-white text-sm font-semibold transition">
                Batal
            </a>

            <button type="submit"
                    class="px-5 py-2.5 rounded bg-[#0f1f3d] hover:bg-[#16295a] text-white text-sm font-semibold transition">
                Simpan
            </button>
        </div>
    </form>
</div>

{{-- Data dan fungsi form Barang Keluar (banyak barang) --}}
@if ($arah === 'keluar')
    @php
        $barangJson = $barangList->map(fn ($b) => [
            'id' => $b->id,
            'nama' => $b->nama_barang,
            'satuan' => $b->satuan,
            'stok' => $b->stok_map ?? ['BNPB' => 0, 'APBD' => 0],
        ])->values();

        $rowsAwal = old('barang', [
            ['barang_id' => '', 'sumber' => '', 'jumlah' => ''],
        ]);
    @endphp

    <script>
        function mutasiKeluarForm() {
            return {
                barangList: @json($barangJson),
                rows: @json($rowsAwal),

                addRow() {
                    this.rows.push({ barang_id: '', sumber: '', jumlah: '' });
                },

                removeRow(index) {
                    if (this.rows.length > 1) this.rows.splice(index, 1);
                },

                barang(id) {
                    return this.barangList.find(b => String(b.id) === String(id));
                },

                // Hanya barang yang punya stok pada sumber yang dipilih.
                barangTersedia(row) {
                    if (!row.sumber) return this.barangList;

                    return this.barangList.filter(
                        b => Number(b.stok[row.sumber] || 0) > 0
                    );
                },

                stokTersedia(row) {
                    const b = this.barang(row.barang_id);

                    if (!b || !row.sumber) return null;

                    return Number(b.stok[row.sumber] || 0);
                },

                satuan(row) {
                    const b = this.barang(row.barang_id);

                    return b ? b.satuan : '';
                },

                // Kosongkan barang bila tidak punya stok di sumber baru.
                sumberBerubah(row) {
                    if (row.barang_id && !this.stokTersedia(row)) {
                        row.barang_id = '';
                    }
                },
            };
        }
    </script>
@endif

@endsection