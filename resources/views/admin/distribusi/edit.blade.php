@extends('layouts.admin')

@php($pageTitle = 'Distribusi')

@section('content')
<div class="flex items-center gap-2 mb-1">
    <a href="{{ route('admin.distribusi.show', $distribusi->id) }}" class="text-blue-900">
        <iconify-icon icon="mdi:arrow-left" width="26" height="26"></iconify-icon>
    </a>
    <h1 class="text-2xl font-bold text-blue-900">Distribusi</h1>
</div>

<p class="text-gray-500 text-sm mb-4">
    Ubah data surat distribusi barang.
</p>

@if ($errors->any())
    <div class="mb-4 bg-red-50 border border-red-200 text-red-700 text-sm rounded px-4 py-2">
        @foreach ($errors->all() as $error)
            <div>{{ $error }}</div>
        @endforeach
    </div>
@endif

<div class="bg-white rounded-xl shadow overflow-hidden">
    <div class="bg-[#0f1f3d] text-white px-6 py-3.5">
        <h2 class="font-semibold">Edit Data Surat Distribusi Barang</h2>
    </div>

    <form
        method="POST"
        action="{{ route('admin.distribusi.update', $distribusi->id) }}"
        x-data="{
            jenisTujuan: '{{ old('jenis_tujuan', $distribusi->gudang_tujuan_id ? 'upt' : 'desa') }}',
            gudangTujuan: '{{ old('gudang_tujuan_id', $distribusi->gudang_tujuan_id) }}'
        }"
    >
        @csrf
        @method('PUT')

        <div class="p-6 grid grid-cols-1 sm:grid-cols-2 gap-x-8 gap-y-4">

            {{-- Tanggal --}}
            <div>
                <label class="block font-semibold text-gray-800 mb-1.5">
                    Tanggal:
                </label>
                <input
                    type="date"
                    name="tanggal"
                    value="{{ old('tanggal', $distribusi->tanggal->format('Y-m-d')) }}"
                    class="w-full border border-gray-300 rounded-md px-3 py-2.5 text-sm text-gray-700 focus:outline-none focus:ring-1 focus:ring-blue-900"
                    required
                >
            </div>

            {{-- Jam --}}
            <div>
                <label class="block font-semibold text-gray-800 mb-1.5">
                    Jam:
                </label>
                <input
                    type="time"
                    name="jam"
                    value="{{ old('jam', \Illuminate\Support\Str::limit($distribusi->jam, 5, '')) }}"
                    class="w-full border border-gray-300 rounded-md px-3 py-2.5 text-sm text-gray-700 focus:outline-none focus:ring-1 focus:ring-blue-900"
                    required
                >
            </div>

            {{-- Nomor Surat --}}
            <div>
                <label class="block font-semibold text-gray-800 mb-1.5">
                    Nomor Surat:
                </label>
                <input
                    type="text"
                    name="nomor_surat"
                    value="{{ old('nomor_surat', $distribusi->nomor_surat) }}"
                    class="w-full border border-gray-300 rounded-md px-3 py-2.5 text-sm focus:outline-none focus:ring-1 focus:ring-blue-900"
                    required
                >
            </div>

            {{-- Kendaraan --}}
            <div>
                <label class="block font-semibold text-gray-800 mb-1.5">
                    Kendaraan:
                </label>
                <input
                    type="text"
                    name="kendaraan"
                    value="{{ old('kendaraan', $distribusi->kendaraan) }}"
                    class="w-full border border-gray-300 rounded-md px-3 py-2.5 text-sm focus:outline-none focus:ring-1 focus:ring-blue-900"
                >
            </div>

            {{-- Petugas --}}
            <div>
                <label class="block font-semibold text-gray-800 mb-1.5">
                    Petugas:
                </label>
                <input
                    type="text"
                    name="petugas"
                    value="{{ old('petugas', $distribusi->petugas) }}"
                    class="w-full border border-gray-300 rounded-md px-3 py-2.5 text-sm focus:outline-none focus:ring-1 focus:ring-blue-900"
                >
            </div>

            {{-- Tingkat Posko --}}
            <div>
                <label class="block font-semibold text-gray-800 mb-1.5">
                    Tingkat Posko:
                </label>
                <input
                    type="text"
                    name="tingkat_posko"
                    value="{{ old('tingkat_posko', $distribusi->tingkat_posko) }}"
                    class="w-full border border-gray-300 rounded-md px-3 py-2.5 text-sm focus:outline-none focus:ring-1 focus:ring-blue-900"
                >
            </div>

            {{-- Nama Posko --}}
            <div>
                <label class="block font-semibold text-gray-800 mb-1.5">
                    Nama Posko:
                </label>
                <input
                    type="text"
                    name="nama_posko"
                    value="{{ old('nama_posko', $distribusi->nama_posko) }}"
                    placeholder="Masukkan nama posko"
                    class="w-full border border-gray-300 rounded-md px-3 py-2.5 text-sm placeholder-gray-400 focus:outline-none focus:ring-1 focus:ring-blue-900"
                >
            </div>

            {{-- Tujuan --}}
            <div>
                <label class="block font-semibold text-gray-800 mb-1.5">
                    Tujuan:
                </label>
                <textarea
                    name="tujuan"
                    rows="3"
                    class="w-full border border-gray-300 rounded-md px-3 py-2.5 text-sm focus:outline-none focus:ring-1 focus:ring-blue-900"
                >{{ old('tujuan', $distribusi->tujuan) }}</textarea>
            </div>

            {{-- Jenis Tujuan --}}
            <div class="sm:col-span-2">
                <label class="block font-semibold text-gray-800 mb-2">
                    Jenis Tujuan:
                </label>

                <div class="flex flex-col sm:flex-row gap-3">
                    <label class="flex items-center gap-2 border border-gray-300 rounded-lg px-4 py-3 cursor-pointer hover:bg-gray-50">
                        <input
                            type="radio"
                            value="upt"
                            x-model="jenisTujuan"
                            class="text-blue-900 focus:ring-blue-900"
                        >
                        <span class="text-sm text-gray-700">
                            Gudang UPT
                        </span>
                    </label>

                    <label
                        class="flex items-center gap-2 border border-gray-300 rounded-lg px-4 py-3 cursor-pointer hover:bg-gray-50"
                        :class="{ 'opacity-50 cursor-not-allowed': {{ $distribusi->permohonan_bantuan_id ? 'true' : 'false' }} }"
                    >
                        <input
                            type="radio"
                            value="desa"
                            x-model="jenisTujuan"
                            class="text-blue-900 focus:ring-blue-900"
                            {{ $distribusi->permohonan_bantuan_id ? 'disabled' : '' }}
                        >
                        <span class="text-sm text-gray-700">
                            Desa / Posko
                        </span>
                    </label>
                </div>

                @if ($distribusi->permohonan_bantuan_id)
                    <p class="text-xs text-amber-600 mt-2">
                        Surat ini berasal dari permohonan bantuan sehingga tujuan distribusi harus tetap ke UPT pemohon.
                    </p>
                @endif
            </div>

            {{-- Gudang Tujuan UPT --}}
            <div
                class="sm:col-span-2"
                x-show="jenisTujuan === 'upt'"
                x-cloak
            >
                <label class="block font-semibold text-gray-800 mb-1.5">
                    Gudang Tujuan (UPT):
                </label>

                <select
                    name="gudang_tujuan_id"
                    x-model="gudangTujuan"
                    :required="jenisTujuan === 'upt'"
                    :disabled="jenisTujuan !== 'upt'"
                    class="w-full border border-gray-300 rounded-md px-3 py-2.5 text-sm focus:outline-none focus:ring-1 focus:ring-blue-900"
                >
                    <option value="">Pilih Gudang UPT Tujuan</option>

                    @foreach ($gudangUptList as $g)
                        <option value="{{ $g->id }}">
                            {{ $g->nama_gudang }}
                        </option>
                    @endforeach
                </select>
            </div>

            {{-- Keterangan Perihal --}}
            <div class="sm:col-span-2">
                <label class="block font-semibold text-gray-800 mb-1.5">
                    Perihal:
                </label>
                <input
                    type="text"
                    name="perihal"
                    value="{{ old('perihal', $distribusi->perihal) }}"
                    placeholder="Contoh: Penanganan Longsor"
                    class="w-full border border-gray-300 rounded-md px-3 py-2.5 text-sm placeholder-gray-400 focus:outline-none focus:ring-1 focus:ring-blue-900"
                >
            </div>

        </div>

        <div class="grid grid-cols-2 gap-3 p-4 border-t border-gray-100">
            <a
                href="{{ route('admin.distribusi.show', $distribusi->id) }}"
                class="text-center bg-red-500 hover:bg-red-600 text-white font-semibold uppercase text-sm py-3.5 tracking-wide rounded-lg"
            >
                Batal
            </a>

            <button
                type="submit"
                class="bg-[#0f1f3d] hover:bg-[#16295a] text-white font-semibold uppercase text-sm py-3.5 tracking-wide rounded-lg"
            >
                Update
            </button>
        </div>
    </form>
</div>
@endsection
