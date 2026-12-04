@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/3';
        $field = 'h-10 rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 shadow-theme-xs focus:border-brand-300 focus:ring-3 focus:ring-brand-500/10 focus:outline-hidden dark:border-gray-700 dark:bg-gray-900 dark:text-white/90';
        $link = 'text-sm font-medium text-brand-500 hover:text-brand-600 dark:text-brand-400';
    @endphp
    <div>
        <x-common.page-breadcrumb pageTitle="Kelola Pengumuman" />

        @if (session('status'))
            <div class="mb-4 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-700 dark:border-green-500/30 dark:bg-green-500/10 dark:text-green-400">
                {{ session('status') }}
            </div>
        @endif

        <div class="{{ $card }}">
            <div class="flex flex-col gap-4 border-b border-gray-200 p-5 md:flex-row md:items-end md:justify-between dark:border-gray-800">
                <form method="GET" action="{{ route('admin.announcements.index') }}" class="flex flex-wrap items-end gap-3">
                    <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Cari judul pengumuman" class="{{ $field }} w-64">
                    <select name="scope" class="{{ $field }}">
                        <option value="">Semua target</option>
                        <option value="program" @selected(($filters['scope'] ?? '') === 'program')>Prodi / umum</option>
                        <option value="course" @selected(($filters['scope'] ?? '') === 'course')>Kelas</option>
                    </select>
                    <select name="status" class="{{ $field }}">
                        <option value="">Semua status</option>
                        <option value="draft" @selected(($filters['status'] ?? '') === 'draft')>Draf</option>
                        <option value="published" @selected(($filters['status'] ?? '') === 'published')>Terbit</option>
                        <option value="archived" @selected(($filters['status'] ?? '') === 'archived')>Arsip</option>
                    </select>
                    <button class="h-10 rounded-lg bg-gray-800 px-4 text-sm font-medium text-white hover:bg-gray-700 dark:bg-white/10">Terapkan</button>
                </form>
                <a href="{{ route('admin.announcements.create') }}" class="inline-flex h-10 items-center justify-center rounded-lg bg-brand-500 px-4 text-sm font-medium text-white shadow-theme-xs transition hover:bg-brand-600">
                    + Tambah pengumuman
                </a>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-gray-200 text-xs text-gray-500 uppercase dark:border-gray-800 dark:text-gray-400">
                        <tr>
                            <th class="px-5 py-3 font-medium">Pengumuman</th>
                            <th class="px-5 py-3 font-medium">Target</th>
                            <th class="px-5 py-3 font-medium">Status</th>
                            <th class="px-5 py-3 font-medium">Terbit</th>
                            <th class="px-5 py-3 text-right font-medium">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @forelse ($announcements as $announcement)
                            <tr>
                                <td class="px-5 py-3">
                                    <div class="font-medium text-gray-800 dark:text-white/90">{{ $announcement->title }}</div>
                                    <div class="text-xs text-gray-500 dark:text-gray-400">{{ $announcement->category?->name ?? 'Tanpa kategori' }}</div>
                                </td>
                                <td class="px-5 py-3 text-gray-700 dark:text-gray-300">
                                    {{ $announcement->scope === 'program' ? 'Prodi / umum' : ($announcement->courseOffering?->course?->code.' · '.($announcement->courseOffering?->class_code ?? 'Kelas')) }}
                                </td>
                                <td class="px-5 py-3">
                                    <span class="rounded-full px-2.5 py-1 text-xs {{ $announcement->status === 'published' ? 'bg-green-50 text-green-700 dark:bg-green-500/10 dark:text-green-400' : 'bg-gray-100 text-gray-700 dark:bg-white/10 dark:text-gray-300' }}">
                                        {{ ['draft' => 'Draf', 'published' => 'Terbit', 'archived' => 'Arsip'][$announcement->status] ?? $announcement->status }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 text-gray-700 dark:text-gray-300">{{ $announcement->published_at?->setTimezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y') ?? '—' }}</td>
                                <td class="px-5 py-3">
                                    <div class="flex items-center justify-end gap-4">
                                        @if ($announcement->status !== 'published')
                                            <form method="POST" action="{{ route('admin.announcements.publish', $announcement) }}">
                                                @csrf
                                                <button class="{{ $link }}">Terbitkan</button>
                                            </form>
                                        @endif
                                        <a href="{{ route('admin.announcements.edit', $announcement) }}" class="{{ $link }}">Ubah</a>
                                        <form method="POST" action="{{ route('admin.announcements.destroy', $announcement) }}" onsubmit="return confirm('Hapus pengumuman ini?')">
                                            @csrf
                                            @method('DELETE')
                                            <button class="text-sm font-medium text-red-600 hover:text-red-700 dark:text-red-400">Hapus</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-5 py-10 text-center text-gray-500 dark:text-gray-400">Belum ada pengumuman.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="flex items-center justify-between border-t border-gray-200 px-5 py-4 text-sm text-gray-500 dark:border-gray-800 dark:text-gray-400">
                <span>{{ $announcements->total() }} pengumuman</span>
                <div class="flex gap-2">
                    @if ($announcements->previousPageUrl())
                        <a href="{{ $announcements->previousPageUrl() }}" class="rounded-lg border border-gray-300 px-3 py-1.5 hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-white/5">‹ Sebelumnya</a>
                    @endif
                    @if ($announcements->nextPageUrl())
                        <a href="{{ $announcements->nextPageUrl() }}" class="rounded-lg border border-gray-300 px-3 py-1.5 hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-white/5">Berikutnya ›</a>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
