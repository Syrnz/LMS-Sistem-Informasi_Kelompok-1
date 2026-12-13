@php
    $showLogin = $showLogin ?? false;
    $actionLabel = $actionLabel ?? 'Kembali ke Beranda';
@endphp
<div class="relative z-1 flex min-h-screen flex-col items-center justify-center overflow-hidden bg-gray-50 p-6 dark:bg-gray-900">
    <x-common.common-grid-shape />
    <div class="relative mx-auto w-full max-w-lg text-center">
        <p class="text-6xl font-bold tracking-tight text-brand-500">{{ $code }}</p>
        <h1 class="mt-4 text-2xl font-semibold text-gray-800 dark:text-white/90">{{ $title }}</h1>
        <p class="mt-3 text-base text-gray-600 dark:text-gray-400">{{ $message }}</p>

        <div class="mt-8 flex flex-wrap items-center justify-center gap-3">
            @if ($showLogin)
                <a href="{{ route('login') }}" class="inline-flex items-center rounded-lg bg-brand-500 px-4 py-2.5 text-sm font-medium text-white hover:bg-brand-600">
                    Masuk kembali
                </a>
            @endif

            <a href="/" class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-white/5 dark:text-gray-300 dark:hover:bg-white/10">
                {{ $actionLabel }}
            </a>
        </div>
    </div>

    <p class="absolute start-1/2 bottom-6 -translate-x-1/2 text-center text-sm text-gray-500 rtl:translate-x-1/2 dark:text-gray-400">&copy; {{ date('Y') }} - {{ config('app.name') }}</p>
</div>
