@extends('layouts.app')

@section('content')
    @php
        $editing = $item !== null;
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3 md:p-6';
        $selectedProgram = old('study_program_id', $item?->study_program_id);
    @endphp
    <div>
        <x-common.page-breadcrumb :pageTitle="$title" />
        @include('admin.academic._flash')

        @if ($programs->isEmpty())
            <div class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300">
                Belum ada program studi yang dapat dikelola.
            </div>
        @endif

        <form method="POST" action="{{ $editing ? route('admin.courses.update', $item) : route('admin.courses.store') }}" class="space-y-6">
            @csrf
            @if ($editing) @method('PUT') @endif
            <div class="{{ $card }}">
                <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                    <x-form.select label="Program studi" name="study_program_id" :required="true">
                        <option value="">Pilih program studi</option>
                        @foreach ($programs as $program)
                            <option value="{{ $program->id }}" @selected($selectedProgram === $program->id)>{{ $program->code }} — {{ $program->name }}</option>
                        @endforeach
                    </x-form.select>
                    <x-form.input label="Kode mata kuliah" name="code" :value="$item?->code" :required="true" />
                    <x-form.input label="Nama mata kuliah" name="name" :value="$item?->name" :required="true" />
                    <x-form.input label="Jumlah SKS" name="credits" type="number" min="1" max="32767" :value="$item?->credits" :required="true" />
                    <label class="block">
                        <span class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Deskripsi</span>
                        <textarea name="description" rows="4" class="min-h-24 w-full rounded-lg border border-gray-300 bg-transparent px-3 py-2 text-sm text-gray-800 focus:border-brand-300 focus:ring-3 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">{{ old('description', $item?->description) }}</textarea>
                    </label>
                </div>
                <div class="mt-5">
                    <input type="hidden" name="is_active" value="0" />
                    <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                        <input type="checkbox" name="is_active" value="1" class="size-4 rounded border-gray-300 text-brand-500 focus:ring-brand-500/20 dark:border-gray-700" @checked(old('is_active', $item?->is_active ?? true)) />
                        Mata kuliah aktif
                    </label>
                </div>
            </div>
            <div class="flex items-center gap-3">
                <button class="h-11 rounded-lg bg-brand-500 px-5 text-sm font-medium text-white transition hover:bg-brand-600">{{ $editing ? 'Simpan perubahan' : 'Buat mata kuliah' }}</button>
                <a href="{{ route('admin.courses.index') }}" class="text-sm text-gray-500 hover:text-gray-700 dark:text-gray-400">Batal</a>
            </div>
        </form>
    </div>
@endsection
