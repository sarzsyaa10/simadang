@extends('layouts.admin')

@php($pageTitle = 'Distribusi')

@section('content')
<div class="flex items-center gap-2 mb-1">
    <a href="{{ route('admin.distribusi') }}" class="text-blue-900">
        <iconify-icon icon="mdi:arrow-left" width="26" height="26"></iconify-icon>
    </a>
    <h1 class="text-2xl font-bold text-blue-900">Distribusi</h1>
</div>

<p class="text-gray-500 text-sm mb-4">
    Informasi pendistribusian bantuan barang logistik dan peralatan kebencanaan.
</p>

@if ($errors->any())
    <div class="mb-4 bg-red-50 border border-red-200 text-red-700 text-sm rounded px-4 py-2">
        @foreach ($errors->all() as $error)
            <div>{{ $error }}</div>
        @endforeach
    </div>
@endif

@if ($permohonan)
    <div class="mb-4 bg-blue-50 border border-blue-200 text-blue-800 text-sm rounded px-4 py-3">
        Barang di bawah ini otomatis diisi dari
        <strong>Permohonan Bantuan #{{ $permohonan->id }}</strong>
        ({{ $permohonan->nama_pemohon }} - {{ $permohonan->alamat }})
        yang sudah disetujui.
        Kamu tinggal memilih gudang asal tiap barang.
    </div>
@endif

