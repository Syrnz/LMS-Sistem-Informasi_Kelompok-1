@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/3';
        $field =
            'dark:bg-dark-900 shadow-theme-xs focus:border-brand-300 focus:ring-brand-500/10 h-10 rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 focus:ring-3 focus:outline-hidden dark:border-gray-700 dark:bg-gray-900 dark:text-white/90';
        $link = 'text-brand-500 hover:text-brand-600 dark:text-brand-400 text-sm font-medium';
    @endphp
    <div>
        <x-common.page-breadcrumb :pageTitle="match ($fixedRole) {
            'mahasiswa' => 'Mahasiswa',
            'dosen' => 'Dosen',
            default => 'Akun Pengguna',
        }" />

        @if (session('status'))
            <div
                class="mb-4 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-700 dark:border-green-500/30 dark:bg-green-500/10 dark:text-green-400">
                {{ session('status') }}
            </div>
        @endif

        @if (session('temporary_password'))
            <div
                class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300">
                <div class="flex flex-wrap items-center gap-2">
                    <span>Kata sandi sementara untuk <strong>{{ session('temporary_for') }}</strong>:</span>
                    <code
                        class="rounded bg-white px-2 py-1 font-mono text-base select-all dark:bg-gray-900">{{ session('temporary_password') }}</code>
                    <button type="button" id="copy-temporary-password"
                        onclick="navigator.clipboard.writeText('{{ session('temporary_password') }}').then(function () { document.getElementById('copy-temporary-password').textContent = 'Tersalin'; })"
                        class="rounded-lg border border-amber-300 px-2 py-1 text-xs font-medium hover:bg-amber-100 dark:border-amber-600/50 dark:hover:bg-amber-500/20">
                        Salin
                    </button>
                </div>
                <p class="mt-2 text-xs">Sandi ini hanya ditampilkan sekali. Serahkan langsung kepada pemilik akun setelah
                    identitasnya diverifikasi; jangan dikirim lewat chat atau pesan.</p>
            </div>
        @endif

        <div class="{{ $card }}">
            <div
                class="flex flex-col gap-4 border-b border-gray-200 p-5 md:flex-row md:items-end md:justify-between dark:border-gray-800">
                <form method="GET" action="{{ url()->current() }}" class="flex flex-wrap items-end gap-3">
                    <input type="search" name="q" value="{{ $filters['q'] ?? '' }}"
                        placeholder="Cari nama, email, NIM, NIDN" class="{{ $field }} w-64" />
                    @unless ($fixedRole)
                        <select name="role" class="{{ $field }}">
                            <option value="">Semua role</option>
                            @foreach ($roles as $role)
                                <option value="{{ $role->value }}" @selected(($filters['role'] ?? null) === $role->value)>{{ $role->label() }}</option>
                            @endforeach
                        </select>
                    @endunless
                    <select name="study_program_id" class="{{ $field }}">
                        <option value="">Semua prodi</option>
                        @foreach ($programs as $program)
                            <option value="{{ $program->id }}" @selected(($filters['study_program_id'] ?? null) === $program->id)>{{ $program->code }}</option>
                        @endforeach
                    </select>
                    <select name="is_active" class="{{ $field }}">
                        <option value="">Semua status</option>
                        <option value="1" @selected(($filters['is_active'] ?? null) === '1' || ($filters['is_active'] ?? null) === true)>Aktif</option>
                        <option value="0" @selected(($filters['is_active'] ?? null) === '0' || ($filters['is_active'] ?? null) === false)>Nonaktif</option>
                    </select>
                    <select name="trashed" class="{{ $field }}">
                        <option value="">Akun berjalan</option>
                        <option value="only" @selected(($filters['trashed'] ?? null) === 'only')>Terhapus</option>
                    </select>
                    <button
                        class="bg-gray-800 hover:bg-gray-700 h-10 rounded-lg px-4 text-sm font-medium text-white dark:bg-white/10">Terapkan</button>
                </form>
                @can('create', App\Models\User::class)
                    <div class="flex shrink-0 items-center gap-2">
                        <a href="{{ route('admin.users.import', $fixedRole ? ['type' => $fixedRole] : []) }}"
                            class="shadow-theme-xs inline-flex h-10 items-center rounded-lg border border-gray-300 px-4 text-sm font-medium whitespace-nowrap text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-white/5">
                            Impor CSV
                        </a>
                        <a href="{{ route('admin.users.create') }}"
                            class="bg-brand-500 shadow-theme-xs hover:bg-brand-600 inline-flex h-10 items-center rounded-lg px-4 text-sm font-medium whitespace-nowrap text-white transition">
                            + Tambah pengguna
                        </a>
                    </div>
                @endcan
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead
                        class="border-b border-gray-200 text-xs text-gray-500 uppercase dark:border-gray-800 dark:text-gray-400">
                        <tr>
                            <th class="px-5 py-3 font-medium">Nama</th>
                            <th class="px-5 py-3 font-medium">Role</th>
                            <th class="px-5 py-3 font-medium">NIM/NIDN</th>
                            <th class="px-5 py-3 font-medium">Prodi</th>
                            <th class="px-5 py-3 font-medium">Status</th>
                            <th class="px-5 py-3 text-right font-medium">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @forelse ($users as $u)
                            @php $profile = $u->student ?? $u->lecturer; @endphp
                            <tr>
                                <td class="px-5 py-3">
                                    <div class="font-medium text-gray-800 dark:text-white/90">{{ $u->name }}</div>
                                    <div class="text-xs text-gray-500 dark:text-gray-400">{{ $u->email }}</div>
                                </td>
                                <td class="px-5 py-3">
                                    @foreach ($u->getRoleNames() as $roleName)
                                        <span
                                            class="mr-1 inline-block rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-700 dark:bg-white/10 dark:text-gray-300">{{ \App\Enums\RoleName::tryFrom($roleName)?->label() ?? $roleName }}</span>
                                    @endforeach
                                </td>
                                <td class="px-5 py-3 text-gray-700 dark:text-gray-300">
                                    {{ $u->student?->nim ?? ($u->lecturer?->nidn ?? '—') }}</td>
                                <td class="px-5 py-3 text-gray-700 dark:text-gray-300">
                                    {{ $profile?->studyProgram?->code ?? '—' }}</td>
                                <td class="px-5 py-3">
                                    @if ($u->trashed())
                                        <span
                                            class="rounded-full bg-red-50 px-2 py-0.5 text-xs text-red-600 dark:bg-red-500/10 dark:text-red-400">Terhapus</span>
                                    @elseif ($u->is_active)
                                        <span
                                            class="rounded-full bg-green-50 px-2 py-0.5 text-xs text-green-700 dark:bg-green-500/10 dark:text-green-400">Aktif</span>
                                    @else
                                        <span
                                            class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600 dark:bg-white/10 dark:text-gray-400">Nonaktif</span>
                                    @endif
                                    @if ($u->must_change_password)
                                        <span
                                            class="ml-1 rounded-full bg-amber-50 px-2 py-0.5 text-xs text-amber-700 dark:bg-amber-500/10 dark:text-amber-400">Belum
                                            ganti sandi</span>
                                    @endif
                                </td>
                                <td class="px-5 py-3">
                                    <div class="flex items-center justify-end gap-4">
                                        @if ($u->trashed())
                                            @can('restore', $u)
                                                <form method="POST" action="{{ route('admin.users.restore', $u) }}">@csrf
                                                    <button class="{{ $link }}">Pulihkan</button>
                                                </form>
                                            @endcan
                                        @else
                                            @can('update', $u)
                                                <a href="{{ route('admin.users.edit', $u) }}"
                                                    class="{{ $link }}">Ubah</a>
                                            @endcan
                                            @can('resetPassword', $u)
                                                <form method="POST" action="{{ route('admin.users.reset-password', $u) }}"
                                                    onsubmit="return confirm('Reset kata sandi {{ e($u->name) }}? Sesi aktifnya akan diputus.')">
                                                    @csrf
                                                    <button class="{{ $link }}">Reset sandi</button>
                                                </form>
                                            @endcan
                                            @can('delete', $u)
                                                <form method="POST" action="{{ route('admin.users.destroy', $u) }}"
                                                    onsubmit="return confirm('Hapus akun {{ e($u->name) }}?')">@csrf
                                                    @method('DELETE')
                                                    <button
                                                        class="text-sm font-medium text-red-600 hover:text-red-700 dark:text-red-400">Hapus</button>
                                                </form>
                                            @endcan
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-5 py-10 text-center text-gray-500 dark:text-gray-400">Tidak ada
                                    pengguna yang cocok.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div
                class="flex items-center justify-between border-t border-gray-200 px-5 py-4 text-sm text-gray-500 dark:border-gray-800 dark:text-gray-400">
                <span>{{ $users->total() }} pengguna · halaman {{ $users->currentPage() }} dari
                    {{ $users->lastPage() }}</span>
                <div class="flex gap-2">
                    @if ($users->previousPageUrl())
                        <a href="{{ $users->previousPageUrl() }}"
                            class="rounded-lg border border-gray-300 px-3 py-1.5 hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-white/5">‹
                            Sebelumnya</a>
                    @endif
                    @if ($users->nextPageUrl())
                        <a href="{{ $users->nextPageUrl() }}"
                            class="rounded-lg border border-gray-300 px-3 py-1.5 hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-white/5">Berikutnya
                            ›</a>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
