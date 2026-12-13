@extends('layouts.app')

@section('content')
    @php
        $field = 'h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 shadow-theme-xs focus:border-brand-300 focus:ring-3 focus:ring-brand-500/10 focus:outline-hidden dark:border-gray-700 dark:bg-gray-900 dark:text-white/90';
        $textarea = 'w-full rounded-lg border border-gray-300 bg-transparent px-3 py-2 text-sm text-gray-800 shadow-theme-xs focus:border-brand-300 focus:ring-3 focus:ring-brand-500/10 focus:outline-hidden dark:border-gray-700 dark:bg-gray-900 dark:text-white/90';
        $selectedAttachments = old(
            'keep_attachment_ids',
            old('keep_attachment_ids_present')
                ? []
                : ($announcement?->attachments->pluck('media_file_id')->all() ?? []),
        );
    @endphp
    <div>
        <x-common.page-breadcrumb :pageTitle="$title" />

        @if ($errors->any())
            <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-400">
                <p class="font-semibold">Periksa kembali data yang diisi.</p>
                <ul class="mt-1 list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <form method="POST" enctype="multipart/form-data" action="{{ $announcement ? route('admin.announcements.update', $announcement) : route('admin.announcements.store') }}" class="space-y-5">
            @csrf
            @if ($announcement) @method('PUT') @endif
            <div class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3">
                <div class="grid gap-5 md:grid-cols-2">
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 md:col-span-2">
                        Judul
                        <input name="title" value="{{ old('title', $announcement?->title) }}" required maxlength="200" class="{{ $field }} mt-2">
                    </label>

                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">
                        Kategori
                        <select name="category_id" class="{{ $field }} mt-2">
                            <option value="">Tanpa kategori</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}" @selected(old('category_id', $announcement?->category_id) === $category->id)>{{ $category->name }}</option>
                            @endforeach
                        </select>
                    </label>

                    <div x-data="{ scope: @js(old('scope', $announcement?->scope ?? 'program')) }">
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">
                            Target publikasi
                            <select name="scope" x-model="scope" class="{{ $field }} mt-2">
                                <option value="program">Prodi / umum</option>
                                <option value="course">Kelas tertentu</option>
                            </select>
                        </label>
                        <div x-show="scope === 'course'" class="mt-4">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">
                                Kelas
                                <select name="course_offering_id" class="{{ $field }} mt-2">
                                    <option value="">Pilih kelas</option>
                                    @foreach ($courseOfferings as $offering)
                                        <option value="{{ $offering->id }}" @selected(old('course_offering_id', $announcement?->course_offering_id) === $offering->id)>
                                            {{ $offering->course?->code }} · {{ $offering->course?->name }} · {{ $offering->class_code }} · {{ $offering->semester?->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </label>
                        </div>
                    </div>

                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 md:col-span-2">
                        Isi pengumuman
                        <textarea name="content" rows="8" required maxlength="20000" class="{{ $textarea }} mt-2">{{ old('content', $announcement?->content) }}</textarea>
                    </label>

                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">
                        Status
                        <select name="status" class="{{ $field }} mt-2">
                            <option value="draft" @selected(old('status', $announcement?->status ?? 'draft') === 'draft')>Draf</option>
                            <option value="published" @selected(old('status', $announcement?->status) === 'published')>Terbit</option>
                            @if ($announcement?->status === 'archived')
                                <option value="archived" @selected(old('status', $announcement->status) === 'archived')>Arsip</option>
                            @endif
                        </select>
                    </label>

                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">
                        Tanggal kedaluwarsa (opsional)
                        <input type="datetime-local" name="expires_at" value="{{ old('expires_at', $announcement?->expires_at?->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i')) }}" class="{{ $field }} mt-2">
                    </label>

                    <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300 md:col-span-2">
                        <input type="hidden" name="is_pinned" value="0">
                        <input type="checkbox" name="is_pinned" value="1" @checked(old('is_pinned', $announcement?->is_pinned ?? false)) class="size-4 rounded border-gray-300 text-brand-500 focus:ring-brand-500">
                        Tampilkan sebagai pengumuman penting
                    </label>

                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">
                        Sampul (JPG, PNG, WebP; maksimal 5 MB)
                        <input type="file" name="cover" accept="image/jpeg,image/png,image/webp" class="{{ $field }} mt-2 py-2">
                        @if ($announcement?->coverMedia)
                            <img src="{{ route('media.download', $announcement->coverMedia) }}" alt="Pratinjau sampul" loading="lazy" onerror="this.style.display='none'" class="mt-2 h-24 w-auto rounded-lg border border-gray-200 object-cover dark:border-gray-700">
                            <a href="{{ route('media.download', $announcement->coverMedia) }}" class="mt-2 inline-block text-sm text-brand-500">Unduh sampul saat ini</a>
                        @endif
                    </label>

                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">
                        Lampiran (maksimal {{ config('lms.purposes.announcement.max_attachments') }})
                        <input type="file" name="attachments[]" multiple class="{{ $field }} mt-2 py-2">
                        <span class="mt-1 block text-xs text-gray-500 dark:text-gray-400">PDF, dokumen Word, JPG, PNG, atau WebP.</span>
                    </label>

                    @if ($announcement?->attachments->isNotEmpty())
                        <fieldset class="md:col-span-2">
                            <legend class="mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">Lampiran tersimpan</legend>
                            <input type="hidden" name="keep_attachment_ids_present" value="1">
                            <div class="space-y-2">
                                @foreach ($announcement->attachments as $attachment)
                                    <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                                        <input type="checkbox" name="keep_attachment_ids[]" value="{{ $attachment->media_file_id }}" @checked(in_array($attachment->media_file_id, $selectedAttachments, true)) class="size-4 rounded border-gray-300 text-brand-500 focus:ring-brand-500">
                                        {{ $attachment->mediaFile?->original_name ?? 'Berkas' }}
                                        @if ($attachment->mediaFile)
                                            <a href="{{ route('media.download', $attachment->mediaFile) }}" class="text-brand-500">Unduh</a>
                                        @endif
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                    @endif
                </div>
            </div>

            <div class="flex flex-wrap gap-3">
                <button class="inline-flex h-10 items-center rounded-lg bg-brand-500 px-5 text-sm font-medium text-white hover:bg-brand-600">Simpan pengumuman</button>
                <a href="{{ route('admin.announcements.index') }}" class="inline-flex h-10 items-center rounded-lg border border-gray-300 px-5 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-white/5">Batal</a>
            </div>
        </form>
    </div>
@endsection
