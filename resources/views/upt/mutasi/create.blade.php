@extends('layouts.upt')

@php($pageTitle = $arah === 'keluar' ? 'Tambah Stok Barang Keluar' : 'Tambah Stok Barang Masuk')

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

        <form method="POST" action="{{ route('upt.mutasi.store') }}" class="space-y-4">
            @csrf

            <input type="hidden" name="arah" value="{{ $arah }}">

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

    {{-- Batas jumlah stok berdasarkan sumber untuk Mutasi Keluar --}}
    @if ($arah === 'keluar')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const selectBarang = document.getElementById('barang_id');
                const selectSumber = document.getElementById('sumber');
                const inputJumlah = document.getElementById('jumlah');
                const hint = document.getElementById('stok-tersedia-hint');

                function ambilStokMap(option) {
                    try {
                        return JSON.parse(option.dataset.stokMap || '{}');
                    } catch (error) {
                        return {};
                    }
                }

                function filterBarang() {
                    const sumber = selectSumber.value;
                    const barangTerpilih = selectBarang.value;

                    let barangMasihTersedia = false;

                    Array.from(selectBarang.options).forEach(function (option, index) {
                        if (index === 0) {
                            option.hidden = false;
                            return;
                        }

                        const stokMap = ambilStokMap(option);

                        // Jika sumber belum dipilih, tampilkan semua barang.
                        // Jika sudah dipilih, tampilkan hanya barang yang stoknya ada.
                        const tersedia = !sumber || Number(stokMap[sumber] || 0) > 0;

                        option.hidden = !tersedia;

                        if (option.value === barangTerpilih && tersedia) {
                            barangMasihTersedia = true;
                        }
                    });

                    // Kosongkan pilihan jika barang tidak tersedia pada sumber terpilih.
                    if (barangTerpilih && !barangMasihTersedia) {
                        selectBarang.value = '';
                    }

                    terapkanBatas();
                }

                function terapkanBatas() {
                    const option = selectBarang.options[selectBarang.selectedIndex];
                    const sumber = selectSumber.value;

                    if (!option || !option.value || !sumber) {
                        inputJumlah.removeAttribute('max');

                        hint.textContent = sumber
                            ? 'Pilih barang terlebih dahulu.'
                            : 'Pilih sumber barang terlebih dahulu.';

                        hint.classList.remove('hidden');
                        return;
                    }

                    const stokMap = ambilStokMap(option);
                    const stok = Number(stokMap[sumber] || 0);
                    const satuan = option.dataset.satuan || '';

                    inputJumlah.max = stok;

                    hint.textContent = `Stok ${sumber} tersedia: ${stok} ${satuan}`;
                    hint.classList.remove('hidden');

                    if (
                        inputJumlah.value !== '' &&
                        Number(inputJumlah.value) > stok
                    ) {
                        inputJumlah.value = stok > 0 ? stok : '';
                    }
                }

                selectSumber.addEventListener('change', filterBarang);
                selectBarang.addEventListener('change', terapkanBatas);

                inputJumlah.addEventListener('input', function () {
                    const max = Number(inputJumlah.max);

                    if (
                        inputJumlah.max !== '' &&
                        inputJumlah.value !== '' &&
                        Number(inputJumlah.value) > max
                    ) {
                        inputJumlah.value = max > 0 ? max : '';
                    }
                });

                filterBarang();
            });
        </script>
    @endif
@endsection
