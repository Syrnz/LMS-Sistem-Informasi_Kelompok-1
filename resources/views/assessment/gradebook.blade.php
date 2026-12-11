@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
        $fmt = fn ($value) => number_format((float) $value, 2, ',', '.');
        $editable = $canManage && ! $summary['is_locked'];
        $differenceIds = array_column($finalGrades['differences'], 'student_id');
        $publishedAt = $finalGrades['published_at']
            ? \Illuminate\Support\Carbon::parse($finalGrades['published_at'])->timezone('Asia/Jakarta')->format('d M Y H:i')
            : null;
    @endphp
    <div class="space-y-6">
        <x-common.page-breadcrumb :pageTitle="$title" />
        @include('admin.academic._flash')

        <section class="{{ $card }}">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p class="text-sm font-medium text-brand-500">{{ $item->course->code }} · Kelas {{ $item->class_code }}</p>
                    <h1 class="mt-1 text-xl font-semibold text-gray-800 dark:text-white/90">Buku nilai — {{ $item->course->name }}</h1>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $item->semester->name }} {{ $item->semester->academicYear?->name }}</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('my-classes.gradebook.download', $item) }}" class="rounded-lg bg-brand-500 px-3 py-2 text-sm font-medium text-white hover:bg-brand-600">Unduh CSV</a>
                    <a href="{{ route('my-classes.assessment-items.index', $item) }}" class="rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300">Komponen nilai</a>
                    <a href="{{ route('my-classes.show', $item) }}" class="rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300">Kembali ke kelas</a>
                </div>
            </div>

            <dl class="mt-5 grid gap-4 sm:grid-cols-3">
                <div class="rounded-xl bg-gray-50 p-4 dark:bg-white/5">
                    <dt class="text-xs text-gray-500 dark:text-gray-400">Peserta</dt>
                    <dd class="mt-1 text-lg font-semibold text-gray-800 dark:text-white/90">{{ $summary['student_count'] }}</dd>
                </div>
                <div class="rounded-xl bg-gray-50 p-4 dark:bg-white/5">
                    <dt class="text-xs text-gray-500 dark:text-gray-400">Rata-rata nilai akhir (pratinjau)</dt>
                    <dd class="mt-1 text-lg font-semibold text-gray-800 dark:text-white/90">{{ $summary['average_final_score'] === null ? '—' : $fmt($summary['average_final_score']) }}</dd>
                </div>
                <div class="rounded-xl bg-gray-50 p-4 dark:bg-white/5">
                    <dt class="text-xs text-gray-500 dark:text-gray-400">Total bobot komponen</dt>
                    <dd class="mt-1 text-lg font-semibold text-gray-800 dark:text-white/90">{{ $fmt($summary['total_weight']) }}%</dd>
                </div>
            </dl>

            @unless ($summary['is_complete'])
                <div class="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300">
                    Total bobot belum 100%, sehingga nilai akhir di bawah hanyalah pratinjau. Atur bobot di halaman <a class="font-medium underline" href="{{ route('my-classes.assessment-items.index', $item) }}">Komponen nilai</a>.
                </div>
            @endunless
            <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">Komponen yang belum dinilai atau belum ada dihitung 0 pada nilai akhir. Nilai kuis memakai skor tertinggi dari percobaan yang sudah dinilai.</p>
        </section>

        <section class="{{ $card }}">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Nilai Akhir</h2>
                    @if ($finalGrades['status'] === 'published')
                        <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">
                            Sudah dipublikasikan pada {{ $publishedAt }}
                            @if ($finalGrades['published_by'])
                                oleh {{ $finalGrades['published_by'] }}
                            @endif
                            · {{ $finalGrades['student_count'] }} mahasiswa.
                        </p>
                    @else
                        <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">Belum dipublikasikan. Mahasiswa belum dapat melihat nilai akhir.</p>
                    @endif
                </div>
                <div class="flex flex-wrap items-start gap-2">
                    @if ($finalGrades['status'] === 'published')
                        <a href="{{ route('my-classes.final-grades.download', $item) }}" class="rounded-lg bg-brand-500 px-3 py-2 text-sm font-medium text-white hover:bg-brand-600">Unduh CSV nilai akhir</a>
                    @endif

                    @if ($canPublish && $finalGrades['status'] === 'published')
                        <details class="relative">
                            <summary class="cursor-pointer list-none rounded-lg border border-red-300 px-3 py-2 text-sm font-medium text-red-700 dark:border-red-800 dark:text-red-300">Cabut publikasi</summary>
                            <form method="POST" action="{{ route('my-classes.final-grades.unpublish', $item) }}" class="mt-3 w-72 rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                                @csrf
                                <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">
                                    Alasan pencabutan (minimal 10 karakter)
                                    <textarea name="reason" rows="3" required minlength="10" maxlength="500" class="rounded-lg border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-900"></textarea>
                                </label>
                                <button class="mt-3 w-full rounded-lg bg-red-600 px-3 py-2 text-sm font-medium text-white hover:bg-red-700" onclick="return confirm('Cabut publikasi nilai akhir? Mahasiswa tidak dapat melihat nilai sampai dipublikasikan ulang.')">Cabut publikasi</button>
                            </form>
                        </details>
                    @elseif ($canPublish)
                        <form method="POST" action="{{ route('my-classes.final-grades.publish', $item) }}" class="w-80 rounded-xl border border-gray-200 p-4 dark:border-gray-700"
                            onsubmit="return confirm('Publikasikan nilai akhir sekarang?')">
                            @csrf
                            @if ($finalGrades['pending']['cell_count'] > 0)
                                <div class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300">
                                    Masih ada {{ $finalGrades['pending']['student_count'] }} mahasiswa dengan {{ $finalGrades['pending']['cell_count'] }} sel yang menunggu penilaian. Sel yang belum dikumpulkan dihitung 0.
                                </div>
                                <label class="mt-2 flex items-start gap-2 text-xs text-gray-700 dark:text-gray-300">
                                    <input type="checkbox" name="confirm_incomplete" value="1" required class="mt-0.5 rounded border-gray-300">
                                    Saya paham, publikasikan meski ada yang belum dinilai
                                </label>
                            @endif
                            <button class="mt-3 w-full rounded-lg bg-brand-500 px-3 py-2 text-sm font-medium text-white hover:bg-brand-600">Publikasikan nilai akhir</button>
                        </form>
                    @endif
                </div>
            </div>

            @if (! $finalGrades['can_publish'] && $finalGrades['status'] !== 'published' && $canPublish)
                <ul class="mt-4 list-inside list-disc space-y-1 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300">
                    @foreach ($finalGrades['cannot_publish_reasons'] as $reason)
                        <li>{{ $reason }}</li>
                    @endforeach
                </ul>
            @endif

            @if ($finalGrades['status'] === 'published')
                <div class="mt-5">
                    <h3 class="text-sm font-semibold text-gray-800 dark:text-white/90">Selisih dengan data terkini</h3>
                    @if (count($finalGrades['differences']) === 0)
                        <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">Tidak ada selisih. Nilai terbit sama dengan hasil hitung buku nilai saat ini.</p>
                    @else
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Nilai akhir adalah snapshot. Baris berikut memiliki hasil hitung terkini yang berbeda (mis. penilaian susulan) dan tidak diperbarui otomatis.</p>
                        <div class="mt-3 overflow-x-auto">
                            <table class="w-full text-left text-sm">
                                <thead class="border-b border-gray-200 text-xs text-gray-500 dark:border-gray-800 dark:text-gray-400">
                                    <tr>
                                        <th class="px-3 py-2 font-medium">Mahasiswa</th>
                                        <th class="px-3 py-2 font-medium">Nilai terbit</th>
                                        <th class="px-3 py-2 font-medium">Nilai terkini</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                    @foreach ($finalGrades['differences'] as $difference)
                                        <tr>
                                            <td class="px-3 py-2">
                                                <div class="font-medium text-gray-800 dark:text-white/90">{{ $difference['full_name'] }}</div>
                                                <div class="text-xs text-gray-500 dark:text-gray-400">{{ $difference['nim'] }}</div>
                                            </td>
                                            <td class="px-3 py-2 whitespace-nowrap text-gray-800 dark:text-white/90">{{ $fmt($difference['snapshot_score']) }} ({{ $difference['snapshot_letter'] ?? '-' }})</td>
                                            <td class="px-3 py-2 whitespace-nowrap font-medium text-amber-700 dark:text-amber-300">{{ $fmt($difference['current_score']) }} ({{ $difference['current_letter'] ?? '-' }})</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            @endif
        </section>

        <section class="{{ $card }}">
            @if (count($items) === 0)
                <p class="rounded-lg bg-gray-50 px-4 py-6 text-center text-sm text-gray-500 dark:bg-white/5 dark:text-gray-400">
                    Belum ada komponen penilaian. Tambahkan komponen di halaman <a class="font-medium text-brand-500" href="{{ route('my-classes.assessment-items.index', $item) }}">Komponen nilai</a>.
                </p>
            @elseif (count($rows) === 0)
                <p class="rounded-lg bg-gray-50 px-4 py-6 text-center text-sm text-gray-500 dark:bg-white/5 dark:text-gray-400">Belum ada peserta aktif di kelas ini.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[720px] text-left text-sm">
                        <thead class="border-b border-gray-200 text-xs text-gray-500 dark:border-gray-800 dark:text-gray-400">
                            <tr>
                                <th class="sticky left-0 bg-white px-3 py-3 font-medium dark:bg-gray-900">Mahasiswa</th>
                                @foreach ($items as $column)
                                    <th class="px-3 py-3 font-medium whitespace-nowrap">
                                        <div class="text-gray-800 dark:text-white/90">{{ $column['name'] }}</div>
                                        <div>{{ $fmt($column['weight']) }}% · maks. {{ $fmt($column['max_score']) }}</div>
                                        @if ($editable && $column['source_type'] === 'manual')
                                            <a href="{{ route('my-classes.assessment-items.scores.edit', [$item, $column['id']]) }}" class="text-brand-500 hover:text-brand-600">Isi nilai</a>
                                        @endif
                                    </th>
                                @endforeach
                                <th class="px-3 py-3 font-medium whitespace-nowrap">Nilai akhir</th>
                                <th class="px-3 py-3 font-medium">Huruf</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($rows as $row)
                                <tr>
                                    <td class="sticky left-0 bg-white px-3 py-3 dark:bg-gray-900">
                                        <div class="font-medium text-gray-800 dark:text-white/90">{{ $row['full_name'] }}</div>
                                        <div class="text-xs text-gray-500 dark:text-gray-400">{{ $row['nim'] }}@if ($row['enrollment_status'] === 'completed') · Selesai @endif</div>
                                        @if (in_array($row['student_id'], $differenceIds, true))
                                            <span class="mt-1 inline-flex rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-500/10 dark:text-amber-300">Selisih dengan nilai terbit</span>
                                        @endif
                                    </td>
                                    @foreach ($items as $column)
                                        @php($cell = $row['cells'][$column['id']])
                                        <td class="px-3 py-3 whitespace-nowrap">
                                            @if ($cell['state'] === 'graded')
                                                <span class="font-medium text-gray-800 dark:text-white/90">{{ $fmt($cell['score']) }}</span>
                                                <span class="text-xs text-gray-500 dark:text-gray-400">({{ $fmt($cell['percent']) }}%)</span>
                                            @elseif ($cell['state'] === 'pending')
                                                <span class="rounded-full bg-amber-50 px-2 py-1 text-xs text-amber-800 dark:bg-amber-500/10 dark:text-amber-300">Belum dinilai</span>
                                            @else
                                                <span class="text-gray-400">—</span>
                                            @endif
                                        </td>
                                    @endforeach
                                    <td class="px-3 py-3 font-semibold whitespace-nowrap text-gray-800 dark:text-white/90">{{ $fmt($row['final_score']) }}</td>
                                    <td class="px-3 py-3">
                                        <span class="rounded-full bg-gray-100 px-2 py-1 text-xs font-semibold text-gray-800 dark:bg-white/10 dark:text-white/90">{{ $row['letter'] ?? '-' }}</span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
@endsection
