@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/3';
        $isLecturer = auth()->user()->hasRole('dosen');
    @endphp
    <div>
        <x-common.page-breadcrumb pageTitle="Kelas Saya" />

        <div class="{{ $card }}">
            <div class="flex flex-col gap-4 border-b border-gray-200 p-5 md:flex-row md:items-end md:justify-between dark:border-gray-800">
                <div>
                    <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">{{ $isLecturer ? 'Kelas yang Anda ampu' : 'Kelas yang Anda ikuti' }}</h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $items->total() }} kelas</p>
                </div>
                <form method="GET" action="{{ route('my-classes.index') }}" class="flex flex-wrap items-end gap-3">
                    <x-form.input label="Cari kelas" name="q" :value="$filters['q'] ?? ''" />
                    <x-form.select label="Periode" name="semester">
                        <option value="active" @selected($filters['semester'] === 'active')>Semester aktif</option>
                        <option value="all" @selected($filters['semester'] === 'all')>Semua semester</option>
                    </x-form.select>
                    <button class="h-10 rounded-lg bg-gray-800 px-4 text-sm font-medium text-white hover:bg-gray-700 dark:bg-white/10">Terapkan</button>
                </form>
            </div>

            <div class="grid grid-cols-1 gap-4 p-5 md:grid-cols-2 xl:grid-cols-3">
                @forelse ($items as $offering)
                    <article class="rounded-xl border border-gray-200 p-5 dark:border-gray-800">
                        <div class="flex items-start justify-between gap-3">
                            <span class="rounded-full bg-brand-50 px-2.5 py-1 text-xs font-medium text-brand-600 dark:bg-brand-500/10 dark:text-brand-400">{{ $offering->course->code }}</span>
                            <span class="rounded-full bg-gray-100 px-2.5 py-1 text-xs text-gray-600 dark:bg-white/10 dark:text-gray-300">{{ ucfirst($offering->status) }}</span>
                        </div>
                        <h3 class="mt-3 font-semibold text-gray-800 dark:text-white/90">{{ $offering->course->name }}</h3>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Kelas {{ $offering->class_code }} · {{ $offering->course->credits }} SKS</p>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $offering->semester->name }} {{ $offering->semester->academicYear?->name }}</p>
                        <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">{{ $offering->published_sections_count }} bagian terbit · {{ $offering->published_materials_count }} materi terbit</p>
                        <a href="{{ route('my-classes.show', $offering) }}" class="mt-5 inline-flex text-sm font-medium text-brand-500 hover:text-brand-600">Buka kelas →</a>
                        @unless ($isLecturer)
                            <a href="{{ route('my-classes.my-attendance.show', $offering) }}" class="mt-2 inline-flex text-sm font-medium text-brand-500 hover:text-brand-600">Riwayat presensi →</a>
                        @endunless
                    </article>
                @empty
                    <p class="py-8 text-sm text-gray-500 dark:text-gray-400 md:col-span-2 xl:col-span-3">Tidak ada kelas untuk filter yang dipilih.</p>
                @endforelse
            </div>
            <div class="border-t border-gray-200 px-5 py-4 dark:border-gray-800">{{ $items->links() }}</div>
        </div>
    </div>
@endsection
