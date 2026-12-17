@extends(auth()->user()->isAdmin() ? 'layouts.admin' : 'layouts.upt')

@php($pageTitle = 'Profil')

@section('content')
<div class="flex items-center gap-2 mb-5">
    <a href="{{ route('profile') }}"
       class="text-[#0f1f3d] hover:text-blue-700 transition translate-y-1">
        <iconify-icon icon="mdi:arrow-left" width="28" height="28"></iconify-icon>
    </a>

    <h1 class="text-2xl md:text-3xl font-bold text-[#0f1f3d]">
        Edit Profil
    </h1>
</div>

<form method="POST" action="{{ route('profile.update') }}">
    @csrf
    @method('PUT')

    <div class="bg-white rounded-lg shadow p-6 overflow-hidden">
        <div class="bg-[#0f1f3d] text-white px-6 py-3.5 -mx-6 -mt-6 mb-6 rounded-t-lg">
            <h2 class="font-semibold">Edit Identitas dan Password</h2>
        </div>

        <div class="p-6">
            <div class="grid sm:grid-cols-2 gap-4 mb-4">
                <div>
                    <label class="block text-sm font-medium mb-1">Nama</label>
                    <input type="text" name="nama" value="{{ old('nama', $user->nama) }}"
                           class="w-full border rounded px-3 py-2 text-sm @error('nama') border-red-400 @enderror" required>
                    @error('nama') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Username</label>
                    <input type="text" name="username" value="{{ old('username', $user->username) }}"
                           class="w-full border rounded px-3 py-2 text-sm @error('username') border-red-400 @enderror" required>
                    @error('username') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="mb-4">
                <label class="block text-sm font-medium mb-1">Alamat</label>
                <textarea name="alamat" rows="3" class="w-full border rounded px-3 py-2 text-sm">{{ old('alamat', $user->alamat) }}</textarea>
            </div>

            <div>
                <label class="block text-sm font-medium mb-1">Jabatan</label>
                <input type="text" name="jabatan" value="{{ old('jabatan', $user->jabatan) }}"
                       class="w-full border rounded px-3 py-2 text-sm">
            </div>
        </div>
    </div>

    <div class="bg-white rounded shadow overflow-hidden mb-5">
        <div class="bg-[#0f1f3d] text-white text-sm font-semibold px-5 py-3">Edit Password</div>

        <div class="p-6">
            <div class="mb-4">
                <label class="block text-sm font-medium mb-1">Password</label>
                <input type="password" name="password"
                       class="w-full border rounded px-3 py-2 text-sm @error('password') border-red-400 @enderror"
                       placeholder="Kosongkan jika tidak ingin mengubah password">
                @error('password') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Konfirmasi Password</label>
                <input type="password" name="password_confirmation" class="w-full border rounded px-3 py-2 text-sm">
            </div>
            
            <div class="flex gap-3 py-6">
                <a href="{{ route('profile') }}"
                class="flex-1 text-center bg-red-500 hover:bg-red-600 text-white py-2 rounded text-sm">Batal</a>
                <button type="submit"
                        class="flex-1 bg-[#0f1f3d] hover:bg-[#16305e] text-white py-2 rounded text-sm">Update</button>
            </div>
        </div>
    </div>

    
</form>
@endsection
