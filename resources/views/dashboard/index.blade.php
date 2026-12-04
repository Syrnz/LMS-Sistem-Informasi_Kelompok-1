@extends('layouts.app')

@section('content')
    <div>
        <x-common.page-breadcrumb pageTitle="Dashboard" />

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-4 md:gap-6">
            @foreach ($cards as $card)
                <div class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3 md:p-6">
                    <span class="text-sm text-gray-500 dark:text-gray-400">{{ $card['label'] }}</span>
                    <h4 class="mt-2 text-title-sm font-bold text-gray-800 dark:text-white/90">{{ $card['value'] }}</h4>
                </div>
            @endforeach
        </div>

        <div class="mt-6 rounded-2xl border border-gray-200 bg-white p-6 dark:border-gray-800 dark:bg-white/3">
            <h2 class="text-lg font-semibold text-gray-800 dark:text-white/90">
                Halo, {{ auth()->user()->name }}!
            </h2>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                Berikut pengumuman terbaru untuk Anda.
            </p>

            <div class="mt-5 divide-y divide-gray-200 dark:divide-gray-800">
                @forelse ($announcements as $announcement)
                    <article class="py-4 first:pt-0 last:pb-0">
                        <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                            <h3 class="font-medium text-gray-800 dark:text-white/90">{{ $announcement->title }}</h3>
                            <time class="shrink-0 text-xs text-gray-500 dark:text-gray-400">
                                {{ \Illuminate\Support\Carbon::parse($announcement->published_at)->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y') }}
                            </time>
                        </div>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            {{ \Illuminate\Support\Str::limit(strip_tags($announcement->content), 180) }}
                        </p>
                    </article>
                @empty
                    <p class="py-4 text-sm text-gray-500 dark:text-gray-400">
                        Belum ada pengumuman terbaru.
                    </p>
                @endforelse
            </div>
        </div>
    </div>
@endsection
