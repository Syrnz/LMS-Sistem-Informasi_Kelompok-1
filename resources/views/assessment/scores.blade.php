@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
        $input = 'h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 py-2 text-sm text-gray-800 focus:border-brand-300 focus:ring-3 focus:ring-brand-500/10 focus:outline-hidden dark:border-gray-700 dark:bg-gray-900 dark:text-white/90';
        $fmt = fn ($value) => number_format((float) $value, 2, ',', '.');
        $editable = $canManage && $sheet['is_manual'] && ! $sheet['is_locked'];
    @endphp
    <div class="space-y-6">
        <x-common.page-breadcrumb :pageTitle="$title" />
        @include('admin.academic._flash')

        <section class="{{ $card }}">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p class="text-sm font-medium text-brand-500">{{ $item->course->code }} · Kelas {{ $item->class_code }}</p>
                    <h1 class="mt-1 text-xl font-semibold text-gray-800 dark:text-white/90">Nilai: {{ $sheet['item']['name'] }}</h1>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Bobot {{ $fmt($sheet['item']['weight']) }}% · Nilai maksimum {{ $fmt($sheet['item']['max_score']) }}</p>
                </div>
                <a href="{{ route('my-classes.gradebook.show', $item) }}" class="rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300">Kembali ke buku nilai</a>
            </div>

            @if (! $sheet['is_manual'])
                <div class="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300">
                    Nilai komponen ini diambil otomatis dari tugas atau kuis dan tidak dapat diisi manual.
                </div>
            @elseif ($sheet['is_locked'])
                <div class="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300">
                    Nilai akhir kelas ini sudah dipublikasikan, sehingga nilai tidak dapat diubah.
                </div>
            @elseif (! $canManage)
                <div class="mt-4 rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-600 dark:border-gray-800 dark:bg-white/5 dark:text-gray-400">
                    Anda dapat melihat nilai, tetapi tidak dapat mengubahnya.
                </div>
            @endif
        </section>

        <section class="{{ $card }}">
            @if (count($sheet['rows']) === 0)
                <p class="rounded-lg bg-gray-50 px-4 py-6 text-center text-sm text-gray-500 dark:bg-white/5 dark:text-gray-400">Belum ada peserta aktif di kelas ini.</p>
            @else
                <form method="POST" action="{{ route('my-classes.assessment-items.scores.update', [$item, $sheet['item']['id']]) }}">
                    @csrf
                    @method('PUT')
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[560px] text-left text-sm">
                            <thead class="border-b border-gray-200 text-xs text-gray-500 uppercase dark:border-gray-800 dark:text-gray-400">
                                <tr>
                                    <th class="px-3 py-3 font-medium">Mahasiswa</th>
                                    <th class="w-40 px-3 py-3 font-medium">Nilai (0–{{ $fmt($sheet['item']['max_score']) }})</th>
                                    <th class="px-3 py-3 font-medium">Catatan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                @foreach ($sheet['rows'] as $index => $row)
                                    <tr>
                                        <td class="px-3 py-3">
                                            <div class="font-medium text-gray-800 dark:text-white/90">{{ $row['full_name'] }}</div>
                                            <div class="text-xs text-gray-500 dark:text-gray-400">{{ $row['nim'] }}</div>
                                            <input type="hidden" name="scores[{{ $index }}][student_id]" value="{{ $row['student_id'] }}">
                                        </td>
                                        <td class="px-3 py-3">
                                            <input type="number" step="0.01" min="0" max="{{ $sheet['item']['max_score'] }}"
                                                name="scores[{{ $index }}][score]"
                                                value="{{ old("scores.$index.score", $row['score']) }}"
                                                @disabled(! $editable) class="{{ $input }}">
                                        </td>
                                        <td class="px-3 py-3">
                                            <input type="text" maxlength="1000"
                                                name="scores[{{ $index }}][feedback]"
                                                value="{{ old("scores.$index.feedback", $row['feedback']) }}"
                                                @disabled(! $editable) class="{{ $input }}">
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($editable)
                        <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">Kosongkan kolom nilai untuk menghapus nilai yang sudah tersimpan.</p>
                        <div class="mt-4">
                            <button class="h-11 rounded-lg bg-brand-500 px-5 text-sm font-medium text-white hover:bg-brand-600">Simpan nilai</button>
                        </div>
                    @endif
                </form>
            @endif
        </section>
    </div>
@endsection
