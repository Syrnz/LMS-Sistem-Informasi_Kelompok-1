@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
        $field = 'h-10 rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90';
    @endphp
    <div class="space-y-6">
        <x-common.page-breadcrumb :pageTitle="$title" />
        @include('admin.academic._flash')

        <section class="{{ $card }}">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h2 class="text-lg font-semibold text-gray-800 dark:text-white/90">{{ $item->course->code }} — {{ $item->course->name }} ({{ $item->class_code }})</h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $item->course->studyProgram->code }} · {{ $item->semester->name }} {{ $item->semester->academicYear?->name }}</p>
                </div>
                <a href="{{ route('admin.course-offerings.edit', $item) }}" class="text-sm font-medium text-brand-500 hover:text-brand-600">Ubah kelas</a>
            </div>
            <dl class="mt-5 grid grid-cols-2 gap-4 text-sm md:grid-cols-4">
                <div><dt class="text-gray-500 dark:text-gray-400">Kapasitas</dt><dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ $item->capacity }}</dd></div>
                <div><dt class="text-gray-500 dark:text-gray-400">Mode</dt><dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ ucfirst($item->delivery_mode) }}</dd></div>
                <div><dt class="text-gray-500 dark:text-gray-400">Status</dt><dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ ucfirst($item->status) }}</dd></div>
                <div><dt class="text-gray-500 dark:text-gray-400">SKS</dt><dd class="mt-1 font-medium text-gray-800 dark:text-white/90">{{ $item->course->credits }}</dd></div>
            </dl>
        </section>

        <section class="{{ $card }}">
            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Tim dosen pengampu</h2>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-gray-200 text-xs text-gray-500 uppercase dark:border-gray-800 dark:text-gray-400">
                        <tr><th class="px-3 py-3 font-medium">Dosen</th><th class="px-3 py-3 font-medium">NIDN</th><th class="px-3 py-3 font-medium">Peran</th><th class="px-3 py-3 text-right font-medium">Aksi</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @forelse ($item->offeringLecturers as $assignment)
                            <tr>
                                <td class="px-3 py-3 text-gray-800 dark:text-white/90">{{ $assignment->lecturer->full_name }}</td>
                                <td class="px-3 py-3 text-gray-700 dark:text-gray-300">{{ $assignment->lecturer->nidn }}</td>
                                <td class="px-3 py-3">
                                    <form method="POST" action="{{ route('admin.course-offerings.lecturers.update', [$item, $assignment]) }}" class="flex items-center gap-2">
                                        @csrf @method('PUT')
                                        <select name="teaching_role" class="{{ $field }}">
                                            @foreach (['coordinator' => 'Koordinator', 'lecturer' => 'Dosen', 'assistant' => 'Asisten'] as $value => $label)
                                                <option value="{{ $value }}" @selected($assignment->teaching_role === $value)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                        <button class="text-sm font-medium text-brand-500 hover:text-brand-600">Simpan</button>
                                    </form>
                                </td>
                                <td class="px-3 py-3 text-right">
                                    <form method="POST" action="{{ route('admin.course-offerings.lecturers.destroy', [$item, $assignment]) }}" onsubmit="return confirm('Hapus dosen ini dari kelas?')">
                                        @csrf @method('DELETE')
                                        <button class="text-sm font-medium text-red-600 hover:text-red-700 dark:text-red-400">Hapus</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">Belum ada dosen pengampu.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <form method="POST" action="{{ route('admin.course-offerings.lecturers.store', $item) }}" class="mt-6 grid grid-cols-1 items-end gap-4 border-t border-gray-200 pt-5 md:grid-cols-3 dark:border-gray-800">
                @csrf
                <x-form.select label="Dosen aktif" name="lecturer_id" :required="true">
                    <option value="">Pilih dosen</option>
                    @foreach ($lecturers as $lecturer)
                        <option value="{{ $lecturer->id }}">{{ $lecturer->nidn }} — {{ $lecturer->full_name }}</option>
                    @endforeach
                </x-form.select>
                <x-form.select label="Peran pengampu" name="teaching_role" :required="true">
                    <option value="lecturer">Dosen</option>
                    <option value="coordinator">Koordinator</option>
                    <option value="assistant">Asisten</option>
                </x-form.select>
                <button class="h-10 rounded-lg bg-brand-500 px-4 text-sm font-medium text-white transition hover:bg-brand-600">Tambahkan dosen</button>
            </form>
        </section>

        <a href="{{ route('admin.course-offerings.index') }}" class="inline-flex text-sm text-gray-500 hover:text-gray-700 dark:text-gray-400">Kembali ke daftar kelas</a>
    </div>
@endsection
