@extends('layouts.admin')

@php($pageTitle = 'Data Gudang')

@section('content')
<div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3 mb-5">
    <div>
        <h1 class="text-2xl md:text-3xl font-bold text-[#0f1f3d] mb-1">Data Gudang</h1>
        <p class="text-sm text-gray-500 mt-1">Kelola daftar gudang dan operator (UPT) yang bertanggung jawab.</p>
    </div>

    <div class="flex items-center gap-3 shrink-0">
        <a href="{{ route('admin.data-gudang.index') }}"
           class="inline-flex items-center gap-2 bg-white hover:bg-gray-200 text-gray-700 text-sm font-medium px-4 py-2.5 rounded-lg border border-gray-300">
            <iconify-icon icon="mdi:reload" width="16" height="16"></iconify-icon>
            Reload
        </a>
        <a href="{{ route('admin.data-gudang.create') }}"
           class="inline-flex items-center gap-2 bg-green-600 hover:bg-green-700 text-white text-sm font-medium px-4 py-2.5 rounded-lg">
            <iconify-icon icon="mdi:warehouse" width="16" height="16"></iconify-icon>
            Tambah Gudang
        </a>
    </div>
</div>

<div>

    @if(session('error'))
        <div class="mb-4 bg-red-50 border border-red-200 text-red-700 text-sm rounded px-4 py-2">
            {{ session('error') }}
        </div>
    @endif

    <div class="bg-white rounded-xl shadow p-5 mb-4">
        <form method="GET" id="data-gudang-search-form"
            class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex items-center gap-2 text-sm text-gray-500">
                Show
                <select name="per_page"
                        class="border border-gray-300 rounded-md px-2 py-1.5 text-gray-700">
                    <option value="10" {{ $perPage == 10 ? 'selected' : '' }}>10</option>
                    <option value="25" {{ $perPage == 25 ? 'selected' : '' }}>25</option>
                    <option value="50" {{ $perPage == 50 ? 'selected' : '' }}>50</option>
                    <option value="100" {{ $perPage == 100 ? 'selected' : '' }}>100</option>
                </select>
                entries
            </div>

            <div class="relative w-full sm:w-72">
                <iconify-icon icon="mdi:magnify" width="16" height="16" class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></iconify-icon>

                <input type="text" id="data-gudang-search" name="search" value="{{ $search }}" placeholder="Search" autocomplete="off"
                class="w-full border border-gray-300 rounded-lg pl-10 pr-3 py-2.5 text-sm placeholder-gray-400 focus:outline-none focus:ring-1 focus:ring-blue-900">
            </div>
        </form>
    </div>

    <div class="bg-white rounded-xl shadow overflow-hidden" id="data-gudang-table-container">
        <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-[#0f1f3d] text-white text-left text-xs font-semibold uppercase tracking-wide">
                <tr>
                    <th class="p-4">Nama Gudang</th>
                    <th class="p-4">Lokasi</th>
                    <th class="p-4">Operator (UPT)</th>
                    <th class="p-4">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($gudangList as $item)
                    <tr class="border-b border-gray-100">
                        <td class="p-4 text-gray-700">{{ $item->nama_gudang }}</td>
                        <td class="p-4 text-gray-700">{{ $item->lokasi ?? '-' }}</td>
                        <td class="p-4 text-gray-700">{{ $item->operator->nama ?? '-' }}</td>
                        <td class="p-2.5">
                            <div class="flex items-center gap-3">
                                <a href="{{ route('admin.data-gudang.edit', $item->id) }}" class="text-blue-600 hover:text-blue-800">
                                    <iconify-icon icon="mdi:pencil-outline" width="18" height="18"></iconify-icon>
                                </a>
                                <form method="POST" action="{{ route('admin.data-gudang.destroy', $item->id) }}"
                                      onsubmit="return confirm('Yakin hapus gudang ini?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="text-red-600 hover:text-red-800">
                                        <iconify-icon icon="mdi:trash-can-outline" width="18" height="18"></iconify-icon>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="p-4 text-center text-gray-400">Belum ada data.</td></tr>
                @endforelse
            </tbody>
        </table>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 items-center gap-3 px-5 py-4 border-t border-gray-100">
            <p class="text-sm text-gray-500 text-center sm:text-left">
                Showing {{ $gudangList->firstItem() ?? 0 }} to {{ $gudangList->lastItem() ?? 0 }} of {{ $gudangList->total() }} entries
            </p>

            <div class="flex items-center justify-center gap-1">
                <a href="{{ $gudangList->previousPageUrl() ?? '#' }}"
                class="px-3 py-1.5 text-sm rounded-md border border-gray-300 text-gray-600 {{ $gudangList->onFirstPage() ? 'pointer-events-none opacity-50' : 'hover:bg-gray-50' }}">
                    Previous
                </a>

                @foreach($gudangList->getUrlRange(1, $gudangList->lastPage()) as $page => $url)
                    <a href="{{ $url }}"
                    class="px-3 py-1.5 text-sm rounded-md {{ $page == $gudangList->currentPage() ? 'bg-[#0f1f3d] text-white' : 'border border-gray-300 text-gray-600 hover:bg-gray-50' }}">
                        {{ $page }}
                    </a>
                @endforeach

                <a href="{{ $gudangList->nextPageUrl() ?? '#' }}"
                class="px-3 py-1.5 text-sm rounded-md border border-gray-300 text-gray-600 {{ !$gudangList->hasMorePages() ? 'pointer-events-none opacity-50' : 'hover:bg-gray-50' }}">
                    Next
                </a>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('data-gudang-search-form');
    const searchInput = document.getElementById('data-gudang-search');
    const tableContainer = document.getElementById('data-gudang-table-container');

    if (!form || !searchInput || !tableContainer) return;

    const perPageSelect = form.querySelector('select[name="per_page"]');

    let debounceTimer;
    let controller;

    async function cariGudang() {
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

            if (!response.ok) throw new Error('Gagal mengambil data gudang.');

            const html = await response.text();
            const parser = new DOMParser();
            const documentBaru = parser.parseFromString(html, 'text/html');
            const tabelBaru = documentBaru.getElementById('data-gudang-table-container');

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
        debounceTimer = setTimeout(cariGudang, 400);
    });

    perPageSelect.addEventListener('change', function () {
        clearTimeout(debounceTimer);
        cariGudang();
    });

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        clearTimeout(debounceTimer);
        cariGudang();
    });
});
</script>

@endsection