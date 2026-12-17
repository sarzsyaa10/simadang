@extends('layouts.admin')

@php($pageTitle = 'Data Gudang')

@section('content')
<div class="flex items-center gap-2 mb-5">
    <a href="{{ route('admin.data-gudang.index') }}"
       class="text-[#0f1f3d] hover:text-blue-700 transition translate-y-1">
        <iconify-icon icon="mdi:arrow-left" width="28" height="28"></iconify-icon>
    </a>

    <h1 class="text-2xl md:text-3xl font-bold text-[#0f1f3d]">
        Edit Data Gudang
    </h1>
</div>

<div class="bg-white rounded-lg shadow p-6 overflow-hidden">
    <div class="bg-[#0f1f3d] text-white px-6 py-3.5 -mx-6 -mt-6 mb-5 rounded-t-lg">
        <h2 class="font-semibold">Ubah Data Gudang</h2>
    </div>

    <form method="POST" action="{{ route('admin.data-gudang.update', $gudang->id) }}" class="space-y-4">
        @csrf
        @method('PUT')

        <div class="mb-4">
            <label class="block text-sm font-semibold text-gray-700 mb-1">Nama Gudang</label>
            <input type="text" name="nama_gudang"
                value="{{ old('nama_gudang', $gudang->nama_gudang) }}"
                class="w-full border border-gray-300 rounded px-3 py-2 text-sm @error('nama_gudang') border-red-400 @enderror" required>
            @error('nama_gudang')
                <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
            @enderror
        </div>

        <div class="mb-4">
            <label class="block text-sm font-semibold text-gray-700 mb-1">Lokasi</label>
            <input type="text" name="lokasi"
                value="{{ old('lokasi', $gudang->lokasi) }}"
                placeholder="Contoh: Jl. Merdeka No. 10, Cilacap"
                class="w-full border border-gray-300 rounded px-3 py-2 text-sm @error('lokasi') border-red-400 @enderror">
            @error('lokasi')
                <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
            @enderror
        </div>

        <div class="mb-6">
            <label class="block text-sm font-semibold text-gray-700 mb-1">Operator Gudang</label>
            <select name="operator_gudang_id"
                class="w-full border border-gray-300 rounded px-3 py-2 text-sm">
                <option value="">-- Belum ada operator --</option>
                @foreach($operatorList as $op)
                    <option value="{{ $op->id }}" {{ old('operator_gudang_id', $gudang->operator_gudang_id) == $op->id ? 'selected' : '' }}>
                        {{ $op->nama }} ({{ $op->username }})
                    </option>
                @endforeach
            </select>
            <p class="text-xs text-gray-400 mt-1">
                Hanya user ber-role UPT yang belum ditugaskan ke gudang lain yang muncul di sini.
            </p>
        </div>

        <div class="flex justify-end gap-3 pt-2">
            <a href="{{ route('admin.data-gudang.index') }}"
                class="px-5 py-2.5 rounded bg-red-500 hover:bg-red-600 text-white text-sm font-semibold transition">
                Batal
            </a>

            <button type="submit"
                class="px-5 py-2.5 rounded bg-[#0f1f3d] hover:bg-[#16305c] text-white text-sm font-semibold transition">
                Ubah
            </button>
        </div>
    </form>
</div>
@endsection