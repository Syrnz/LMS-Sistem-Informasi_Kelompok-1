@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
        $input = 'mt-1 w-full rounded-lg border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white';
        $backRoute = auth()->user()->hasAnyRole(['dosen', 'mahasiswa'])
            ? route('my-classes.show', $courseOffering)
            : route('admin.course-offerings.show', $courseOffering);
    @endphp
    <div class="space-y-6">
        <x-common.page-breadcrumb :pageTitle="$title" />
        @include('admin.academic._flash')

        <section class="{{ $card }}">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="text-sm font-medium text-brand-500">{{ $courseOffering->course->code }} &middot; Kelas {{ $courseOffering->class_code }}</p>
                    <h2 class="mt-1 text-xl font-semibold text-gray-800 dark:text-white/90">{{ $courseOffering->course->name }}</h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $courseOffering->semester->name }}</p>
                </div>
                <a href="{{ $backRoute }}" class="text-sm font-medium text-brand-600 hover:underline dark:text-brand-400">Kembali ke kelas</a>
            </div>
        </section>

        @if ($canPost)
            <section class="{{ $card }}">
                <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Buat topik baru</h2>
                <form method="POST" action="{{ route('my-classes.discussions.store', $courseOffering) }}" class="mt-4 grid gap-4">
                    @csrf
                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Judul
                        <input name="title" value="{{ old('title') }}" required minlength="3" maxlength="200" class="{{ $input }}">
                    </label>
                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Isi topik
                        <textarea name="content" rows="4" required maxlength="5000" class="{{ $input }}">{{ old('content') }}</textarea>
                    </label>
                    <button class="w-fit rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white">Kirim topik</button>
                </form>
            </section>
        @endif

        <section class="{{ $card }}">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Daftar topik</h2>
                <form method="GET" action="{{ route('my-classes.discussions.index', $courseOffering) }}" class="flex items-end gap-2">
                    <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Cari judul..." class="{{ $input }} mt-0">
                    <button class="rounded-lg bg-gray-800 px-3 py-2 text-sm font-medium text-white dark:bg-white/10">Cari</button>
                </form>
            </div>

            <div class="mt-4 grid gap-3">
                @forelse ($threads as $thread)
                    @php
                        $lastActivity = $thread->last_reply_at ?? $thread->created_at;
                    @endphp
                    <article class="rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                <h3 class="font-semibold text-gray-800 dark:text-white/90">
                                    <a href="{{ route('my-classes.discussions.show', [$courseOffering, $thread]) }}" class="hover:underline">{{ $thread->title }}</a>
                                </h3>
                                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                    {{ $thread->author?->name ?? 'Pengguna dihapus' }} &middot;
                                    {{ $thread->replies_count }} balasan &middot;
                                    {{ \Illuminate\Support\Carbon::parse($lastActivity)->timezone('Asia/Jakarta')->diffForHumans() }}
                                </p>
                            </div>
                            @if ($thread->status === 'closed')
                                <span class="rounded-full bg-amber-50 px-3 py-1 text-xs font-medium text-amber-800 dark:bg-amber-500/10 dark:text-amber-300">Ditutup</span>
                            @else
                                <span class="rounded-full bg-green-50 px-3 py-1 text-xs font-medium text-green-700 dark:bg-green-500/10 dark:text-green-300">Terbuka</span>
                            @endif
                        </div>
                    </article>
                @empty
                    <p class="py-8 text-center text-sm text-gray-500 dark:text-gray-400">Belum ada topik diskusi.</p>
                @endforelse
            </div>

            @if ($threads->hasPages())
                <div class="mt-4">{{ $threads->links() }}</div>
            @endif
        </section>
    </div>
@endsection
