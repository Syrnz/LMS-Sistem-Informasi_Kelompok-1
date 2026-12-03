@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
        $field = 'h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90';
        $statusLabels = ['present' => 'Hadir', 'late' => 'Terlambat', 'excused' => 'Izin/sakit', 'absent' => 'Alpa'];
    @endphp
    <div class="space-y-6">
        <x-common.page-breadcrumb :pageTitle="$title" />
        @include('admin.academic._flash')

        <section class="{{ $card }}">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p class="text-sm font-medium text-brand-500">{{ $item->course->code }} · Kelas {{ $item->class_code }}</p>
                    <h2 class="mt-1 text-xl font-semibold text-gray-800 dark:text-white/90">
                        Presensi Pertemuan {{ $session->meeting_number }}@if ($session->title) — {{ $session->title }}@endif
                    </h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        {{ $session->start_at->format('d/m/Y H:i') }}–{{ $session->end_at->format('H:i') }}
                        · Status {{ $session->status === 'completed' ? 'selesai' : ($session->status === 'cancelled' ? 'dibatalkan' : 'berlangsung') }}
                    </p>
                </div>
                <a href="{{ $attendanceRoutePrefix === 'admin.course-offerings.sessions.attendance' ? route('admin.course-offerings.show', $item) : route('my-classes.show', $item) }}"
                    class="rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300">
                    Kembali ke kelas
                </a>
            </div>
        </section>

        <section class="{{ $card }}">
            <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Ringkasan presensi</h3>
            <dl class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                @foreach ([
                    'present' => 'Hadir',
                    'late' => 'Terlambat',
                    'excused' => 'Izin/sakit',
                    'absent' => 'Alpa',
                    'unrecorded' => 'Belum dicatat',
                    'total' => 'Peserta aktif',
                ] as $key => $label)
                    <div class="rounded-xl border border-gray-200 p-3 dark:border-gray-800">
                        <dt class="text-xs text-gray-500 dark:text-gray-400">{{ $label }}</dt>
                        <dd class="mt-1 text-lg font-semibold text-gray-800 dark:text-white/90">{{ $summary[$key] }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>

        @if ($session->status === 'cancelled')
            <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-900/20 dark:text-amber-200">
                Pertemuan dibatalkan. Presensi tidak dapat dicatat atau diubah.
            </div>
        @endif

        <section class="{{ $card }}">
            <div class="flex flex-col gap-4 border-b border-gray-200 pb-5 md:flex-row md:items-end md:justify-between dark:border-gray-800">
                <div>
                    <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Daftar peserta</h3>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $roster->total() }} peserta aktif · {{ $roster->perPage() }} per halaman</p>
                </div>
                <form method="GET" action="{{ route($attendanceRoutePrefix.'.show', [$item, $session]) }}" class="flex flex-wrap items-end gap-3">
                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">
                        Cari NIM atau nama
                        <input class="{{ $field }} min-w-56" name="q" value="{{ $filters['q'] ?? '' }}" minlength="2" maxlength="150">
                    </label>
                    <button class="h-10 rounded-lg bg-gray-800 px-4 text-sm font-medium text-white hover:bg-gray-700 dark:bg-white/10">Cari</button>
                </form>
            </div>

            @if ($session->status !== 'cancelled')
                <form method="POST" action="{{ route($attendanceRoutePrefix.'.update', [$item, $session]) }}" data-attendance-form class="mt-5">
                    @csrf
                    @method('PUT')
                    @if (filled($filters['q'] ?? null))
                        <input type="hidden" name="q" value="{{ $filters['q'] }}">
                    @endif
                    @if (filled($filters['page'] ?? null))
                        <input type="hidden" name="page" value="{{ $filters['page'] }}">
                    @endif
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                        <p data-unsaved-indicator class="text-sm text-gray-500 dark:text-gray-400" aria-live="polite">Belum disimpan</p>
                        <button class="rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white hover:bg-brand-600">Simpan presensi</button>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[700px] text-left text-sm">
                            <thead class="border-b border-gray-200 text-xs text-gray-500 uppercase dark:border-gray-800 dark:text-gray-400">
                                <tr>
                                    <th class="px-3 py-3 font-medium">NIM</th>
                                    <th class="px-3 py-3 font-medium">Nama</th>
                                    <th class="px-3 py-3 font-medium">Status presensi</th>
                                    <th class="px-3 py-3 font-medium">Catatan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                @forelse ($roster as $enrollment)
                                    @php
                                        $index = $loop->index;
                                        $savedAttendance = $enrollment->student->attendances->first();
                                    @endphp
                                    <tr>
                                        <td class="px-3 py-3 font-medium text-gray-700 dark:text-gray-300">{{ $enrollment->student->nim }}</td>
                                        <td class="px-3 py-3 text-gray-800 dark:text-white/90">{{ $enrollment->student->full_name }}</td>
                                        <td class="px-3 py-3">
                                            <input type="hidden" name="entries[{{ $index }}][student_id]" value="{{ $enrollment->student_id }}">
                                            <select class="{{ $field }} min-w-40" name="entries[{{ $index }}][status]">
                                                <option value="">Pilih status</option>
                                                @foreach ($statusLabels as $value => $label)
                                                    <option value="{{ $value }}" @selected(old("entries.{$index}.status", $savedAttendance?->status) === $value)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                            @error("entries.{$index}.status")
                                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                            @enderror
                                        </td>
                                        <td class="px-3 py-3">
                                            <input class="{{ $field }} min-w-56" name="entries[{{ $index }}][note]" maxlength="5000" value="{{ old("entries.{$index}.note", $savedAttendance?->notes) }}">
                                            @error("entries.{$index}.note")
                                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                            @enderror
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">Tidak ada peserta aktif pada halaman ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-4">{{ $roster->links() }}</div>
                </form>

                <div class="mt-5 flex flex-wrap items-center gap-3 border-t border-gray-200 pt-5 dark:border-gray-800">
                    <form method="POST" action="{{ route($attendanceRoutePrefix.'.mark-all-present', [$item, $session]) }}">
                        @csrf
                        @if (filled($filters['q'] ?? null))
                            <input type="hidden" name="q" value="{{ $filters['q'] }}">
                        @endif
                        @if (filled($filters['page'] ?? null))
                            <input type="hidden" name="page" value="{{ $filters['page'] }}">
                        @endif
                        <button class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-white/5">
                            Tandai semua hadir
                        </button>
                    </form>
                    @if ($session->status === 'open')
                        <form method="POST" action="{{ route($sessionRoutePrefix.'.status', [$item, $session]) }}">
                            @csrf
                            <input type="hidden" name="status" value="completed">
                            <button class="rounded-lg bg-gray-800 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700 dark:bg-white/10">
                                Tandai pertemuan selesai
                            </button>
                        </form>
                    @endif
                </div>
            @endif
        </section>
    </div>
@endsection

@pushOnce('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('[data-attendance-form]').forEach((form) => {
                const indicator = form.querySelector('[data-unsaved-indicator]');

                form.addEventListener('input', () => {
                    indicator.textContent = 'Ada perubahan yang belum disimpan.';
                });
                form.addEventListener('change', () => {
                    indicator.textContent = 'Ada perubahan yang belum disimpan.';
                });
                form.addEventListener('submit', () => {
                    indicator.textContent = 'Menyimpan perubahan...';
                    form.querySelectorAll('select[name$="[status]"]').forEach((select) => {
                        if (!select.value) {
                            select.closest('tr').querySelectorAll('[name^="entries["]').forEach((field) => {
                                field.disabled = true;
                            });
                        }
                    });
                });
            });
        });
    </script>
@endPushOnce
