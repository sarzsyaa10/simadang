@extends('layouts.admin')

@php($pageTitle = 'Data User')

@section('content')
<div class="flex items-center gap-2 mb-5">
    <a href="{{ route('admin.data-user.index') }}"
       class="text-[#0f1f3d] hover:text-blue-700 transition translate-y-1">
        <iconify-icon icon="mdi:arrow-left" width="28" height="28"></iconify-icon>
    </a>

    <h1 class="text-2xl md:text-3xl font-bold text-[#0f1f3d]">
        Edit Data User
    </h1>
</div>

<div class="bg-white rounded-lg shadow p-6 overflow-hidden">
    <div class="bg-[#0f1f3d] text-white px-6 py-3.5 -mx-6 -mt-6 mb-5 rounded-t-lg">
        <h2 class="font-semibold">Ubah Data User</h2>
    </div>

    <form method="POST" action="{{ route('admin.data-user.update', $user->id) }}" class="space-y-4">
        @csrf
        @method('PUT')

        <div class="grid sm:grid-cols-2 gap-4 mb-4">
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1">Nama</label>
                <input type="text" name="nama" value="{{ old('nama', $user->nama) }}"
                    class="w-full border border-gray-300 rounded px-3 py-2 text-sm @error('nama') border-red-400 @enderror" required>
                @error('nama')
                    <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1">Username</label>
                <input type="text" name="username" value="{{ old('username', $user->username) }}"
                    class="w-full border border-gray-300 rounded px-3 py-2 text-sm @error('username') border-red-400 @enderror" required>
                @error('username')
                    <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <div class="mb-4">
            <label class="block text-sm font-semibold text-gray-700 mb-1">Jabatan</label>
            <input type="text" name="jabatan" value="{{ old('jabatan', $user->jabatan) }}"
                class="w-full border border-gray-300 rounded px-3 py-2 text-sm">
        </div>

        <div class="grid sm:grid-cols-2 gap-4 mb-4">
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1">Password</label>
                <input type="password" name="password"
                    class="w-full border border-gray-300 rounded px-3 py-2 text-sm @error('password') border-red-400 @enderror"
                    placeholder="Kosongkan jika tidak ingin mengubah password">
                @error('password')
                    <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1">Konfirmasi Password</label>
                <input type="password" name="password_confirmation"
                    class="w-full border border-gray-300 rounded px-3 py-2 text-sm">
            </div>
        </div>

        <div class="mb-4">
            <label class="block text-sm font-semibold text-gray-700 mb-1">Alamat</label>
            <textarea name="alamat" rows="3"
                class="w-full border border-gray-300 rounded px-3 py-2 text-sm">{{ old('alamat', $user->alamat) }}</textarea>
        </div>

        <div class="mb-6">
            <label class="block text-sm font-semibold text-gray-700 mb-1">Role</label>
            <select name="role" class="w-full border border-gray-300 rounded px-3 py-2 text-sm" required>
                <option value="admin" {{ old('role', $user->role) === 'admin' ? 'selected' : '' }}>Admin</option>
                <option value="upt" {{ old('role', $user->role) === 'upt' ? 'selected' : '' }}>UPT</option>
            </select>

            @if($user->gudang)
                <p class="text-xs text-gray-400 mt-1">
                    Saat ini terhubung ke gudang:
                    <strong>{{ $user->gudang->nama_gudang }}</strong>
                    (ubah lewat menu Data Gudang).
                </p>
            @else
                <p class="text-xs text-gray-400 mt-1">
                    Penautan ke gudang tertentu diatur lewat menu Data Gudang.
                </p>
            @endif
        </div>

        <div class="flex justify-end gap-3 pt-2">
            <a href="{{ route('admin.data-user.index') }}"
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