@extends('layouts.app')

@section('content')
    <div>
        <x-common.page-breadcrumb pageTitle="Dashboard" />

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-4 md:gap-6">
            @foreach ([
                ['label' => 'Kelas Aktif', 'value' => '—'],
                ['label' => 'Tugas Menunggu', 'value' => '—'],
                ['label' => 'Kuis Aktif', 'value' => '—'],
                ['label' => 'Pengumuman Baru', 'value' => '—'],
            ] as $card)
                <div class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3 md:p-6">
                    <span class="text-sm text-gray-500 dark:text-gray-400">{{ $card['label'] }}</span>
                    <h4 class="mt-2 text-title-sm font-bold text-gray-800 dark:text-white/90">{{ $card['value'] }}</h4>
                </div>
            @endforeach
        </div>

        <div class="mt-6 rounded-2xl border border-gray-200 bg-white p-6 dark:border-gray-800 dark:bg-white/3">
            <p class="text-sm text-gray-500 dark:text-gray-400">
                Halo, {{ auth()->user()->name ?? 'Pengguna' }}. Ini halaman contoh untuk memastikan layout dashboard bekerja.
                Ganti isinya dengan komponen dashboard per role.
            </p>
        </div>
    </div>
@endsection
