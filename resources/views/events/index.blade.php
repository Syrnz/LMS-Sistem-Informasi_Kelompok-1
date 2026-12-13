@extends('layouts.app')

@section('content')
    <div>
        <x-common.page-breadcrumb pageTitle="Kegiatan" />
        <div class="grid gap-4 md:grid-cols-2">
            @forelse ($events as $event)
                <article class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3">
                    @if ($event->posterMedia && $event->posterMedia->isPublicImage())
                        <img src="{{ route('media.download', $event->posterMedia) }}" alt="{{ $event->title }}" loading="lazy" onerror="this.style.display='none'" class="mb-4 aspect-video w-full rounded-xl object-cover">
                    @endif
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="rounded-full bg-brand-50 px-2.5 py-1 text-xs font-medium text-brand-600 dark:bg-brand-500/10 dark:text-brand-400">{{ $event->eventTypeLabel() }}</span>
                        <span class="text-xs text-gray-500 dark:text-gray-400">{{ $event->start_at->setTimezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y H:i') }}</span>
                    </div>
                    <h2 class="mt-3 text-lg font-semibold text-gray-800 dark:text-white/90">{{ $event->title }}</h2>
                    <p class="mt-2 whitespace-pre-line text-sm text-gray-600 dark:text-gray-300">{{ $event->description }}</p>
                    <div class="mt-4 flex flex-wrap items-center gap-4 border-t border-gray-100 pt-3 text-sm dark:border-gray-800">
                        <span class="text-gray-500 dark:text-gray-400">{{ $event->location ?? 'Daring' }}</span>
                        @if ($event->online_url)
                            <a href="{{ $event->online_url }}" target="_blank" rel="noopener noreferrer" class="font-medium text-brand-500">Buka tautan daring</a>
                        @endif
                        @if ($event->posterMedia)
                            <a href="{{ route('media.download', $event->posterMedia) }}" class="font-medium text-brand-500">Unduh poster</a>
                        @endif
                    </div>
                </article>
            @empty
                <div class="rounded-2xl border border-dashed border-gray-300 bg-white p-8 text-center text-sm text-gray-500 dark:border-gray-700 dark:bg-white/3 dark:text-gray-400 md:col-span-2">Belum ada kegiatan yang dipublikasikan.</div>
            @endforelse
        </div>
        <div class="mt-5">{{ $events->links() }}</div>
    </div>
@endsection
