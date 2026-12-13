@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
        $formatTime = fn (?string $iso): string => $iso === null
            ? '-'
            : \Illuminate\Support\Carbon::parse($iso)->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y H:i').' WIB';
    @endphp
    <div class="space-y-6">
        <x-common.page-breadcrumb :pageTitle="$title" />

        <section class="{{ $card }}">
            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Forum diskusi kelas Anda</h2>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Pilih kelas untuk membuka forum diskusinya. Topik baru dan balasan dibuat dari halaman forum kelas.</p>
        </section>

        @if ($classes === [])
            <section class="{{ $card }}">
                <p class="text-sm text-gray-500 dark:text-gray-400">Belum ada kelas yang menampilkan forum diskusi.</p>
            </section>
        @else
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($classes as $row)
                    <article class="{{ $card }}">
                        <span class="rounded-full bg-brand-50 px-2.5 py-1 text-xs font-medium text-brand-600 dark:bg-brand-500/10 dark:text-brand-400">{{ $row['course_code'] }}</span>
                        <h3 class="mt-2 font-semibold text-gray-800 dark:text-white/90">{{ $row['course_name'] }}</h3>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Kelas {{ $row['class_code'] }}</p>
                        <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                            {{ $row['threads_count'] }} topik &middot; aktivitas terakhir {{ $formatTime($row['last_activity_at']) }}
                        </p>
                        <a href="{{ route('my-classes.discussions.index', $row['offering']) }}" class="mt-4 inline-flex text-sm font-medium text-brand-500 hover:text-brand-600">Buka forum diskusi</a>
                    </article>
                @endforeach
            </div>

            <section class="{{ $card }}">
                <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Topik terbaru dari semua kelas saya</h3>

                <div class="mt-4 overflow-x-auto">
                    <table class="w-full min-w-[760px] text-left text-sm">
                        <thead class="border-b border-gray-200 text-xs text-gray-500 uppercase dark:border-gray-800 dark:text-gray-400">
                            <tr>
                                <th class="px-3 py-3 font-medium">Judul</th>
                                <th class="px-3 py-3 font-medium">Kelas</th>
                                <th class="px-3 py-3 font-medium">Penulis</th>
                                <th class="px-3 py-3 text-right font-medium">Balasan</th>
                                <th class="px-3 py-3 font-medium">Waktu</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @forelse ($threads as $thread)
                                <tr>
                                    <td class="px-3 py-3">
                                        <a href="{{ route('my-classes.discussions.show', [$thread['offering'], $thread['id']]) }}" class="font-medium text-gray-800 hover:text-brand-500 dark:text-white/90">{{ $thread['title'] }}</a>
                                    </td>
                                    <td class="px-3 py-3 text-gray-700 dark:text-gray-300">{{ $thread['course_code'] }} ({{ $thread['class_code'] }})</td>
                                    <td class="px-3 py-3 text-gray-700 dark:text-gray-300">{{ $thread['author_name'] ?? '-' }}</td>
                                    <td class="px-3 py-3 text-right text-gray-700 dark:text-gray-300">{{ $thread['replies_count'] }}</td>
                                    <td class="px-3 py-3 text-gray-700 dark:text-gray-300">{{ $formatTime($thread['created_at']) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">Belum ada topik diskusi.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </div>
@endsection
