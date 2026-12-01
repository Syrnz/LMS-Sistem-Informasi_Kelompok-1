@extends('layouts.app')

@section('content')
    @php
        $editing = $item !== null;
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3 md:p-6';
        $checkbox = 'text-brand-500 focus:ring-brand-500/20 size-4 rounded border-gray-300 dark:border-gray-700';
        $level = old('degree_level', $item?->degree_level ?? 'S1');
    @endphp
    <div>
        <x-common.page-breadcrumb :pageTitle="$title" />

        <form method="POST" action="{{ $editing ? route('admin.study-programs.update', $item) : route('admin.study-programs.store') }}" class="space-y-6">
            @csrf
            @if ($editing) @method('PUT') @endif

            <div class="{{ $card }}">
                <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                    <x-form.input label="Kode prodi" name="code" :value="$item?->code" :required="true" placeholder="SI"
                        hint="Huruf besar, angka, atau tanda hubung." />
                    <x-form.input label="Nama program studi" name="name" :value="$item?->name" :required="true" placeholder="Sistem Informasi" />

                    <x-form.select label="Jenjang" name="degree_level" :required="true">
                        @foreach (['D3', 'D4', 'S1', 'S2', 'S3'] as $option)
                            <option value="{{ $option }}" @selected($level === $option)>{{ $option }}</option>
                        @endforeach
                    </x-form.select>
                    <x-form.input label="Fakultas" name="faculty_name" :value="$item?->faculty_name" />
                </div>

                <div class="mt-5">
                    <label for="description" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-400">Deskripsi</label>
                    <textarea id="description" name="description" rows="3"
                        class="dark:bg-dark-900 shadow-theme-xs focus:border-brand-300 focus:ring-brand-500/10 w-full rounded-lg border border-gray-300 bg-transparent px-4 py-2.5 text-sm text-gray-800 focus:ring-3 focus:outline-hidden dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">{{ old('description', $item?->description) }}</textarea>
                    @error('description') <p class="text-error-500 mt-1.5 text-xs">{{ $message }}</p> @enderror
                </div>

                <div class="mt-5">
                    <input type="hidden" name="is_active" value="0" />
                    <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                        <input type="checkbox" name="is_active" value="1" class="{{ $checkbox }}" @checked(old('is_active', $item?->is_active ?? true)) />
                        Prodi aktif
                    </label>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Prodi nonaktif tidak muncul di pilihan prodi saat membuat akun.</p>
                </div>
            </div>

            <div class="flex items-center gap-3">
                <button class="bg-brand-500 hover:bg-brand-600 shadow-theme-xs h-11 rounded-lg px-5 text-sm font-medium text-white transition">{{ $editing ? 'Simpan perubahan' : 'Buat prodi' }}</button>
                <a href="{{ route('admin.study-programs.index') }}" class="text-sm text-gray-500 hover:text-gray-700 dark:text-gray-400">Batal</a>
            </div>
        </form>
    </div>
@endsection
