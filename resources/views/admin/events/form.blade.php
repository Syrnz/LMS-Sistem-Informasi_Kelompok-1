@extends('layouts.app')

@section('content')
    @php
        $field = 'h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 shadow-theme-xs focus:border-brand-300 focus:ring-3 focus:ring-brand-500/10 focus:outline-hidden dark:border-gray-700 dark:bg-gray-900 dark:text-white/90';
        $textarea = 'w-full rounded-lg border border-gray-300 bg-transparent px-3 py-2 text-sm text-gray-800 shadow-theme-xs focus:border-brand-300 focus:ring-3 focus:ring-brand-500/10 focus:outline-hidden dark:border-gray-700 dark:bg-gray-900 dark:text-white/90';
        $statusLabels = ['draft' => 'Draf', 'published' => 'Terbit', 'ongoing' => 'Berlangsung', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan'];
        $eventTypes = ['seminar' => 'Seminar', 'workshop' => 'Lokakarya', 'webinar' => 'Webinar', 'guest_lecture' => 'Kuliah Tamu', 'competition' => 'Kompetisi', 'other' => 'Kegiatan Lain'];
    @endphp
    <div>
        <x-common.page-breadcrumb :pageTitle="$title" />

        @if ($errors->any())
            <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-400">
                <p class="font-semibold">Periksa kembali data yang diisi.</p>
                <ul class="mt-1 list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <form method="POST" enctype="multipart/form-data" action="{{ $event ? route('admin.events.update', $event) : route('admin.events.store') }}" class="space-y-5">
            @csrf
            @if ($event) @method('PUT') @endif
            <div class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3">
                <div class="grid gap-5 md:grid-cols-2">
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 md:col-span-2">
                        Judul kegiatan
                        <input name="title" value="{{ old('title', $event?->title) }}" required maxlength="200" class="{{ $field }} mt-2">
                    </label>

                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">
                        Jenis kegiatan
                        <select name="event_type" required class="{{ $field }} mt-2">
                            @foreach ($eventTypes as $type => $label)
                                <option value="{{ $type }}" @selected(old('event_type', $event?->event_type ?? 'seminar') === $type)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>

                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">
                        Penyelenggara
                        <input name="organizer" value="{{ old('organizer', $event?->organizer ?? 'Program Studi Sistem Informasi') }}" maxlength="150" class="{{ $field }} mt-2">
                    </label>

                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">
                        Waktu mulai
                        <input type="datetime-local" name="start_at" value="{{ old('start_at', $event?->start_at?->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i')) }}" required class="{{ $field }} mt-2">
                    </label>

                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">
                        Waktu selesai
                        <input type="datetime-local" name="end_at" value="{{ old('end_at', $event?->end_at?->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i')) }}" required class="{{ $field }} mt-2">
                    </label>

                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">
                        Lokasi
                        <input name="location" value="{{ old('location', $event?->location) }}" maxlength="200" class="{{ $field }} mt-2">
                    </label>

                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">
                        Tautan daring (HTTPS)
                        <input type="url" name="online_url" value="{{ old('online_url', $event?->online_url) }}" class="{{ $field }} mt-2">
                    </label>

                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">
                        Status
                        <select name="status" class="{{ $field }} mt-2">
                            @foreach ($statusLabels as $status => $label)
                                <option value="{{ $status }}" @selected(old('status', $event?->status ?? 'draft') === $status)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>

                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">
                        Kuota peserta (opsional)
                        <input type="number" min="1" name="capacity" value="{{ old('capacity', $event?->capacity) }}" class="{{ $field }} mt-2">
                    </label>

                    <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300 md:col-span-2">
                        <input type="hidden" name="registration_required" value="0">
                        <input type="checkbox" name="registration_required" value="1" @checked(old('registration_required', $event?->registration_required ?? true)) class="size-4 rounded border-gray-300 text-brand-500 focus:ring-brand-500">
                        Pendaftaran peserta diperlukan
                    </label>

                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">
                        Pendaftaran dibuka
                        <input type="datetime-local" name="registration_open_at" value="{{ old('registration_open_at', $event?->registration_open_at?->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i')) }}" class="{{ $field }} mt-2">
                    </label>

                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">
                        Pendaftaran ditutup
                        <input type="datetime-local" name="registration_close_at" value="{{ old('registration_close_at', $event?->registration_close_at?->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i')) }}" class="{{ $field }} mt-2">
                    </label>

                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 md:col-span-2">
                        Deskripsi
                        <textarea name="description" rows="6" maxlength="20000" class="{{ $textarea }} mt-2">{{ old('description', $event?->description) }}</textarea>
                    </label>

                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">
                        Poster (JPG, PNG, WebP; maksimal 5 MB)
                        <input type="file" name="poster" accept="image/jpeg,image/png,image/webp" class="{{ $field }} mt-2 py-2">
                        @if ($event?->posterMedia)
                            <img src="{{ route('media.download', $event->posterMedia) }}" alt="Pratinjau poster" loading="lazy" onerror="this.style.display='none'" class="mt-2 h-24 w-auto rounded-lg border border-gray-200 object-cover dark:border-gray-700">
                            <a href="{{ route('media.download', $event->posterMedia) }}" class="mt-2 inline-block text-sm text-brand-500">Unduh poster saat ini</a>
                        @endif
                    </label>
                </div>
            </div>

            <div class="flex flex-wrap gap-3">
                <button class="inline-flex h-10 items-center rounded-lg bg-brand-500 px-5 text-sm font-medium text-white hover:bg-brand-600">Simpan kegiatan</button>
                <a href="{{ route('admin.events.index') }}" class="inline-flex h-10 items-center rounded-lg border border-gray-300 px-5 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-white/5">Batal</a>
            </div>
        </form>
    </div>
@endsection
