@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
        $dash = fn ($value): string => filled($value) ? (string) $value : '-';
        $initial = mb_strtoupper(mb_substr($user->name, 0, 1));
        $statusLabels = ['active' => 'Aktif', 'inactive' => 'Tidak aktif', 'graduated' => 'Lulus', 'dropped' => 'Keluar'];
        $fields = [];

        if ($student) {
            $fields = [
                'NIM' => $student->nim,
                'Nama lengkap' => $student->full_name,
                'Program studi' => $student->studyProgram?->name,
                'Tahun masuk' => $student->entry_year,
                'Status mahasiswa' => $statusLabels[$student->status] ?? $student->status,
                'Telepon' => $student->phone,
            ];
        } elseif ($lecturer) {
            $fields = [
                'NIDN' => $lecturer->nidn,
                'Nama lengkap' => $lecturer->full_name,
                'Program studi' => $lecturer->studyProgram?->name,
                'Jabatan akademik' => $lecturer->academic_rank,
                'Status' => $statusLabels[$lecturer->status] ?? $lecturer->status,
                'Telepon' => $lecturer->phone,
            ];
        }
    @endphp
    <div class="space-y-6">
        <x-common.page-breadcrumb :pageTitle="$title" />

        <section class="{{ $card }}">
            <div class="flex flex-col gap-5 sm:flex-row sm:items-center">
                <span class="flex size-16 shrink-0 items-center justify-center rounded-full bg-brand-50 text-2xl font-semibold text-brand-600 dark:bg-brand-500/10 dark:text-brand-400">{{ $initial }}</span>
                <div class="min-w-0">
                    <h2 class="truncate text-xl font-semibold text-gray-800 dark:text-white/90">{{ $user->name }}</h2>
                    <p class="truncate text-sm text-gray-500 dark:text-gray-400">{{ $user->email }}</p>
                    <div class="mt-2 flex flex-wrap gap-2">
                        @foreach ($roleLabels as $label)
                            <span class="rounded-full bg-brand-50 px-2.5 py-1 text-xs font-medium text-brand-600 dark:bg-brand-500/10 dark:text-brand-400">{{ $label }}</span>
                        @endforeach
                        <span @class([
                            'rounded-full px-2.5 py-1 text-xs font-medium',
                            'bg-green-50 text-green-700 dark:bg-green-500/10 dark:text-green-400' => $user->is_active,
                            'bg-red-50 text-red-700 dark:bg-red-500/10 dark:text-red-400' => ! $user->is_active,
                        ])>{{ $user->is_active ? 'Akun aktif' : 'Akun nonaktif' }}</span>
                    </div>
                </div>
            </div>
            <dl class="mt-5 grid gap-4 border-t border-gray-200 pt-5 text-sm sm:grid-cols-2 dark:border-gray-800">
                <div>
                    <dt class="text-gray-500 dark:text-gray-400">Akun dibuat</dt>
                    <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">
                        {{ $user->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') ?? '-' }} WIB
                    </dd>
                </div>
                @if ($activeClassCount !== null)
                    <div>
                        <dt class="text-gray-500 dark:text-gray-400">{{ $student ? 'Kelas aktif yang diikuti' : 'Kelas aktif yang diampu' }}</dt>
                        <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ $activeClassCount }}</dd>
                    </div>
                @endif
            </dl>
        </section>

        @if ($fields !== [])
            <section class="{{ $card }}">
                <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">{{ $student ? 'Data Mahasiswa' : 'Data Dosen' }}</h3>
                <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2">
                    @foreach ($fields as $label => $value)
                        <div>
                            <dt class="text-gray-500 dark:text-gray-400">{{ $label }}</dt>
                            <dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ $dash($value) }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>
        @endif

        @if ($user->hasAnyRole(['admin_prodi', 'kaprodi']))
            <section class="{{ $card }}">
                <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Program Studi yang Dikelola</h3>
                <ul class="mt-4 space-y-2 text-sm text-gray-700 dark:text-gray-300">
                    @forelse ($managedPrograms as $program)
                        <li>{{ $program->name }} <span class="text-gray-500 dark:text-gray-400">({{ $program->code }})</span></li>
                    @empty
                        <li class="text-gray-500 dark:text-gray-400">Belum ada program studi dalam cakupan Anda.</li>
                    @endforelse
                </ul>
            </section>
        @endif

        <section class="{{ $card }}">
            <p class="text-sm text-gray-600 dark:text-gray-400">Data akademik diubah oleh Admin Prodi. Hubungi Admin Prodi bila ada data yang tidak sesuai.</p>
            <a href="{{ route('password.change') }}" class="mt-4 inline-flex rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white hover:bg-brand-600">Ganti kata sandi</a>
        </section>
    </div>
@endsection
