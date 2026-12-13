<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title ?? 'LMS Prodi Sistem Informasi' }}</title>
    @vite(['resources/css/landing.css', 'resources/js/landing.js'])
</head>
<body class="bg-gray-50 text-gray-800 antialiased">
    <header class="sticky top-0 z-40 flex w-full flex-wrap border-b border-gray-200 bg-white py-3 text-sm sm:flex-nowrap sm:justify-start">
        <nav class="mx-auto flex w-full max-w-7xl basis-full flex-wrap items-center justify-between px-4 sm:px-6 lg:px-8">
            <a class="flex items-center gap-x-2 text-lg font-semibold text-gray-900 focus:outline-hidden" href="#beranda">
                <span class="inline-flex size-8 items-center justify-center rounded-lg bg-blue-600 text-sm font-bold text-white">SI</span>
                <span>LMS Sistem Informasi</span>
            </a>

            <div class="flex items-center gap-x-3">
                <div class="mr-3 hidden items-center gap-x-6 sm:flex">
                    <a class="font-medium text-gray-600 hover:text-blue-600" href="#event-seminar">Seminar &amp; Event</a>
                    <a class="font-medium text-gray-600 hover:text-blue-600" href="#pengumuman">Pengumuman</a>
                </div>

                @auth
                    <a href="{{ route('dashboard') }}" class="inline-flex items-center rounded-lg bg-blue-600 px-3.5 py-2 text-sm font-medium text-white hover:bg-blue-700">
                        Dashboard
                    </a>
                @else
                    <a href="{{ route('login') }}" class="inline-flex items-center rounded-lg bg-blue-600 px-3.5 py-2 text-sm font-medium text-white hover:bg-blue-700">
                        Login
                    </a>
                @endauth
            </div>
        </nav>
    </header>

    <main id="beranda">
        <section id="hero" class="mx-auto max-w-7xl px-4 pb-8 pt-10 sm:px-6 lg:px-8">
            <div class="rounded-2xl border border-gray-200 bg-white p-6 shadow-2xs sm:p-10">
                <span class="inline-flex items-center rounded-full bg-blue-50 px-3 py-1 text-xs font-medium text-blue-700">
                    Program Studi Sistem Informasi
                </span>
                <h1 class="mt-4 text-3xl font-bold tracking-tight text-gray-900 sm:text-4xl">
                    Informasi Seminar, Event &amp; Pengumuman Prodi Sistem Informasi
                </h1>
                <p class="mt-3 max-w-2xl text-base text-gray-600">
                    Akses jadwal seminar, workshop, kegiatan prodi, dan pengumuman resmi. Silakan login untuk masuk ke dashboard pembelajaran.
                </p>
                <div class="mt-6 flex flex-wrap gap-3">
                    <a href="#event-seminar" class="inline-flex items-center rounded-lg border border-gray-200 bg-white px-4 py-2.5 text-sm font-medium text-gray-800 hover:bg-gray-50">
                        Lihat Seminar &amp; Event
                    </a>
                    @guest
                        <a href="{{ route('login') }}" class="inline-flex items-center rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-medium text-white hover:bg-blue-700">
                            Login ke Dashboard
                        </a>
                    @endguest
                </div>
            </div>
        </section>

        <section id="event-seminar" class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
            <div class="mb-6">
                <h2 class="text-2xl font-bold text-gray-900">Seminar &amp; Event Prodi</h2>
                <p class="mt-1 text-sm text-gray-600">Agenda seminar, workshop, dan kegiatan Program Studi Sistem Informasi.</p>
            </div>

            @if ($events->isNotEmpty())
                <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($events as $event)
                        @php($posterUrl = $event->publicPosterUrl())
                        <article class="flex flex-col rounded-xl border border-gray-200 bg-white p-5 shadow-2xs">
                            @if ($posterUrl)
                                <a href="{{ $posterUrl }}" target="_blank" rel="noopener noreferrer" class="mb-4 block overflow-hidden rounded-lg">
                                    <img src="{{ $posterUrl }}" alt="{{ $event->title }}" loading="lazy" onerror="this.style.display='none'" class="aspect-video w-full object-cover">
                                </a>
                            @endif
                            <div class="flex items-center justify-between gap-2 text-xs">
                                <span class="rounded-md bg-blue-50 px-2.5 py-1 font-medium uppercase text-blue-700">
                                    {{ $event->eventTypeLabel() }}
                                </span>
                                <span class="text-right text-gray-500">
                                    {{ $event->start_at->setTimezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y') }}
                                </span>
                            </div>
                            <h3 class="mt-3 text-lg font-semibold text-gray-900">{{ $event->title }}</h3>
                            <p class="mt-2 line-clamp-3 text-sm text-gray-600">{{ $event->description }}</p>
                            <div class="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-gray-100 pt-3 text-xs text-gray-500">
                                <span>
                                    {{ $event->start_at->setTimezone('Asia/Jakarta')->locale('id')->translatedFormat('H:i') }}–{{ $event->end_at->setTimezone('Asia/Jakarta')->locale('id')->translatedFormat('H:i') }}
                                    · {{ $event->location ?? 'Lokasi menyusul' }}
                                </span>
                                @if ($event->online_url)
                                    <a href="{{ $event->online_url }}" target="_blank" rel="noopener noreferrer" class="font-medium text-blue-700 hover:text-blue-800">
                                        Tautan daring
                                    </a>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>
            @else
                <div class="rounded-xl border border-dashed border-gray-300 bg-white p-8 text-center text-sm text-gray-500">
                    Belum ada seminar atau event prodi yang dipublikasikan.
                </div>
            @endif
        </section>

        <section id="pengumuman" class="mx-auto max-w-7xl px-4 pb-16 pt-6 sm:px-6 lg:px-8">
            <div class="mb-6">
                <h2 class="text-2xl font-bold text-gray-900">Pengumuman Prodi</h2>
                <p class="mt-1 text-sm text-gray-600">Informasi terbaru lingkup Program Studi Sistem Informasi.</p>
            </div>

            @if ($announcements->isNotEmpty())
                <div class="space-y-4">
                    @foreach ($announcements as $item)
                        @php($coverUrl = $item->publicCoverUrl())
                        <article class="rounded-xl border border-gray-200 bg-white p-5 shadow-2xs">
                            @if ($coverUrl)
                                <a href="{{ $coverUrl }}" target="_blank" rel="noopener noreferrer" class="mb-4 block overflow-hidden rounded-lg">
                                    <img src="{{ $coverUrl }}" alt="{{ $item->title }}" loading="lazy" onerror="this.style.display='none'" class="aspect-video w-full object-cover">
                                </a>
                            @endif
                            <div class="flex items-center justify-between gap-2 text-xs text-gray-500">
                                <span class="rounded-full bg-blue-50 px-2.5 py-1 font-medium text-blue-700">
                                    {{ $item->category?->name ?? 'Pengumuman Prodi' }}
                                </span>
                                <span>{{ $item->published_at?->setTimezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y') }}</span>
                            </div>
                            <h3 class="mt-3 text-base font-semibold text-gray-900">{{ $item->title }}</h3>
                            <p class="mt-1.5 text-sm text-gray-600">{{ \Illuminate\Support\Str::limit(strip_tags($item->content), 220) }}</p>
                            <details class="mt-3 text-sm text-blue-700">
                                <summary class="w-fit cursor-pointer font-medium">Baca selengkapnya</summary>
                                <p class="mt-2 whitespace-pre-line text-gray-600">{{ $item->content }}</p>
                            </details>
                        </article>
                    @endforeach
                </div>
            @else
                <div class="rounded-xl border border-dashed border-gray-300 bg-white p-8 text-center text-sm text-gray-500">
                    Belum ada pengumuman prodi yang dipublikasikan.
                </div>
            @endif
        </section>
    </main>
</body>
</html>
