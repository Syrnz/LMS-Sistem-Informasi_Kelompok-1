@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
        $input = 'w-full rounded-lg border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white';
        $labels = [
            'not_submitted' => 'Belum dikumpulkan',
            'submitted' => 'Dikumpulkan',
            'late' => 'Terlambat',
            'graded' => 'Dinilai',
        ];
    @endphp

    <div class="space-y-6">
        <x-common.page-breadcrumb :pageTitle="$title" />
        @include('admin.academic._flash')

        <section class="{{ $card }}">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <a href="{{ route($classRoute, $courseOffering) }}" class="text-sm font-medium text-brand-600 hover:underline dark:text-brand-400">Kembali ke kelas</a>
                    <p class="mt-3 text-sm text-gray-500 dark:text-gray-400">{{ $courseOffering->course->code }} · {{ $courseOffering->course->name }} · {{ $assignment->section->title }}</p>
                    <h1 class="mt-1 text-xl font-semibold text-gray-800 dark:text-white/90">{{ $assignment->title }}</h1>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Nilai maksimum {{ number_format((float) $assignment->max_score, 2, ',', '.') }} · {{ $rows->total() }} peserta</p>
                </div>
                <a href="{{ route($reportRoute, $courseOffering) }}" class="rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300">Rekap nilai kelas</a>
            </div>
        </section>

        <section class="{{ $card }}">
            <form method="GET" class="mb-5 flex flex-wrap items-end gap-3">
                <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">
                    Cari NIM atau nama
                    <input name="q" value="{{ $filters['q'] ?? '' }}" minlength="2" maxlength="150" class="{{ $input }} min-w-56">
                </label>
                <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">
                    Status
                    <select name="status" class="{{ $input }}">
                        <option value="">Semua peserta</option>
                        @foreach (['not_submitted' => 'Belum dikumpulkan', 'pending' => 'Belum dinilai', 'late' => 'Terlambat', 'graded' => 'Sudah dinilai'] as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="h-10 rounded-lg bg-gray-800 px-4 text-sm font-medium text-white hover:bg-gray-700 dark:bg-white/10">Terapkan</button>
            </form>

            @if ($canGrade)
                <form method="POST" action="{{ route($routePrefix.'.grade-many', [$courseOffering, $assignment]) }}">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="selected_submission_ids_present" value="1">
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                        <p class="text-sm text-gray-500 dark:text-gray-400">Pilih baris yang sudah mengumpulkan. Semua nilai dalam satu permintaan disimpan sekaligus.</p>
                        <button class="rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white hover:bg-brand-600">Simpan penilaian terpilih</button>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[1000px] text-left text-sm">
                            <thead class="border-b border-gray-200 text-xs text-gray-500 uppercase dark:border-gray-800 dark:text-gray-400">
                                <tr>
                                    <th class="px-3 py-3 font-medium">Pilih</th>
                                    <th class="px-3 py-3 font-medium">Mahasiswa</th>
                                    <th class="px-3 py-3 font-medium">Status</th>
                                    <th class="px-3 py-3 font-medium">Percobaan</th>
                                    <th class="px-3 py-3 font-medium">Nilai</th>
                                    <th class="px-3 py-3 font-medium">Umpan balik</th>
                                    <th class="px-3 py-3 font-medium">Detail</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                @forelse ($rows as $index => $row)
                                    @php
                                        $gradable = $row['assignment_submission_id'] !== null && $row['latest_attempt'] !== null;
                                    @endphp
                                    <tr>
                                        <td class="px-3 py-3">
                                            @if ($gradable)
                                                <input type="hidden" name="entries[{{ $index }}][assignment_submission_id]" value="{{ $row['assignment_submission_id'] }}">
                                                <input type="checkbox" name="selected_submission_ids[]" value="{{ $row['assignment_submission_id'] }}" class="rounded border-gray-300">
                                            @else
                                                <span class="text-gray-400">—</span>
                                            @endif
                                        </td>
                                        <td class="px-3 py-3">
                                            <p class="font-medium text-gray-800 dark:text-white/90">{{ $row['full_name'] }}</p>
                                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ $row['nim'] }}</p>
                                            @if ($row['needs_regrade'])
                                                <p class="mt-1 text-xs font-medium text-amber-700 dark:text-amber-300">Pengumpulan ulang — nilai lama disembunyikan dari mahasiswa</p>
                                            @endif
                                        </td>
                                        <td class="px-3 py-3 text-gray-700 dark:text-gray-300">{{ $labels[$row['status']] ?? $row['status'] }}</td>
                                        <td class="px-3 py-3 text-gray-700 dark:text-gray-300">{{ $row['attempt_count'] }}</td>
                                        <td class="px-3 py-3">
                                            @if ($gradable)
                                                <input type="number" name="entries[{{ $index }}][score]" min="0" max="{{ $assignment->max_score }}" step="0.01" value="{{ $row['status'] === 'graded' ? $row['score'] : '' }}" class="{{ $input }} max-w-28" aria-label="Nilai untuk {{ $row['full_name'] }}">
                                            @else
                                                <span class="text-gray-500 dark:text-gray-400">—</span>
                                            @endif
                                        </td>
                                        <td class="px-3 py-3">
                                            @if ($gradable)
                                                <textarea name="entries[{{ $index }}][feedback]" rows="2" maxlength="10000" class="{{ $input }} min-w-56" aria-label="Umpan balik untuk {{ $row['full_name'] }}">{{ $row['status'] === 'graded' ? $row['feedback'] : '' }}</textarea>
                                            @else
                                                <span class="text-gray-500 dark:text-gray-400">—</span>
                                            @endif
                                        </td>
                                        <td class="px-3 py-3">
                                            @if ($gradable)
                                                <a href="{{ route($routePrefix.'.show', [$courseOffering, $assignment, $row['assignment_submission_id']]) }}" class="font-medium text-brand-600 hover:underline dark:text-brand-400">Buka</a>
                                            @else
                                                <span class="text-gray-400">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">Tidak ada peserta pada filter ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </form>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[700px] text-left text-sm">
                        <thead class="border-b border-gray-200 text-xs text-gray-500 uppercase dark:border-gray-800 dark:text-gray-400">
                            <tr><th class="px-3 py-3 font-medium">Mahasiswa</th><th class="px-3 py-3 font-medium">Status</th><th class="px-3 py-3 font-medium">Nilai</th><th class="px-3 py-3 font-medium">Detail</th></tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @forelse ($rows as $row)
                                <tr>
                                    <td class="px-3 py-3"><p class="font-medium text-gray-800 dark:text-white/90">{{ $row['full_name'] }}</p><p class="text-xs text-gray-500 dark:text-gray-400">{{ $row['nim'] }}</p></td>
                                    <td class="px-3 py-3">{{ $labels[$row['status']] ?? $row['status'] }}</td>
                                    <td class="px-3 py-3">{{ $row['status'] === 'graded' ? number_format((float) $row['score'], 2, ',', '.') : '—' }}</td>
                                    <td class="px-3 py-3">
                                        @if ($row['assignment_submission_id'])
                                            <a href="{{ route($routePrefix.'.show', [$courseOffering, $assignment, $row['assignment_submission_id']]) }}" class="font-medium text-brand-600 hover:underline">Buka</a>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">Tidak ada peserta pada filter ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @endif

            <div class="mt-4">{{ $rows->links() }}</div>
        </section>
    </div>
@endsection
