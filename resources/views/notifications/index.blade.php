@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
    @endphp
    <div class="space-y-6">
        <x-common.page-breadcrumb :pageTitle="$title" />
        @include('admin.academic._flash')

        <section class="{{ $card }}">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">Notifikasi</h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $unreadCount }} belum dibaca &middot; {{ $notifications->total() }} total</p>
                </div>
                @if ($unreadCount > 0)
                    <form method="POST" action="{{ route('notifications.read-all') }}">
                        @csrf
                        <button class="rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300">Tandai semua dibaca</button>
                    </form>
                @endif
            </div>

            <div class="mt-5 divide-y divide-gray-100 dark:divide-gray-800">
                @forelse ($notifications as $notification)
                    @php $data = $notification->data; @endphp
                    <article class="flex flex-wrap items-start justify-between gap-3 py-4">
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold text-gray-800 dark:text-white/90">
                                {{ $data['title'] ?? 'Notifikasi' }}
                                @if ($notification->read_at === null)
                                    <span class="ms-2 inline-block size-2 rounded-full bg-orange-400 align-middle" aria-label="Belum dibaca"></span>
                                @endif
                            </p>
                            @if (! empty($data['message']))
                                <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ $data['message'] }}</p>
                            @endif
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                {{ $notification->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB
                            </p>
                        </div>
                        <form method="POST" action="{{ route('notifications.open', $notification->id) }}">
                            @csrf
                            <button class="rounded-lg bg-brand-500 px-3 py-2 text-sm font-medium text-white">Buka</button>
                        </form>
                    </article>
                @empty
                    <p class="py-8 text-center text-sm text-gray-500 dark:text-gray-400">Belum ada notifikasi.</p>
                @endforelse
            </div>

            @if ($notifications->hasPages())
                <div class="mt-4">{{ $notifications->links() }}</div>
            @endif
        </section>
    </div>
@endsection
