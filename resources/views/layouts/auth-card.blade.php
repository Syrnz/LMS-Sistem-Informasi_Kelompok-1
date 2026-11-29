@extends('layouts.fullscreen-layout')

@section('content')
    <div class="flex min-h-screen items-center justify-center bg-white p-6 dark:bg-gray-900">
        <div class="w-full max-w-md">
            <a href="{{ route('login') }}"
                class="mb-8 inline-flex items-center gap-2 text-sm text-gray-500 transition-colors hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-300">
                <svg class="stroke-current" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20" fill="none">
                    <path d="M12.7083 5L7.5 10.2083L12.7083 15.4167" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
                Kembali ke halaman masuk
            </a>

            <h1 class="text-title-sm sm:text-title-md mb-2 font-semibold text-gray-800 dark:text-white/90">
                @yield('heading')
            </h1>
            <p class="mb-6 text-sm text-gray-500 dark:text-gray-400">
                @yield('subheading')
            </p>

            @if (session('status'))
                <div class="mb-5 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-700 dark:border-green-500/30 dark:bg-green-500/10 dark:text-green-400">
                    {{ session('status') }}
                </div>
            @endif

            @yield('card')
        </div>
    </div>
@endsection
