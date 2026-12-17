@extends('layouts.admin')

@php($pageTitle = 'Data User')

@section('content')
<div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3 mb-5">
    <div>
        <h1 class="text-2xl md:text-3xl font-bold text-[#0f1f3d] mb-1">Data User</h1>
        <p class="text-sm text-gray-500 mt-1">Kelola akun admin dan operator gudang (UPT).</p>
    </div>

    <div class="flex items-center gap-3 shrink-0">
        <a href="{{ route('admin.data-user.index') }}"
            class="inline-flex items-center gap-2 bg-white hover:bg-gray-200 text-gray-700 text-sm font-medium px-4 py-2.5 rounded-lg border border-gray-300">
            <iconify-icon icon="mdi:reload" width="16" height="16"></iconify-icon>
            Reload
        </a>

        <a href="{{ route('admin.data-user.create') }}"
        class="inline-flex items-center gap-2 bg-green-600 hover:bg-green-700 text-white text-sm font-medium px-4 py-2.5 rounded-lg">
            <iconify-icon icon="mdi:plus" width="16" height="16"></iconify-icon>
            Tambah User
        </a>
    </div>
</div>

    @if(session('error'))
        <div class="mb-4 bg-red-50 border border-red-200 text-red-700 text-sm rounded px-4 py-2">
            {{ session('error') }}
        </div>
    @endif

    <div class="bg-white rounded-xl shadow p-5 mb-4">
        <form method="GET" id="data-user-search-form" class="flex flex-col sm:flex-row sm:items-center gap-3">
            <div class="flex flex-col sm:flex-row sm:items-center gap-3">
                <div class="flex items-center gap-2 text-sm text-gray-500">
                    Show
                    <select name="per_page"
                        class="border border-gray-300 rounded-md px-2 py-1.5 text-gray-700">
                        @foreach([10, 25, 50, 100] as $jumlah)
                            <option value="{{ $jumlah }}" {{ $perPage == $jumlah ? 'selected' : '' }}>
                                {{ $jumlah }}
                            </option>
                        @endforeach
                    </select>
                    entries
                </div>

                <select name="role"
                    class="border border-gray-300 rounded-md px-3 py-2 text-sm bg-white text-gray-700">
                    <option value="">Semua Role</option>
                    <option value="admin" {{ $role === 'admin' ? 'selected' : '' }}>Admin</option>
                    <option value="upt" {{ $role === 'upt' ? 'selected' : '' }}>UPT</option>
                </select>
            </div>

            <div class="relative w-full sm:w-72 sm:ml-auto">
                <iconify-icon icon="mdi:magnify" width="16" height="16" class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></iconify-icon>

                <input type="text" id="data-user-search" name="search" value="{{ $search }}" placeholder="Search" autocomplete="off" class="w-full border border-gray-300 rounded-lg pl-10 pr-3 py-2.5 text-sm placeholder-gray-400 focus:outline-none focus:ring-1 focus:ring-blue-900">
            </div>
        </form>
    </div>

    <div class="bg-white rounded-xl shadow overflow-hidden" id="data-user-table-container">
        <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-[#0f1f3d] text-white text-left text-xs font-semibold uppercase tracking-wide">
                <tr>
                    <th class="p-4">Nama</th>
                    <th class="p-4">Username</th>
                    <th class="p-4">Jabatan</th>
                    <th class="p-4">Gudang</th>
                    <th class="p-4">Role</th>
                    <th class="p-4">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($userList as $item)
                    <tr class="border-b border-gray-100">
                        <td class="p-4 text-gray-700">{{ $item->nama }}</td>
                        <td class="p-4 text-gray-700">{{ $item->username }}</td>
                        <td class="p-4 text-gray-700">{{ $item->jabatan ?? '-' }}</td>
                        <td class="p-4 text-gray-700">{{ $item->gudang->nama_gudang ?? '-' }}</td>
                        <td class="p-2.5">
                            <span class="px-2 py-0.5 rounded text-xs font-medium
                                {{ $item->role === 'admin' ? 'bg-blue-100 text-blue-700' : 'bg-orange-100 text-orange-700' }}">
                                {{ strtoupper($item->role) }}
                            </span>
                        </td>
                        <td class="p-2.5">
                            <div class="flex items-center gap-3">
                                <a href="{{ route('admin.data-user.edit', $item->id) }}" class="text-blue-600 hover:text-blue-800">
                                    <iconify-icon icon="mdi:pencil-outline" width="18" height="18"></iconify-icon>
                                </a>
                                <form method="POST" action="{{ route('admin.data-user.destroy', $item->id) }}"
                                      onsubmit="return confirm('Yakin hapus user ini?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="text-red-600 hover:text-red-800">
                                        <iconify-icon icon="mdi:trash-can-outline" width="18" height="18"></iconify-icon>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="p-4 text-center text-gray-400">Belum ada data.</td></tr>
                @endforelse
            </tbody>
        </table>
        </div>
    </div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('data-user-search-form');
    const searchInput = document.getElementById('data-user-search');
    const tableContainer = document.getElementById('data-user-table-container');

    if (!form || !searchInput || !tableContainer) return;

    const perPageSelect = form.querySelector('select[name="per_page"]');
    const roleSelect = form.querySelector('select[name="role"]');

    let debounceTimer;
    let controller;

    async function cariUser() {
        if (controller) controller.abort();

        controller = new AbortController();

        const params = new URLSearchParams(new FormData(form));
        params.set('page', 1);

        const url = new URL(window.location.href);
        url.search = params.toString();

        try {
            const response = await fetch(url, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                signal: controller.signal
            });

            if (!response.ok) throw new Error('Gagal mengambil data user.');

            const html = await response.text();
            const parser = new DOMParser();
            const documentBaru = parser.parseFromString(html, 'text/html');
            const tabelBaru = documentBaru.getElementById('data-user-table-container');

            if (tabelBaru) {
                tableContainer.innerHTML = tabelBaru.innerHTML;
                window.history.replaceState({}, '', url);
            }
        } catch (error) {
            if (error.name !== 'AbortError') console.error(error);
        }
    }

    searchInput.addEventListener('input', function () {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(cariUser, 400);
    });

    perPageSelect.addEventListener('change', function () {
        clearTimeout(debounceTimer);
        cariUser();
    });

    roleSelect.addEventListener('change', function () {
        clearTimeout(debounceTimer);
        cariUser();
    });

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        clearTimeout(debounceTimer);
        cariUser();
    });
});
</script>

@endsection