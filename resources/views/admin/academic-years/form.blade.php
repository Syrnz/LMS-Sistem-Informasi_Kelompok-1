@extends('layouts.app')

@section('content')
    @php
        $editing = $item !== null;
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3 md:p-6';
        $checkbox = 'text-brand-500 focus:ring-brand-500/20 size-4 rounded border-gray-300 dark:border-gray-700';
    @endphp
    <div>
        <x-common.page-breadcrumb :pageTitle="$title" />

        <form method="POST" action="{{ $editing ? route('admin.academic-years.update', $item) : route('admin.academic-years.store') }}" class="space-y-6">
            @csrf
            @if ($editing) @method('PUT') @endif

            <div class="{{ $card }}">
                <div class="grid grid-cols-1 gap-5 md:grid-cols-3">
                    <x-form.input label="Tahun akademik" name="name" :value="$item?->name" :required="true" placeholder="2025/2026"
                        hint="Format TTTT/TTTT, tahun kedua = tahun pertama + 1." />
                    <x-form.input label="Tanggal mulai" name="start_date" type="date" :value="$item?->start_date?->toDateString()" :required="true" />
                    <x-form.input label="Tanggal selesai" name="end_date" type="date" :value="$item?->end_date?->toDateString()" :required="true" />
                </div>

                <div class="mt-5">
                    <input type="hidden" name="is_active" value="0" />
                    <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                        <input type="checkbox" name="is_active" value="1" class="{{ $checkbox }}" @checked(old('is_active', $item?->is_active ?? false)) />
                        Jadikan tahun akademik aktif
                    </label>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Hanya satu tahun akademik yang aktif. Mengaktifkan yang ini menonaktifkan yang lain beserta semesternya.</p>
                </div>
            </div>

            <div class="flex items-center gap-3">
                <button class="bg-brand-500 hover:bg-brand-600 shadow-theme-xs h-11 rounded-lg px-5 text-sm font-medium text-white transition">{{ $editing ? 'Simpan perubahan' : 'Buat tahun akademik' }}</button>
                <a href="{{ route('admin.academic-years.index') }}" class="text-sm text-gray-500 hover:text-gray-700 dark:text-gray-400">Batal</a>
            </div>
        </form>
    </div>
@endsection
