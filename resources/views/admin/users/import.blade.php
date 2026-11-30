@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/3';
        $field = 'dark:bg-dark-900 shadow-theme-xs focus:border-brand-300 focus:ring-brand-500/10 h-11 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 focus:ring-3 focus:outline-hidden dark:border-gray-700 dark:bg-gray-900 dark:text-white/90';
        $link = 'text-brand-500 hover:text-brand-600 dark:text-brand-400 font-medium';
    @endphp
    <div>
        <x-common.page-breadcrumb pageTitle="Impor Pengguna" />

        <div class="grid gap-6 lg:grid-cols-5">
            <div class="{{ $card }} p-6 lg:col-span-3">
                <h3 class="mb-1 text-base font-semibold text-gray-800 dark:text-white/90">Unggah file CSV</h3>
                <p class="mb-5 text-sm text-gray-500 dark:text-gray-400">
                    Akun dibuat dengan kata sandi sementara acak. Setelah impor, unduh daftar kata sandinya
                    (hanya bisa satu kali) dan bagikan ke masing-masing pengguna.
                </p>

                <form method="POST" action="{{ route('admin.users.import.store') }}" enctype="multipart/form-data" class="space-y-5">
                    @csrf

                    <div>
                        <label for="type" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-400">Jenis akun</label>
                        <select id="type" name="type" class="{{ $field }}">
                            <option value="mahasiswa" @selected(old('type', $type) === 'mahasiswa')>Mahasiswa</option>
                            <option value="dosen" @selected(old('type', $type) === 'dosen')>Dosen</option>
                        </select>
                        @error('type')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="file" class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-400">File CSV</label>
                        <input id="file" type="file" name="file" accept=".csv,.txt,text/csv"
                            class="{{ $field }} file:mr-3 file:border-0 file:bg-transparent file:py-2.5 file:text-sm file:font-medium dark:file:text-gray-300" />
                        @error('file')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Maksimal {{ $maxRows }} baris dan {{ $maxKb }} KB per unggahan.</p>
                    </div>

                    <div class="flex items-center gap-3">
                        <button class="bg-brand-500 hover:bg-brand-600 shadow-theme-xs h-11 rounded-lg px-5 text-sm font-medium text-white transition">Impor sekarang</button>
                        <a href="{{ route('admin.users.index') }}" class="text-sm text-gray-500 hover:text-gray-700 dark:text-gray-400">Batal</a>
                    </div>
                </form>
            </div>

            <div class="{{ $card }} p-6 text-sm text-gray-600 lg:col-span-2 dark:text-gray-400">
                <h3 class="mb-3 text-base font-semibold text-gray-800 dark:text-white/90">Format file</h3>

                <p class="mb-2">Unduh template, isi di Excel, lalu simpan sebagai <strong>CSV UTF-8</strong>.</p>
                <p class="mb-4 flex gap-4">
                    <a href="{{ route('admin.users.import.template', 'mahasiswa') }}" class="{{ $link }}">Template mahasiswa</a>
                    <a href="{{ route('admin.users.import.template', 'dosen') }}" class="{{ $link }}">Template dosen</a>
                </p>

                <dl class="space-y-3">
                    <div>
                        <dt class="font-medium text-gray-800 dark:text-white/90">Mahasiswa</dt>
                        <dd><code class="text-xs">nim ; nama ; email ; kode_prodi ; tahun_masuk ; telepon</code></dd>
                    </div>
                    <div>
                        <dt class="font-medium text-gray-800 dark:text-white/90">Dosen</dt>
                        <dd><code class="text-xs">nidn ; nama ; email ; kode_prodi ; jabatan_akademik ; telepon</code></dd>
                    </div>
                </dl>

                <ul class="mt-4 list-disc space-y-1.5 pl-5">
                    <li>Kolom <code>telepon</code> dan <code>jabatan_akademik</code> boleh kosong; kolom lain wajib.</li>
                    <li>Email harus email kampus. <code>kode_prodi</code> adalah kode prodi, misalnya <code>SI</code>.</li>
                    <li>Format kolom NIM/NIDN sebagai <strong>Teks</strong> di Excel agar angka 0 di depan tidak hilang.</li>
                    <li>Baris yang bermasalah dilewati dan dilaporkan; baris lain tetap dibuat.</li>
                    <li>Pemisah kolom <code>;</code> atau <code>,</code> dikenali otomatis.</li>
                </ul>
            </div>
        </div>
    </div>
@endsection
