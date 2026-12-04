<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title ?? 'LMS Prodi Sistem Informasi' }}</title>
    @vite(['resources/css/landing.css', 'resources/js/landing.js'])
</head>
<body class="bg-gray-50 text-gray-800 antialiased">
    {{-- Header --}}
    <header class="sticky top-0 z-40 flex flex-wrap sm:justify-start sm:flex-nowrap w-full bg-white border-b border-gray-200 text-sm py-3">
        <nav class="max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 flex flex-wrap basis-full items-center justify-between">
            <a class="flex items-center gap-x-2 text-lg font-semibold text-gray-900 focus:outline-hidden" href="#beranda">
                <span class="inline-flex justify-center items-center size-8 rounded-lg bg-blue-600 text-white text-sm font-bold">SI</span>
                <span>LMS Sistem Informasi</span>
            </a>

            <div class="flex items-center gap-x-3">
                <div class="hidden sm:flex items-center gap-x-6 mr-3">
                    <a class="font-medium text-gray-600 hover:text-blue-600" href="#event-seminar">Seminar &amp; Event</a>
                    <a class="font-medium text-gray-600 hover:text-blue-600" href="#pengumuman">Pengumuman</a>
                </div>

                @auth
                    <a href="{{ route('dashboard') }}" class="py-2 px-3.5 inline-flex items-center text-sm font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700">
                        Dashboard
                    </a>
                @else
                    <a href="{{ route('login') }}"
                        class="py-2 px-3.5 inline-flex items-center text-sm font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700">
                        Login
                    </a>
                @endauth
            </div>
        </nav>
    </header>

    <main id="beranda">
        {{-- Hero Section --}}
        <section id="hero" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-10 pb-8">
            <div class="bg-white border border-gray-200 rounded-2xl p-6 sm:p-10 shadow-2xs">
                <span class="inline-flex items-center py-1 px-3 rounded-full text-xs font-medium bg-blue-50 text-blue-700">
                    Program Studi Sistem Informasi
                </span>
                <h1 class="mt-4 text-3xl sm:text-4xl font-bold text-gray-900 tracking-tight">
                    Informasi Seminar, Event &amp; Pengumuman Prodi Sistem Informasi
                </h1>
                <p class="mt-3 text-base text-gray-600 max-w-2xl">
                    Akses jadwal seminar, workshop, kegiatan prodi, dan pengumuman resmi. Silakan login untuk masuk ke dashboard pembelajaran.
                </p>
                <div class="mt-6 flex flex-wrap gap-3">
                    <a href="#event-seminar" class="py-2.5 px-4 inline-flex items-center text-sm font-medium rounded-lg border border-gray-200 bg-white text-gray-800 hover:bg-gray-50">
                        Lihat Seminar &amp; Event
                    </a>
                    @guest
                        <a href="{{ route('login') }}"
                            class="py-2.5 px-4 inline-flex items-center text-sm font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700">
                            Login ke Dashboard
                        </a>
                    @endguest
                </div>
            </div>
        </section>

        {{-- Seminar & Event Prodi --}}
        <section id="event-seminar" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
            <div class="mb-6">
                <h2 class="text-2xl font-bold text-gray-900">Seminar &amp; Event Prodi</h2>
                <p class="text-sm text-gray-600 mt-1">Agenda seminar, workshop, dan kegiatan Program Studi Sistem Informasi.</p>
            </div>

            @if($events->isNotEmpty())
                <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-6">
                    @foreach($events as $event)
                        <article class="flex flex-col bg-white border border-gray-200 rounded-xl p-5 shadow-2xs">
                            <div class="flex items-center justify-between gap-2 text-xs">
                                <span class="py-1 px-2.5 rounded-md font-medium bg-blue-50 text-blue-700 uppercase">
                                    {{ str_replace('_', ' ', $event->event_type ?? 'event') }}
                                </span>
                                <span class="text-gray-500">
                                    {{ \Illuminate\Support\Carbon::parse($event->start_at)->translatedFormat('d M Y') }}
                                </span>
                            </div>
                            <h3 class="mt-3 text-lg font-semibold text-gray-900">{{ $event->title }}</h3>
                            <p class="mt-2 text-sm text-gray-600 line-clamp-3">{{ $event->description }}</p>
                            <div class="mt-4 pt-3 border-t border-gray-100 text-xs text-gray-500 flex items-center justify-between">
                                <span>{{ $event->location ?? 'Kampus / Online' }}</span>
                                <span class="font-medium text-gray-700">{{ ucfirst($event->status ?? 'published') }}</span>
                            </div>
                        </article>
                    @endforeach
                </div>
            @else
                <div class="bg-white border border-dashed border-gray-300 rounded-xl p-8 text-center text-sm text-gray-500">
                    Belum ada seminar atau event prodi yang dipublikasikan.
                </div>
            @endif
        </section>

        {{-- Pengumuman Prodi --}}
        <section id="pengumuman" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6 pb-16">
            <div class="mb-6">
                <h2 class="text-2xl font-bold text-gray-900">Pengumuman Prodi</h2>
                <p class="text-sm text-gray-600 mt-1">Informasi terbaru lingkup Program Studi Sistem Informasi.</p>
            </div>

            @if($announcements->isNotEmpty())
                <div class="space-y-4">
                    @foreach($announcements as $item)
                        <div class="bg-white border border-gray-200 rounded-xl p-5 shadow-2xs">
                            <div class="flex items-center justify-between gap-2 text-xs text-gray-500">
                                <span class="font-medium text-blue-600">Pengumuman Prodi</span>
                                <span>{{ $item->published_at ? \Illuminate\Support\Carbon::parse($item->published_at)->translatedFormat('d M Y') : '' }}</span>
                            </div>
                            <h3 class="mt-1.5 text-base font-semibold text-gray-900">{{ $item->title }}</h3>
                            <p class="mt-1.5 text-sm text-gray-600">{{ \Illuminate\Support\Str::limit(strip_tags($item->content), 220) }}</p>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="bg-white border border-dashed border-gray-300 rounded-xl p-8 text-center text-sm text-gray-500">
                    Belum ada pengumuman prodi yang dipublikasikan.
                </div>
            @endif
        </section>
    </main>
</body>
</html>
