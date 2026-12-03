@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/3';
    @endphp
    <div>
        <x-common.page-breadcrumb pageTitle="Kelas Perkuliahan" />
        @include('admin.academic._flash')

        <div class="{{ $card }}">
            <div class="flex flex-col gap-4 border-b border-gray-200 p-5 md:flex-row md:items-end md:justify-between dark:border-gray-800">
                <form method="GET" action="{{ route('admin.course-offerings.index') }}" class="flex flex-wrap items-end gap-3">
                    <x-form.select label="Semester" name="semester_id">
                        <option value="">Semua semester</option>
                        @foreach ($semesters as $semester)
                            <option value="{{ $semester->id }}" @selected(($filters['semester_id'] ?? null) === $semester->id)>{{ $semester->name }}</option>
                        @endforeach
                    </x-form.select>
                    <x-form.select label="Status" name="status">
                        <option value="">Semua status</option>
                        @foreach (['draft' => 'Draft', 'active' => 'Aktif', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan'] as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['status'] ?? null) === $value)>{{ $label }}</option>
                        @endforeach
                    </x-form.select>
                    <button class="h-10 rounded-lg bg-gray-800 px-4 text-sm font-medium text-white hover:bg-gray-700 dark:bg-white/10">Terapkan</button>
                </form>
                <a href="{{ route('admin.course-offerings.create') }}" class="inline-flex h-10 shrink-0 items-center rounded-lg bg-brand-500 px-4 text-sm font-medium whitespace-nowrap text-white transition hover:bg-brand-600">+ Tambah kelas</a>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-gray-200 text-xs text-gray-500 uppercase dark:border-gray-800 dark:text-gray-400">
                        <tr>
                            <th class="px-5 py-3 font-medium">Mata kuliah</th>
                            <th class="px-5 py-3 font-medium">Kelas</th>
                            <th class="px-5 py-3 font-medium">Semester</th>
                            <th class="px-5 py-3 font-medium">Kapasitas</th>
                            <th class="px-5 py-3 font-medium">Mode</th>
                            <th class="px-5 py-3 font-medium">Status</th>
                            <th class="px-5 py-3 text-right font-medium">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @forelse ($items as $offering)
                            <tr>
                                <td class="px-5 py-3 text-gray-700 dark:text-gray-300">{{ $offering->course?->code }} — {{ $offering->course?->name }}</td>
                                <td class="px-5 py-3 font-medium text-gray-800 dark:text-white/90">{{ $offering->class_code }}</td>
                                <td class="px-5 py-3 text-gray-700 dark:text-gray-300">{{ $offering->semester?->name }}</td>
                                <td class="px-5 py-3 text-gray-700 dark:text-gray-300">{{ $offering->capacity }}</td>
                                <td class="px-5 py-3 text-gray-700 dark:text-gray-300">{{ ucfirst($offering->delivery_mode) }}</td>
                                <td class="px-5 py-3 text-gray-700 dark:text-gray-300">{{ ucfirst($offering->status) }}</td>
                                <td class="px-5 py-3">
                                    <div class="flex items-center justify-end gap-4">
                                        <a href="{{ route('admin.course-offerings.show', $offering) }}" class="text-sm font-medium text-brand-500 hover:text-brand-600">Detail</a>
                                        <a href="{{ route('admin.course-offerings.edit', $offering) }}" class="text-sm font-medium text-brand-500 hover:text-brand-600">Ubah</a>
                                        <form method="POST" action="{{ route('admin.course-offerings.destroy', $offering) }}" onsubmit="return confirm('Hapus kelas {{ e($offering->class_code) }}?')">
                                            @csrf @method('DELETE')
                                            <button class="text-sm font-medium text-red-600 hover:text-red-700 dark:text-red-400">Hapus</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-5 py-10 text-center text-gray-500 dark:text-gray-400">Belum ada kelas perkuliahan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @include('admin.academic._pager')
        </div>
    </div>
@endsection
