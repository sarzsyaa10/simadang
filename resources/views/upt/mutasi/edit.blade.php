
@extends('layouts.upt')

@php($pageTitle = 'Edit Mutasi Barang')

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

    <div class="bg-white rounded-lg shadow p-6 w-full max-w-5xl overflow-hidden">

        <div class="bg-[#0f1f3d] text-white px-6 py-3.5 -mx-6 -mt-6 mb-5 rounded-t-lg">
            <h2 class="font-semibold">
                Edit Mutasi Barang
                {{ $mutasi->barang->kategori === 'logistik_non_permakanan' ? 'Logistik Non Permakanan' : 'Perlengkapan' }}
            </h2>
        </div>

        <form method="POST"
              action="{{ route('upt.mutasi.update', $mutasi) }}"
              class="space-y-4">

            @csrf
            @method('PUT')

            {{-- Tanggal dan Jam --}}
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1">
                        Tanggal
                    </label>

                    <input type="date"
                           name="tanggal"
                           value="{{ old('tanggal', \Illuminate\Support\Carbon::parse($mutasi->tanggal)->format('Y-m-d')) }}"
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

                    <input type="time"
                           name="jam"
                           value="{{ old('jam', \Illuminate\Support\Carbon::parse($mutasi->jam)->format('H:i')) }}"
                           required
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm">

                    @error('jam')
                        <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            {{-- Nama Barang --}}
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1">
                    Nama Barang
                </label>

                <select name="barang_id"
                        id="barang_id"
                        required
                        class="w-full border border-gray-300 rounded px-3 py-2 text-sm">

                    <?php foreach ($barangList as $b): ?>
                        <?php
                            $stokMap = $b->stokBarang
                                ->pluck('jumlah', 'sumber')
                                ->toArray();

                            // Jika mutasi lama adalah MASUK,
                            // keluarkan jumlah lama dari simulasi stok.
                            if (
                                $b->id == $mutasi->barang_id &&
                                $mutasi->area === 'masuk'
                            ) {
                                $stokMap[$mutasi->sumber] = max(
                                    0,
                                    ($stokMap[$mutasi->sumber] ?? 0) - $mutasi->jumlah
                                );
                            }

                            $barangTerpilih = old('barang_id', $mutasi->barang_id);
                        ?>

                        <option value="{{ $b->id }}"
                                data-stok-map='@json($stokMap)'
                                data-satuan="{{ $b->satuan }}"
                                {{ $barangTerpilih == $b->id ? 'selected' : '' }}>
                            {{ $b->nama_barang }} ({{ $b->satuan }})
                        </option>
                    <?php endforeach; ?>

                </select>

                @error('barang_id')
                    <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
                @enderror
            </div>

            {{-- Sumber Barang --}}
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1">
                    Sumber Barang
                </label>

                <select name="sumber"
                        id="sumber"
                        required
                        class="w-full border border-gray-300 rounded px-3 py-2 text-sm">

                    <option value="">Pilih Sumber</option>

                    <option value="BNPB"
                        {{ old('sumber', $mutasi->sumber) === 'BNPB' ? 'selected' : '' }}>
                        BNPB
                    </option>

                    <option value="APBD"
                        {{ old('sumber', $mutasi->sumber) === 'APBD' ? 'selected' : '' }}>
                        APBD
                    </option>
                </select>

                @error('sumber')
                    <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
                @enderror
            </div>

            {{-- Arah Mutasi --}}
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1">
                    Arus
                </label>

                <select name="arah"
                        id="arah_select"
                        required
                        class="w-full border border-gray-300 rounded px-3 py-2 text-sm">

                    <option value="masuk"
                        {{ old('arah', $mutasi->area) === 'masuk' ? 'selected' : '' }}>
                        Masuk
                    </option>

                    <option value="keluar"
                        {{ old('arah', $mutasi->area) === 'keluar' ? 'selected' : '' }}>
                        Keluar
                    </option>
                </select>

                @error('arah')
                    <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
                @enderror
            </div>

            {{-- Jumlah Barang --}}
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1">
                    Jumlah Barang
                </label>

                <input type="number"
                       name="jumlah"
                       id="jumlah"
                       min="1"
                       value="{{ old('jumlah', $mutasi->jumlah) }}"
                       required
                       class="w-full border border-gray-300 rounded px-3 py-2 text-sm">

                <p id="stok-tersedia-hint"
                   class="text-xs font-semibold text-blue-700 mt-1 hidden"></p>

                @error('jumlah')
                    <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
                @enderror
            </div>

            {{-- Informasi Tujuan --}}
            <div id="informasi-tujuan"
                 class="border-t border-gray-200 pt-4 space-y-4 {{ old('arah', $mutasi->area) === 'keluar' ? '' : 'hidden' }}">

                <h3 class="text-sm font-bold text-[#0f1f3d]">
                    Informasi Penyaluran Barang
                </h3>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1">
                        Nama Desa
                    </label>

                    <input type="text"
                           name="tujuan"
                           id="tujuan"
                           value="{{ old('tujuan', $mutasi->tujuan) }}"
                           placeholder="Contoh: Desa Panulisan Timur"
                           maxlength="150"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm">

                    @error('tujuan')
                        <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1">
                        Kecamatan
                    </label>

                    <input type="text"
                           name="kecamatan"
                           id="kecamatan"
                           value="{{ old('kecamatan', $mutasi->kecamatan) }}"
                           placeholder="Masukkan nama kecamatan"
                           maxlength="100"
                           class="w-full border border-gray-300 rounded px-3 py-2 text-sm">

                    @error('kecamatan')
                        <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1">
                        Perihal
                    </label>

                    <textarea name="perihal"
                              id="perihal"
                              rows="3"
                              maxlength="255"
                              placeholder="Contoh: Penanganan longsor tebing rumah"
                              class="w-full border border-gray-300 rounded px-3 py-2 text-sm">{{ old('perihal', $mutasi->perihal) }}</textarea>

                    @error('perihal')
                        <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            {{-- Keterangan --}}
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1">
                    Keterangan
                </label>

                <textarea name="keterangan"
                          rows="3"
                          class="w-full border border-gray-300 rounded px-3 py-2 text-sm">{{ old('keterangan', $mutasi->keterangan) }}</textarea>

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
                        class="px-5 py-2.5 rounded bg-[#0f1f3d] hover:bg-[#16305c] text-white text-sm font-semibold transition">
                    Simpan
                </button>
            </div>

        </form>
    </div>

    {{-- Pengaturan tampilan berdasarkan arah dan sumber mutasi --}}
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const selectBarang = document.getElementById('barang_id');
            const selectSumber = document.getElementById('sumber');
            const selectArah = document.getElementById('arah_select');
            const inputJumlah = document.getElementById('jumlah');
            const hint = document.getElementById('stok-tersedia-hint');

            const informasiTujuan = document.getElementById('informasi-tujuan');
            const inputTujuan = document.getElementById('tujuan');
            const inputKecamatan = document.getElementById('kecamatan');
            const inputPerihal = document.getElementById('perihal');

            function aturInformasiTujuan() {
                const isKeluar = selectArah.value === 'keluar';

                informasiTujuan.classList.toggle('hidden', !isKeluar);

                inputTujuan.required = isKeluar;
                inputKecamatan.required = isKeluar;
                inputPerihal.required = isKeluar;
            }

            function terapkanBatas() {
                const isKeluar = selectArah.value === 'keluar';
                const option = selectBarang.options[selectBarang.selectedIndex];
                const sumber = selectSumber.value;

                if (!isKeluar) {
                    inputJumlah.removeAttribute('max');
                    hint.classList.add('hidden');
                    return;
                }

                if (!option || !option.value) {
                    inputJumlah.removeAttribute('max');
                    hint.textContent = 'Pilih barang terlebih dahulu.';
                    hint.classList.remove('hidden');
                    return;
                }

                if (!sumber) {
                    inputJumlah.removeAttribute('max');
                    hint.textContent = 'Pilih sumber barang terlebih dahulu.';
                    hint.classList.remove('hidden');
                    return;
                }

                let stokMap = {};

                try {
                    stokMap = JSON.parse(option.dataset.stokMap || '{}');
                } catch (error) {
                    stokMap = {};
                }

                const stok = parseInt(stokMap[sumber] ?? 0, 10);
                const satuan = option.dataset.satuan || '';

                inputJumlah.max = stok;

                hint.textContent = `Stok ${sumber} tersedia: ${stok} ${satuan}`;
                hint.classList.remove('hidden');

                if (
                    inputJumlah.value !== '' &&
                    parseInt(inputJumlah.value, 10) > stok
                ) {
                    inputJumlah.value = stok > 0 ? stok : '';
                }
            }

            function clampJumlah() {
                if (selectArah.value !== 'keluar') {
                    return;
                }

                const max = parseInt(inputJumlah.getAttribute('max'), 10);

                if (
                    !isNaN(max) &&
                    inputJumlah.value !== '' &&
                    parseInt(inputJumlah.value, 10) > max
                ) {
                    inputJumlah.value = max > 0 ? max : '';
                }
            }

            selectBarang.addEventListener('change', function () {
                terapkanBatas();
                clampJumlah();
            });

            selectSumber.addEventListener('change', function () {
                terapkanBatas();
                clampJumlah();
            });

            selectArah.addEventListener('change', function () {
                aturInformasiTujuan();
                terapkanBatas();
                clampJumlah();
            });

            inputJumlah.addEventListener('input', clampJumlah);

            aturInformasiTujuan();
            terapkanBatas();
        });
    </script>

@endsection
