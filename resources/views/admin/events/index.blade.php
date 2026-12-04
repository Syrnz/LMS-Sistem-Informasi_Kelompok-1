@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/3';
        $field = 'h-10 rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 shadow-theme-xs focus:border-brand-300 focus:ring-3 focus:ring-brand-500/10 focus:outline-hidden dark:border-gray-700 dark:bg-gray-900 dark:text-white/90';
        $link = 'text-sm font-medium text-brand-500 hover:text-brand-600 dark:text-brand-400';
    @endphp
    <div>
        <x-common.page-breadcrumb pageTitle="Kelola Kegiatan" />

        @if (session('status'))
            <div class="mb-4 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-700 dark:border-green-500/30 dark:bg-green-500/10 dark:text-green-400">{{ session('status') }}</div>
        @endif

        <div class="{{ $card }}">
            <div class="flex flex-col gap-4 border-b border-gray-200 p-5 md:flex-row md:items-end md:justify-between dark:border-gray-800">
                <form method="GET" action="{{ route('admin.events.index') }}" class="flex flex-wrap items-end gap-3">
                    <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Cari judul atau lokasi" class="{{ $field }} w-64">
                    <select name="event_type" class="{{ $field }}">
                        <option value="">Semua jenis</option>
                        @foreach (\App\Models\Event::TYPES as $type)
                            <option value="{{ $type }}" @selected(($filters['event_type'] ?? '') === $type)>{{ match ($type) { 'seminar' => 'Seminar', 'workshop' => 'Lokakarya', 'webinar' => 'Webinar', 'guest_lecture' => 'Kuliah Tamu', 'competition' => 'Kompetisi', default => 'Kegiatan Lain' } }}</option>
                        @endforeach
                    </select>
                    <select name="status" class="{{ $field }}">
                        <option value="">Semua status</option>
                        @foreach (\App\Models\Event::STATUSES as $status)
                            <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ ['draft' => 'Draf', 'published' => 'Terbit', 'ongoing' => 'Berlangsung', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan'][$status] }}</option>
                        @endforeach
                    </select>
                    <button class="h-10 rounded-lg bg-gray-800 px-4 text-sm font-medium text-white hover:bg-gray-700 dark:bg-white/10">Terapkan</button>
                </form>
                <a href="{{ route('admin.events.create') }}" class="inline-flex h-10 items-center justify-center rounded-lg bg-brand-500 px-4 text-sm font-medium text-white shadow-theme-xs transition hover:bg-brand-600">+ Tambah kegiatan</a>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-gray-200 text-xs text-gray-500 uppercase dark:border-gray-800 dark:text-gray-400">
                        <tr>
                            <th class="px-5 py-3 font-medium">Kegiatan</th>
                            <th class="px-5 py-3 font-medium">Jadwal</th>
                            <th class="px-5 py-3 font-medium">Lokasi</th>
                            <th class="px-5 py-3 font-medium">Status</th>
                            <th class="px-5 py-3 text-right font-medium">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @forelse ($events as $event)
                            <tr>
                                <td class="px-5 py-3">
                                    <div class="font-medium text-gray-800 dark:text-white/90">{{ $event->title }}</div>
                                    <div class="text-xs text-gray-500 dark:text-gray-400">{{ $event->eventTypeLabel() }}</div>
                                </td>
                                <td class="px-5 py-3 text-gray-700 dark:text-gray-300">{{ $event->start_at->setTimezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y H:i') }}</td>
                                <td class="px-5 py-3 text-gray-700 dark:text-gray-300">{{ $event->location ?? 'Daring' }}</td>
                                <td class="px-5 py-3">
                                    <span class="rounded-full px-2.5 py-1 text-xs {{ $event->status === 'published' || $event->status === 'ongoing' ? 'bg-green-50 text-green-700 dark:bg-green-500/10 dark:text-green-400' : 'bg-gray-100 text-gray-700 dark:bg-white/10 dark:text-gray-300' }}">
                                        {{ ['draft' => 'Draf', 'published' => 'Terbit', 'ongoing' => 'Berlangsung', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan'][$event->status] }}
                                    </span>
                                </td>
                                <td class="px-5 py-3">
                                    <div class="flex items-center justify-end gap-4">
                                        @if ($event->status === 'draft')
                                            <form method="POST" action="{{ route('admin.events.publish', $event) }}">@csrf<button class="{{ $link }}">Terbitkan</button></form>
                                        @endif
                                        <a href="{{ route('admin.events.edit', $event) }}" class="{{ $link }}">Ubah</a>
                                        <form method="POST" action="{{ route('admin.events.destroy', $event) }}" onsubmit="return confirm('Hapus kegiatan ini?')">
                                            @csrf
                                            @method('DELETE')
                                            <button class="text-sm font-medium text-red-600 hover:text-red-700 dark:text-red-400">Hapus</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-5 py-10 text-center text-gray-500 dark:text-gray-400">Belum ada kegiatan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="flex items-center justify-between border-t border-gray-200 px-5 py-4 text-sm text-gray-500 dark:border-gray-800 dark:text-gray-400">
                <span>{{ $events->total() }} kegiatan</span>
                <div class="flex gap-2">
                    @if ($events->previousPageUrl())
                        <a href="{{ $events->previousPageUrl() }}" class="rounded-lg border border-gray-300 px-3 py-1.5 hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-white/5">‹ Sebelumnya</a>
                    @endif
                    @if ($events->nextPageUrl())
                        <a href="{{ $events->nextPageUrl() }}" class="rounded-lg border border-gray-300 px-3 py-1.5 hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-white/5">Berikutnya ›</a>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