<div class="bg-white rounded-lg shadow overflow-hidden"
     x-data="{
        stok: {{ Illuminate\Support\Js::from($stokMap) }},

        jenisTujuan: '{{ $permohonan ? 'upt' : old('jenis_tujuan', 'upt') }}',

        items: {{ Illuminate\Support\Js::from(
            $prefillItems->isNotEmpty()
                ? $prefillItems->map(fn ($i) => [
                    'barang_id' => $i['barang_id'],
                    'nama_barang' => $i['nama_barang'],
                    'satuan' => $i['satuan'],
                    'gudang_id' => '',
                    'jumlah' => $i['jumlah'],
                    'max' => $i['jumlah'],
                    'sumber' => '',
                    'keterangan' => '',
                    'locked' => true,
                ])->values()
                : [[
                    'barang_id' => '',
                    'nama_barang' => '',
                    'satuan' => '',
                    'gudang_id' => '',
                    'jumlah' => '',
                    'max' => null,
                    'sumber' => '',
                    'keterangan' => '',
                    'locked' => false
                ]]
        ) }},

        itemErrors: [],

        validateItems(event) {
            this.itemErrors = this.items.map(item => {

                return {
                    gudang_id: item.gudang_id ? '' : 'Gudang wajib dipilih.',
                    sumber: item.sumber ? '' : 'Sumber wajib dipilih.',
                    barang_id: item.barang_id ? '' : 'Nama barang wajib dipilih.',
                    jumlah: this.validasiJumlah(item)
                };
            });

            const adaError = this.itemErrors.some(error =>
                Object.values(error).some(pesan => pesan !== '')
            );

            if (adaError) {
                event.preventDefault();
            }
        },

        addItem() {
            this.items.push({
                barang_id: '',
                nama_barang: '',
                satuan: '',
                gudang_id: '',
                jumlah: '',
                max: null,
                sumber: '',
                keterangan: '',
                locked: false
            });
        },

        removeItem(i) {
            if (this.items.length > 1) this.items.splice(i, 1);
        },

        barangOptions(gudangId, sumber) {
            if (!gudangId || !sumber) return [];

            return (this.stok[gudangId] || []).filter(
                b => b.sumber === sumber
            );
        },

        stokTersedia(item) {
            const list = this.barangOptions(item.gudang_id, item.sumber);

            const found = list.find(
                b => String(b.barang_id) === String(item.barang_id)
            );

            return found ? found.jumlah : null;
        },

        maxJumlah(item) {
            const tersedia = this.stokTersedia(item);

            if (item.locked) {
                return tersedia !== null
                    ? Math.min(item.max, tersedia)
                    : 0;
            }

            return tersedia !== null ? tersedia : null;
        },

        validasiJumlah(item) {
            const max = this.maxJumlah(item);

            if (!item.jumlah) {
                return 'Jumlah barang wajib diisi.';
            }

            if (Number(item.jumlah) < 1) {
                return 'Jumlah minimal 1.';
            }

            if (max !== null && Number(item.jumlah) > Number(max)) {
                return 'Jumlah melebihi stok tersedia.';
            }

            return '';
        },

        validasiJumlahInput(index, item) {
            if (!this.itemErrors[index]) {
                this.itemErrors[index] = {
                    gudang_id: '',
                    sumber: '',
                    barang_id: '',
                    jumlah: ''
                };
            }

            this.itemErrors[index].jumlah = this.validasiJumlah(item);
        }
     }">

    <div class="bg-[#0f1f3d] text-white px-6 py-3.5">
        <h2 class="font-semibold">Tambah Data Surat Distribusi Barang</h2>
    </div>

    <form method="POST"
      action="{{ route('admin.distribusi.store') }}"
      @submit="validateItems($event)">
        @csrf

        @if ($permohonan)
            <input type="hidden" name="permohonan_bantuan_id"
                   value="{{ $permohonan->id }}">
        @endif

        <div class="p-6 grid grid-cols-1 sm:grid-cols-2 gap-x-8 gap-y-5">

            {{-- TANGGAL --}}
            <div>
                <label class="block font-semibold text-gray-800 mb-1.5">
                    Tanggal:
                </label>
                <input type="date" name="tanggal"
                       value="{{ old('tanggal', now()->format('Y-m-d')) }}"
                       class="w-full border border-gray-300 rounded-md px-3 py-2.5 text-sm text-gray-700"
                       required>
            </div>

            {{-- JAM --}}
            <div>
                <label class="block font-semibold text-gray-800 mb-1.5">
                    Jam:
                </label>
                <input type="time" name="jam"
                       value="{{ old('jam', now()->format('H:i')) }}"
                       class="w-full border border-gray-300 rounded-md px-3 py-2.5 text-sm text-gray-700"
                       required>
            </div>

            {{-- NOMOR SURAT --}}
            <div>
                <label class="block font-semibold text-gray-800 mb-1.5">
                    Nomor Surat:
                </label>
                <input type="text" name="nomor_surat"
                       value="{{ old('nomor_surat') }}"
                       placeholder="Nomor Surat"
                       class="w-full border border-gray-300 rounded-md px-3 py-2.5 text-sm"
                       required>
            </div>

            {{-- KENDARAAN --}}
            <div>
                <label class="block font-semibold text-gray-800 mb-1.5">
                    Kendaraan:
                </label>
                <input type="text" name="kendaraan"
                       value="{{ old('kendaraan') }}"
                       placeholder="Kendaraan"
                       class="w-full border border-gray-300 rounded-md px-3 py-2.5 text-sm" required>
            </div>

            {{-- PETUGAS --}}
            <div>
                <label class="block font-semibold text-gray-800 mb-1.5">
                    Petugas:
                </label>
                <input type="text" name="petugas"
                       value="{{ old('petugas') }}"
                       placeholder="Petugas"
                       class="w-full border border-gray-300 rounded-md px-3 py-2.5 text-sm" required>
            </div>

            {{-- TINGKAT POSKO --}}
            <div>
                <label class="block font-semibold text-gray-800 mb-1.5">
                    Tingkat Posko:
                </label>
                <input type="text" name="tingkat_posko"
                       value="{{ old('tingkat_posko') }}"
                       placeholder="Contoh: Kecamatan, Kelurahan"
                       class="w-full border border-gray-300 rounded-md px-3 py-2.5 text-sm" required>
            </div>

            {{-- NAMA POSKO --}}
            <div>
                <label for="nama_posko" class="block font-semibold text-gray-800 mb-1.5">
                    Nama Posko:
                </label>
                <input type="text"
                       name="nama_posko"
                       id="nama_posko"
                       value="{{ old('nama_posko') }}"
                       placeholder="Contoh: Posko Desa Wanareja"
                       class="w-full border border-gray-300 rounded-md px-3 py-2.5 text-sm" required>
            </div>

            {{-- TUJUAN --}}
            <div>
                <label for="tujuan" class="block font-semibold text-gray-800 mb-1.5">
                    Tujuan:
                </label>
                <textarea name="tujuan"
                          id="tujuan"
                          rows="2"
                          placeholder="Nama desa atau alamat tujuan distribusi"
                          class="w-full border border-gray-300 rounded-md px-3 py-2.5 text-sm" required>{{ old('tujuan', $permohonan->alamat ?? '') }}</textarea>
            </div>

            {{-- JENIS TUJUAN DISTRIBUSI --}}
            <div class="sm:col-span-2">
                <label class="block font-semibold text-gray-800 mb-2">
                    Jenis Tujuan Distribusi:
                </label>

                @if ($permohonan)
                    <input type="hidden" name="jenis_tujuan" value="upt">

                    <div class="border border-blue-200 bg-blue-50 rounded-md px-4 py-3 text-sm text-blue-800">
                        <strong>Distribusi ke UPT</strong>
                        <p class="text-xs mt-1">
                            Tujuan distribusi mengikuti UPT pemohon bantuan.
                        </p>
                    </div>
                @else
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">

                        <label class="flex items-start gap-3 border rounded-lg p-4 cursor-pointer"
                               :class="jenisTujuan === 'upt'
                                    ? 'border-blue-900 bg-blue-50'
                                    : 'border-gray-300'">

                            <input type="radio"
                                   name="jenis_tujuan"
                                   value="upt"
                                   x-model="jenisTujuan"
                                   class="mt-1"
                                   required>

                            <div>
                                <span class="font-semibold text-gray-800">
                                    Distribusi ke UPT
                                </span>
                                <p class="text-xs text-gray-500 mt-1">
                                    Pemindahan stok dari gudang admin ke gudang UPT.
                                </p>
                            </div>
                        </label>

                        <label class="flex items-start gap-3 border rounded-lg p-4 cursor-pointer"
                               :class="jenisTujuan === 'desa'
                                    ? 'border-blue-900 bg-blue-50'
                                    : 'border-gray-300'">

                            <input type="radio"
                                   name="jenis_tujuan"
                                   value="desa"
                                   x-model="jenisTujuan"
                                   class="mt-1"
                                   required>

                            <div>
                                <span class="font-semibold text-gray-800">
                                    Distribusi langsung ke Desa
                                </span>
                                <p class="text-xs text-gray-500 mt-1">
                                    Penyaluran barang langsung ke desa atau posko.
                                </p>
                            </div>
                        </label>

                    </div>
                @endif
            </div>

            {{-- GUDANG TUJUAN UPT --}}
            <div x-show="jenisTujuan === 'upt'"
                 x-cloak
                 class="sm:col-span-2">

                <label class="block font-semibold text-gray-800 mb-1.5">
                    Gudang Tujuan (UPT):
                    <span class="text-red-500">*</span>
                </label>

                @if ($gudangTujuanId)
                    @php($gudangTujuanNama = $gudangUptList->firstWhere('id', $gudangTujuanId)?->nama_gudang)

                    <input type="hidden"
                           name="gudang_tujuan_id"
                           value="{{ $gudangTujuanId }}">

                    <div class="w-full border border-gray-200 bg-gray-50 rounded-md px-3 py-2.5 text-sm text-gray-700">
                        {{ $gudangTujuanNama ?? '-' }}
                    </div>
                @else
                    <select name="gudang_tujuan_id"
                            :required="jenisTujuan === 'upt'"
                            :disabled="jenisTujuan !== 'upt'"
                            class="w-full border border-gray-300 rounded-md px-3 py-2.5 text-sm text-gray-700">

                        <option value="">Pilih Gudang UPT Tujuan</option>

                        @foreach ($gudangUptList as $g)
                            <option value="{{ $g->id }}"
                                {{ old('gudang_tujuan_id') == $g->id ? 'selected' : '' }}>
                                {{ $g->nama_gudang }}
                            </option>
                        @endforeach
                    </select>
                @endif

                <p class="text-xs text-gray-400 mt-1">
                    Pilih gudang UPT yang menerima barang.
                </p>
            </div>

            {{-- PERIHAL --}}
            <div class="sm:col-span-2">
                <label class="block font-semibold text-gray-800 mb-1.5">
                    Perihal:
                </label>

                <input type="text"
                       name="perihal"
                       value="{{ old('perihal') }}"
                       placeholder="Contoh: Penanganan Longsor"
                       class="w-full border border-gray-300 rounded-md px-3 py-2.5 text-sm" required>
            </div>

        </div>

        {{-- HEADER BARANG --}}
        <div class="bg-[#0f1f3d] text-white px-6 py-3 text-xs font-semibold uppercase tracking-wide">
            <div class="grid grid-cols-1 sm:grid-cols-[1fr_1fr_1fr_1fr_1fr_auto] gap-4">
                <span>Gudang</span>
                <span>Sumber</span>
                <span>Nama Barang</span>
                <span>Jumlah Barang</span>
                <span>Keterangan</span>
                <span></span>
            </div>
        </div>

        {{-- DAFTAR BARANG --}}
        <div class="px-6 pb-2">

            <template x-for="(item, index) in items" :key="index">
                <div class="grid grid-cols-1 sm:grid-cols-[1fr_1fr_1fr_1fr_1fr_auto] gap-4 items-start py-4 border-b border-gray-100">

                    {{-- GUDANG ASAL --}}
                    <div>
                        <select :name="`items[${index}][gudang_id]`"
                                x-model="item.gudang_id"
                                @change="
                                    if (!item.locked) item.barang_id = '';
                                    if (itemErrors[index]) {
                                        itemErrors[index].gudang_id = '';
                                        itemErrors[index].barang_id = '';
                                        itemErrors[index].jumlah = item.jumlah && item.barang_id
                                            ? validasiJumlah(item)
                                            : '';
                                    }
                                "
                                :class="itemErrors[index]?.gudang_id ? 'border-red-500' : 'border-gray-300'"
                                class="w-full border rounded-md px-3 py-2 text-sm">

                            <option value="">Pilih Gudang</option>

                            @foreach ($gudangList as $g)
                                <option value="{{ $g->id }}">
                                    {{ $g->nama_gudang }}
                                </option>
                            @endforeach
                        </select>

                        <p x-show="itemErrors[index]?.gudang_id"
                        x-text="itemErrors[index]?.gudang_id"
                        class="text-xs text-red-500 mt-1"></p>
                    </div>

                    {{-- SUMBER --}}
                    <div>
                        <select :name="`items[${index}][sumber]`"
                                x-model="item.sumber"
                                @change="
                                    if (!item.locked) item.barang_id = '';
                                    if (itemErrors[index]) {
                                        itemErrors[index].sumber = '';
                                        itemErrors[index].barang_id = '';
                                        itemErrors[index].jumlah = item.jumlah && item.barang_id
                                            ? validasiJumlah(item)
                                            : '';
                                    }
                                "
                                :class="itemErrors[index]?.sumber ? 'border-red-500' : 'border-gray-300'"
                                class="w-full border rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500">

                            <option value="">Pilih Sumber</option>
                            <option value="BNPB">BNPB</option>
                            <option value="APBD">APBD</option>
                        </select>

                        <p x-show="itemErrors[index]?.sumber"
                        x-text="itemErrors[index]?.sumber"
                        class="text-xs text-red-500 mt-1"></p>
                    </div>

                    {{-- BARANG --}}
                    <div>
                        <template x-if="item.locked">
                            <div>
                                <input type="hidden"
                                    :name="`items[${index}][barang_id]`"
                                    :value="item.barang_id">

                                <div class="w-full border border-gray-200 bg-gray-50 rounded-md px-3 py-2 text-sm text-gray-700"
                                    x-text="item.nama_barang"></div>
                            </div>
                        </template>

                        <template x-if="!item.locked">
                            <div>
                                <select :name="`items[${index}][barang_id]`"
                                        x-model="item.barang_id"
                                        @change="
                                            if (itemErrors[index]) {
                                                itemErrors[index].barang_id = '';
                                                itemErrors[index].jumlah = item.jumlah
                                                    ? validasiJumlah(item)
                                                    : '';
                                            }
                                        "
                                        class="w-full border border-gray-300 rounded-md px-3 py-2 text-sm">

                                    <option value="">Pilih Barang</option>

                                    <template x-for="b in barangOptions(item.gudang_id, item.sumber)"
                                            :key="b.barang_id">
                                        <option :value="b.barang_id"
                                                x-text="`${b.nama_barang} (stok: ${b.jumlah} ${b.satuan})`">
                                        </option>
                                    </template>
                                </select>

                                <p x-show="item.gudang_id && item.sumber && barangOptions(item.gudang_id, item.sumber).length === 0"
                                class="text-xs text-red-500 mt-1">
                                    Tidak ada stok tersedia di gudang ini.
                                </p>
                            </div>
                        </template>
                        <p x-show="itemErrors[index]?.barang_id"
                        x-text="itemErrors[index]?.barang_id"
                        class="text-xs text-red-500 mt-1"></p>
                    </div>

                    {{-- JUMLAH --}}
                    <div>
                        <input type="number"
                            placeholder="Jumlah"
                            :name="`items[${index}][jumlah]`"
                            x-model="item.jumlah"
                            @input="validasiJumlahInput(index, item)"
                            :class="itemErrors[index]?.jumlah ? 'border-red-500' : 'border-gray-300'"
                            class="w-full border rounded-md px-3 py-2 text-sm">

                        <p x-show="itemErrors[index]?.jumlah"
                        x-text="itemErrors[index]?.jumlah"
                        class="text-xs text-red-500 mt-1"></p>

                        <p x-show="item.gudang_id && item.barang_id"
                        class="text-xs text-gray-400 mt-1">
                            Stok tersedia:
                            <span x-text="stokTersedia(item) ?? 0"></span>

                            <template x-if="item.locked">
                                <span>
                                    / diminta:
                                    <span x-text="item.max"></span>
                                </span>
                            </template>
                        </p>
                    </div>

                    {{-- KETERANGAN --}}
                    <input type="text"
                        placeholder="Keterangan"
                        :name="`items[${index}][keterangan]`"
                        x-model="item.keterangan"
                        class="w-full border border-gray-300 rounded-md px-3 py-2 text-sm">

                    {{-- HAPUS --}}
                    <button type="button"
                            @click="removeItem(index)"
                            class="text-red-500 justify-self-center mt-2">

                        <iconify-icon icon="mdi:trash-can-outline"
                                    width="18"
                                    height="18">
                        </iconify-icon>
                    </button>

                </div>
            </template>

            <button type="button"
                    @click="addItem()"
                    class="mt-4 mb-8 inline-flex items-center gap-2 bg-[#0f1f3d] hover:bg-[#16295a] text-white text-sm font-semibold px-4 py-2.5 rounded-lg">

                <iconify-icon icon="mdi:plus" width="16" height="16"></iconify-icon>
                Tambah Barang
            </button>
        </div>

        {{-- TOMBOL --}}
        <div class="grid grid-cols-2 gap-3 p-4">

            <a href="{{ route('admin.distribusi') }}"
               class="flex-1 text-center bg-red-500 hover:bg-red-600 text-white py-2 rounded text-sm">
                Batal
            </a>

            <button type="submit"
                    class="flex-1 bg-[#0f1f3d] hover:bg-[#16305e] text-white py-2 rounded text-sm">
                Submit
            </button>

        </div>
    </form>
</div>
@endsection
