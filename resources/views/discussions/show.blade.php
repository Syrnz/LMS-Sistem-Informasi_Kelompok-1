@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
        $input = 'mt-1 w-full rounded-lg border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white';
        $backRoute = auth()->user()->hasAnyRole(['dosen', 'mahasiswa'])
            ? route('my-classes.show', $courseOffering)
            : route('admin.course-offerings.show', $courseOffering);
        $canReply = $canPost && $thread->isOpen() && $courseOffering->status === 'active';
    @endphp
    <div class="space-y-6">
        <x-common.page-breadcrumb :pageTitle="$title" />
        @include('admin.academic._flash')

        <section class="{{ $card }}">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">{{ $thread->title }}</h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        {{ $thread->author?->name ?? 'Pengguna dihapus' }} &middot;
                        {{ $thread->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB
                        &middot; {{ $courseOffering->course->name }}
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    @if ($thread->status === 'closed')
                        <span class="rounded-full bg-amber-50 px-3 py-1 text-xs font-medium text-amber-800 dark:bg-amber-500/10 dark:text-amber-300">Ditutup</span>
                    @else
                        <span class="rounded-full bg-green-50 px-3 py-1 text-xs font-medium text-green-700 dark:bg-green-500/10 dark:text-green-300">Terbuka</span>
                    @endif
                    <a href="{{ route('my-classes.discussions.index', $courseOffering) }}" class="text-sm font-medium text-brand-600 hover:underline dark:text-brand-400">Daftar topik</a>
                    <a href="{{ $backRoute }}" class="text-sm font-medium text-brand-600 hover:underline dark:text-brand-400">Kembali ke kelas</a>
                </div>
            </div>

            <div class="mt-4 whitespace-normal break-words text-sm text-gray-700 dark:text-gray-300">{!! nl2br(e($thread->content)) !!}</div>

            <div class="mt-5 flex flex-wrap items-center gap-3 border-t border-gray-200 pt-4 dark:border-gray-800">
                @can('close', $thread)
                    <form method="POST" action="{{ route('my-classes.discussions.close', [$courseOffering, $thread]) }}">
                        @csrf
                        <button class="rounded-lg border border-amber-300 px-3 py-2 text-sm font-medium text-amber-800 dark:border-amber-700 dark:text-amber-300">Tutup topik</button>
                    </form>
                @endcan
                @can('reopen', $thread)
                    <form method="POST" action="{{ route('my-classes.discussions.reopen', [$courseOffering, $thread]) }}">
                        @csrf
                        <button class="rounded-lg border border-green-300 px-3 py-2 text-sm font-medium text-green-800 dark:border-green-700 dark:text-green-300">Buka kembali</button>
                    </form>
                @endcan
                @can('update', $thread)
                    <details class="w-full">
                        <summary class="cursor-pointer text-sm font-medium text-brand-600 dark:text-brand-400">Ubah topik</summary>
                        <form method="POST" action="{{ route('my-classes.discussions.update', [$courseOffering, $thread]) }}" class="mt-3 grid gap-3">
                            @csrf
                            @method('PUT')
                            <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Judul
                                <input name="title" value="{{ $thread->title }}" required minlength="3" maxlength="200" class="{{ $input }}">
                            </label>
                            <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Isi topik
                                <textarea name="content" rows="4" required maxlength="5000" class="{{ $input }}">{{ $thread->content }}</textarea>
                            </label>
                            <button class="w-fit rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white">Simpan perubahan</button>
                        </form>
                    </details>
                @endcan
                @can('delete', $thread)
                    <form method="POST" action="{{ route('my-classes.discussions.destroy', [$courseOffering, $thread]) }}" onsubmit="return confirm('Hapus topik ini beserta seluruh balasannya?')">
                        @csrf
                        @method('DELETE')
                        <button class="text-sm font-medium text-red-600 hover:underline dark:text-red-400">Hapus topik</button>
                    </form>
                @endcan
            </div>
        </section>

        <section class="{{ $card }}">
            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Balasan ({{ $replies->total() }})</h2>

            <div class="mt-4 space-y-3">
                @forelse ($replies as $reply)
                    <article id="balasan-{{ $reply->id }}" class="{{ $reply->parent_reply_id !== null ? 'ms-6 border-s-2 border-gray-200 ps-4 dark:border-gray-700' : '' }}">
                        <div class="rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <p class="text-sm font-semibold text-gray-800 dark:text-white/90">
                                    {{ $reply->author?->name ?? 'Pengguna dihapus' }}
                                </p>
                                <p class="text-xs text-gray-500 dark:text-gray-400">{{ $reply->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB</p>
                            </div>

                            @if ($reply->trashed())
                                <p class="mt-2 text-sm italic text-gray-500 dark:text-gray-400">[balasan dihapus]</p>
                            @else
                                <div class="mt-2 whitespace-normal break-words text-sm text-gray-700 dark:text-gray-300">{!! nl2br(e($reply->content)) !!}</div>

                                <div class="mt-3 flex flex-wrap items-center gap-3">
                                    @if ($canReply && $reply->parent_reply_id === null)
                                        <details>
                                            <summary class="cursor-pointer text-sm font-medium text-brand-600 dark:text-brand-400">Balas balasan ini</summary>
                                            <form method="POST" action="{{ route('my-classes.discussions.replies.store', [$courseOffering, $thread]) }}" class="mt-3 grid gap-2">
                                                @csrf
                                                <input type="hidden" name="parent_reply_id" value="{{ $reply->id }}">
                                                <textarea name="content" rows="3" required maxlength="3000" placeholder="Tulis balasan..." class="{{ $input }}"></textarea>
                                                <button class="w-fit rounded-lg bg-brand-500 px-3 py-2 text-sm font-medium text-white">Kirim balasan</button>
                                            </form>
                                        </details>
                                    @endif

                                    @can('update', $reply)
                                        <details>
                                            <summary class="cursor-pointer text-sm font-medium text-brand-600 dark:text-brand-400">Ubah</summary>
                                            <form method="POST" action="{{ route('my-classes.discussions.replies.update', [$courseOffering, $thread, $reply]) }}" class="mt-3 grid gap-2">
                                                @csrf
                                                @method('PUT')
                                                <textarea name="content" rows="3" required maxlength="3000" class="{{ $input }}">{{ $reply->content }}</textarea>
                                                <button class="w-fit rounded-lg bg-brand-500 px-3 py-2 text-sm font-medium text-white">Simpan</button>
                                            </form>
                                        </details>
                                    @endcan

                                    @can('delete', $reply)
                                        <form method="POST" action="{{ route('my-classes.discussions.replies.destroy', [$courseOffering, $thread, $reply]) }}" onsubmit="return confirm('Hapus balasan ini?')">
                                            @csrf
                                            @method('DELETE')
                                            <button class="text-sm font-medium text-red-600 hover:underline dark:text-red-400">Hapus</button>
                                        </form>
                                    @endcan
                                </div>
                            @endif
                        </div>
                    </article>
                @empty
                    <p class="py-6 text-center text-sm text-gray-500 dark:text-gray-400">Belum ada balasan.</p>
                @endforelse
            </div>

            @if ($replies->hasPages())
                <div class="mt-4">{{ $replies->links() }}</div>
            @endif

            @if ($canReply)
                <form method="POST" action="{{ route('my-classes.discussions.replies.store', [$courseOffering, $thread]) }}" class="mt-6 grid gap-3 border-t border-gray-200 pt-5 dark:border-gray-800">
                    @csrf
                    <h3 class="text-sm font-semibold text-gray-800 dark:text-white/90">Tulis balasan</h3>
                    <textarea name="content" rows="3" required maxlength="3000" placeholder="Tulis balasan untuk topik ini..." class="{{ $input }}"></textarea>
                    <button class="w-fit rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white">Kirim balasan</button>
                </form>
            @elseif (! $thread->isOpen())
                <p class="mt-6 border-t border-gray-200 pt-5 text-sm text-gray-500 dark:border-gray-800 dark:text-gray-400">Topik sudah ditutup sehingga tidak dapat dibalas.</p>
            @endif
        </section>
    </div>
@endsection
