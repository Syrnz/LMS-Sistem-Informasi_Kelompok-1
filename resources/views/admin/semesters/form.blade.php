@extends('layouts.app')

@section('content')
    @php
        $editing = $item !== null;
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3 md:p-6';
        $checkbox = 'text-brand-500 focus:ring-brand-500/20 size-4 rounded border-gray-300 dark:border-gray-700';
        $selectedYear = old('academic_year_id', $item?->academic_year_id);
        $selectedCode = old('code', $item?->code ?? 'ganjil');
    @endphp
    <div>
        <x-common.page-breadcrumb :pageTitle="$title" />

        @if ($years->isEmpty())
            <div class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300">
                Belum ada tahun akademik. <a href="{{ route('admin.academic-years.create') }}" class="font-medium underline">Buat tahun akademik</a> terlebih dahulu.
            </div>
        @endif

        <form method="POST" action="{{ $editing ? route('admin.semesters.update', $item) : route('admin.semesters.store') }}" class="space-y-6">
            @csrf
            @if ($editing) @method('PUT') @endif

            <div class="{{ $card }}">
                <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                    <x-form.select label="Tahun akademik" name="academic_year_id" :required="true">
                        <option value="">Pilih tahun akademik</option>
                        @foreach ($years as $year)
                            <option value="{{ $year->id }}" @selected($selectedYear === $year->id)>{{ $year->name }} ({{ $year->start_date->format('d/m/Y') }} – {{ $year->end_date->format('d/m/Y') }})</option>
                        @endforeach
                    </x-form.select>
                    <x-form.select label="Jenis semester" name="code" :required="true">
                        @foreach (['ganjil' => 'Ganjil', 'genap' => 'Genap', 'pendek' => 'Pendek'] as $value => $label)
                            <option value="{{ $value }}" @selected($selectedCode === $value)>{{ $label }}</option>
                        @endforeach
                    </x-form.select>
                    <x-form.input label="Tanggal mulai" name="start_date" type="date" :value="$item?->start_date?->toDateString()" :required="true" />
                    <x-form.input label="Tanggal selesai" name="end_date" type="date" :value="$item?->end_date?->toDateString()" :required="true"
                        hint="Rentang semester harus berada dalam tahun akademik yang dipilih." />
                </div>
                <p class="mt-4 text-xs text-gray-500 dark:text-gray-400">Nama semester dibuat otomatis, mis. "Ganjil 2025/2026".</p>

                <div class="mt-5">
                    <input type="hidden" name="is_active" value="0" />
                    <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                        <input type="checkbox" name="is_active" value="1" class="{{ $checkbox }}" @checked(old('is_active', $item?->is_active ?? false)) />
                        Jadikan semester aktif
                    </label>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Hanya satu semester yang aktif. Tahun akademiknya ikut diaktifkan.</p>
                </div>
            </div>

            <div class="flex items-center gap-3">
                <button class="bg-brand-500 hover:bg-brand-600 shadow-theme-xs h-11 rounded-lg px-5 text-sm font-medium text-white transition">{{ $editing ? 'Simpan perubahan' : 'Buat semester' }}</button>
                <a href="{{ route('admin.semesters.index') }}" class="text-sm text-gray-500 hover:text-gray-700 dark:text-gray-400">Batal</a>
            </div>
        </form>
    </div>
@endsection
