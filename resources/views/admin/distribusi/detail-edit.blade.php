
@extends('layouts.admin')

@php($pageTitle = 'Distribusi')

@section('content')
<div class="flex items-center gap-2 mb-4">
    <a href="{{ route('admin.distribusi.show', $distribusi->id) }}" class="text-blue-900">
        <iconify-icon icon="mdi:arrow-left" width="26" height="26"></iconify-icon>
    </a>
    <h1 class="text-2xl font-bold text-blue-900">Distribusi</h1>
</div>

@if ($errors->any())
    <div class="mb-4 bg-red-50 border border-red-200 text-red-700 text-sm rounded px-4 py-2">
        @foreach ($errors->all() as $error)
            <div>{{ $error }}</div>
        @endforeach
    </div>
@endif

<div class="bg-white rounded-lg shadow overflow-hidden"
     x-data="{
        stok: {{ Illuminate\Support\Js::from($stokMap) }},
        item: {
            gudang_id: {{ Illuminate\Support\Js::from(old('gudang_id', $detail->gudang_id)) }},
            sumber: {{ Illuminate\Support\Js::from(old('sumber', $detail->sumber ?? '')) }},
            barang_id: {{ Illuminate\Support\Js::from(old('barang_id', $detail->barang_id)) }}
        },
        barangOptions() {
            if (!this.item.gudang_id || !this.item.sumber) return [];

            return (this.stok[this.item.gudang_id] || [])
                .filter(b => b.sumber === this.item.sumber);
        },
        stokTersedia() {
            const found = this.barangOptions().find(
                b => String(b.barang_id) === String(this.item.barang_id)
            );

            return found ? found.jumlah : null;
        }
     }">

    <div class="bg-[#0f1f3d] text-white px-6 py-3.5">
        <h2 class="font-semibold">
            Edit Data Distribusi Barang - {{ $detail->barang->nama_barang }}
        </h2>
        <p class="text-white/60 text-xs mt-0.5">
            No. Surat {{ $distribusi->nomor_surat }} &bull;
            Tujuan {{ $distribusi->tujuan ?: '-' }}
        </p>
    </div>

    <form method="POST"
          action="{{ route('admin.distribusi.detail.update', [$distribusi->id, $detail->id]) }}">
        @csrf
        @method('PUT')

        <div class="p-6 space-y-4">
            <div>
                <label class="block font-semibold text-gray-800 mb-1.5">Gudang:</label>
                <select name="gudang_id"
                        x-model="item.gudang_id"
                        @change="item.barang_id = ''"
                        class="w-full border border-gray-300 rounded-md px-3 py-2.5 text-sm"
                        required>
                    <option value="">Pilih Gudang</option>
                    @foreach($gudangList as $g)
                        <option value="{{ $g->id }}">{{ $g->nama_gudang }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block font-semibold text-gray-800 mb-1.5">Sumber:</label>
                <select name="sumber"
                        x-model="item.sumber"
                        @change="item.barang_id = ''"
                        class="w-full border border-gray-300 rounded-md px-3 py-2.5 text-sm"
                        required>
                    <option value="">Pilih Sumber</option>
                    <option value="BNPB">BNPB</option>
                    <option value="APBD">APBD</option>
                </select>
            </div>

            <div>
                <label class="block font-semibold text-gray-800 mb-1.5">Nama Barang:</label>
                <select name="barang_id"
                        x-model="item.barang_id"
                        class="w-full border border-gray-300 rounded-md px-3 py-2.5 text-sm"
                        required>
                    <option value="">Pilih Barang</option>
                    <template x-for="b in barangOptions()" :key="`${b.barang_id}-${b.sumber}`">
                        <option :value="b.barang_id"
                                x-text="`${b.nama_barang} (${b.satuan}) — stok: ${b.jumlah}`">
                        </option>
                    </template>
                </select>

                <p class="text-xs text-gray-500 mt-1"
                   x-show="item.gudang_id && item.sumber && barangOptions().length === 0">
                    Tidak ada stok barang untuk gudang dan sumber tersebut.
                </p>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block font-semibold text-gray-800 mb-1.5">Tanggal:</label>
                    <input type="date" name="tanggal"
                           value="{{ old('tanggal', $distribusi->tanggal->format('Y-m-d')) }}"
                           class="w-full border border-gray-300 rounded-md px-3 py-2.5 text-sm"
                           required>
                </div>

                <div>
                    <label class="block font-semibold text-gray-800 mb-1.5">Jam:</label>
                    <input type="time" name="jam"
                           value="{{ old('jam', now()->format('H:i')) }}"
                           class="w-full border border-gray-300 rounded-md px-3 py-2.5 text-sm"
                           required>
                </div>
            </div>

            <div>
                <label class="block font-semibold text-gray-800 mb-1.5">Jumlah Barang:</label>
                <input type="number" name="jumlah" min="1"
                       :max="stokTersedia()"
                       value="{{ old('jumlah', $detail->jumlah) }}"
                       class="w-full border border-gray-300 rounded-md px-3 py-2.5 text-sm"
                       required>

                <p class="text-xs text-gray-500 mt-1"
                   x-show="item.barang_id && stokTersedia() !== null">
                    Stok tersedia: <span x-text="stokTersedia()"></span>
                </p>
            </div>

            <div>
                <label class="block font-semibold text-gray-800 mb-1.5">Keterangan:</label>
                <textarea name="keterangan" rows="3"
                          class="w-full border border-gray-300 rounded-md px-3 py-2.5 text-sm">{{ old('keterangan', $detail->keterangan) }}</textarea>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-3 p-4">
            <a href="{{ route('admin.distribusi.show', $distribusi->id) }}"
               class="text-center bg-red-500 hover:bg-red-600 text-white font-semibold uppercase text-sm py-3.5 tracking-wide rounded-lg">
                Batal
            </a>
            <button type="submit"
                    class="bg-[#0f1f3d] hover:bg-[#16295a] text-white font-semibold uppercase text-sm py-3.5 tracking-wide rounded-lg">
                Update
            </button>
        </div>
    </form>
</div>
@endsection
