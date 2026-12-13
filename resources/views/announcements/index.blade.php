@extends('layouts.app')

@section('content')
    <div>
        <x-common.page-breadcrumb pageTitle="Pengumuman" />
        <div class="space-y-4">
            @forelse ($announcements as $announcement)
                <article class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3">
                    @if ($announcement->coverMedia && $announcement->coverMedia->isPublicImage())
                        <img src="{{ route('media.download', $announcement->coverMedia) }}" alt="{{ $announcement->title }}" loading="lazy" onerror="this.style.display='none'" class="mb-4 aspect-video w-full rounded-xl object-cover">
                    @endif
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="rounded-full bg-brand-50 px-2.5 py-1 text-xs font-medium text-brand-600 dark:bg-brand-500/10 dark:text-brand-400">{{ $announcement->category?->name ?? 'Pengumuman Prodi' }}</span>
                        <span class="text-xs text-gray-500 dark:text-gray-400">{{ $announcement->published_at?->setTimezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y') }}</span>
                    </div>
                    <h2 class="mt-3 text-lg font-semibold text-gray-800 dark:text-white/90">{{ $announcement->title }}</h2>
                    @if ($announcement->scope === 'course')
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $announcement->courseOffering?->course?->name }} · Kelas {{ $announcement->courseOffering?->class_code }}</p>
                    @endif
                    <p class="mt-3 whitespace-pre-line text-sm text-gray-600 dark:text-gray-300">{{ $announcement->content }}</p>
                    @if ($announcement->coverMedia || $announcement->attachments->isNotEmpty())
                        <div class="mt-4 flex flex-wrap gap-3 border-t border-gray-100 pt-3 dark:border-gray-800">
                            @if ($announcement->coverMedia)
                                <a href="{{ route('media.download', $announcement->coverMedia) }}" class="text-sm font-medium text-brand-500">Unduh sampul</a>
                            @endif
                            @foreach ($announcement->attachments as $attachment)
                                @if ($attachment->mediaFile)
                                    <a href="{{ route('media.download', $attachment->mediaFile) }}" class="text-sm font-medium text-brand-500">{{ $attachment->mediaFile->original_name }}</a>
                                @endif
                            @endforeach
                        </div>
                    @endif
                </article>
            @empty
                <div class="rounded-2xl border border-dashed border-gray-300 bg-white p-8 text-center text-sm text-gray-500 dark:border-gray-700 dark:bg-white/3 dark:text-gray-400">Belum ada pengumuman yang dapat ditampilkan.</div>
            @endforelse
        </div>
        <div class="mt-5">{{ $announcements->links() }}</div>
    </div>
@endsection
