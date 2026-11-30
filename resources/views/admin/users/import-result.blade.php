@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/3';
        $button = 'shadow-theme-xs inline-flex h-10 items-center rounded-lg px-4 text-sm font-medium transition';
        $failed = $report['failed'] ?? [];
        $label = $report['type'] === 'mahasiswa' ? 'NIM' : 'NIDN';
    @endphp
    <div>
        <x-common.page-breadcrumb pageTitle="Hasil Impor" />

        <div class="mb-6 grid gap-4 sm:grid-cols-3">
            <div class="{{ $card }} p-5">
                <div class="text-sm text-gray-500 dark:text-gray-400">Baris dibaca</div>
                <div class="mt-1 text-2xl font-semibold text-gray-800 dark:text-white/90">{{ $report['total'] }}</div>
            </div>
            <div class="{{ $card }} p-5">
                <div class="text-sm text-gray-500 dark:text-gray-400">Akun dibuat</div>
                <div class="mt-1 text-2xl font-semibold text-green-600 dark:text-green-400">{{ $report['created_count'] }}</div>
            </div>
            <div class="{{ $card }} p-5">
                <div class="text-sm text-gray-500 dark:text-gray-400">Baris gagal</div>
                <div class="mt-1 text-2xl font-semibold {{ count($failed) ? 'text-red-600 dark:text-red-400' : 'text-gray-800 dark:text-white/90' }}">{{ count($failed) }}</div>
            </div>
        </div>

        @if ($report['created_count'] > 0)
            <div class="mb-6 rounded-lg border border-amber-200 bg-amber-50 px-4 py-4 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300">
                @if (! empty($report['credentials']))
                    <p class="mb-3">
                        <strong>Unduh daftar kata sandi sementara sekarang.</strong>
                        Daftar ini hanya bisa diunduh satu kali dan tidak disimpan di server. Setiap pengguna wajib mengganti kata sandinya saat login pertama.
                    </p>
                    <a href="{{ route('admin.users.import.credentials') }}" class="{{ $button }} bg-amber-600 text-white hover:bg-amber-700">Unduh kata sandi (.csv)</a>
                @else
                    Daftar kata sandi sementara sudah diunduh dan dihapus dari sesi. Bila hilang, gunakan "Reset sandi" pada tiap akun.
                @endif
            </div>
        @endif

        @if (count($failed) > 0)
            <div class="{{ $card }}">
                <div class="flex flex-col gap-3 border-b border-gray-200 p-5 sm:flex-row sm:items-center sm:justify-between dark:border-gray-800">
                    <div>
                        <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Baris yang gagal</h3>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Perbaiki di file, lalu unggah ulang hanya baris ini.</p>
                    </div>
                    <a href="{{ route('admin.users.import.failures') }}" class="{{ $button }} border border-gray-300 text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-white/5">Unduh baris gagal (.csv)</a>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-gray-200 text-xs text-gray-500 uppercase dark:border-gray-800 dark:text-gray-400">
                            <tr>
                                <th class="px-5 py-3 font-medium">Baris</th>
                                <th class="px-5 py-3 font-medium">{{ $label }}</th>
                                <th class="px-5 py-3 font-medium">Nama</th>
                                <th class="px-5 py-3 font-medium">Email</th>
                                <th class="px-5 py-3 font-medium">Alasan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($failed as $row)
                                <tr class="align-top">
                                    <td class="px-5 py-3 text-gray-500 dark:text-gray-400">{{ $row['line'] }}</td>
                                    <td class="px-5 py-3 text-gray-700 dark:text-gray-300">{{ $row['values'][strtolower($label)] ?? '' }}</td>
                                    <td class="px-5 py-3 text-gray-700 dark:text-gray-300">{{ $row['values']['nama'] ?? '' }}</td>
                                    <td class="px-5 py-3 text-gray-700 dark:text-gray-300">{{ $row['values']['email'] ?? '' }}</td>
                                    <td class="px-5 py-3 text-red-600 dark:text-red-400">
                                        @foreach ($row['errors'] as $error)
                                            <div>{{ $error }}</div>
                                        @endforeach
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <div class="mt-6 flex gap-3">
            <a href="{{ route('admin.users.import', ['type' => $report['type']]) }}" class="{{ $button }} border border-gray-300 text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-white/5">Impor lagi</a>
            <a href="{{ $report['type'] === 'mahasiswa' ? route('admin.users.students') : route('admin.users.lecturers') }}" class="{{ $button }} bg-brand-500 hover:bg-brand-600 text-white">Lihat daftar {{ $report['type'] }}</a>
        </div>
    </div>
@endsection
