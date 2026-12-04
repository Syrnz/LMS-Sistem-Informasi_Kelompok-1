@php
    $sessionCard = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
    $sessionField = 'h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90';
    $sessionStatusLabels = ['scheduled' => 'Terjadwal', 'open' => 'Dibuka', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan'];
@endphp

<section id="class-sessions" class="{{ $sessionCard }} scroll-mt-6">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Pertemuan Kelas</h2>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Pertemuan tersusun berdasarkan tanggal dan waktu.</p>
        </div>
        <span class="rounded-full bg-gray-100 px-3 py-1 text-sm text-gray-700 dark:bg-white/10 dark:text-gray-300">{{ $sessions->count() }} pertemuan</span>
    </div>

    @if (isset($attendanceSummary) && $attendanceSummary !== null)
        <div class="mt-4 rounded-xl border border-gray-200 p-4 dark:border-gray-800">
            <p class="font-medium text-gray-800 dark:text-white/90">Persentase kehadiran:
                @if ($attendanceSummary['percentage'] === null)
                    Belum ada pertemuan selesai
                @else
                    {{ number_format($attendanceSummary['percentage'], 1) }}% dari {{ $attendanceSummary['completed_sessions'] }} pertemuan selesai
                @endif
            </p>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                Hadir {{ $attendanceSummary['present'] }} · Terlambat {{ $attendanceSummary['late'] }} · Alpa {{ $attendanceSummary['absent'] }} · Izin/sakit (excused) {{ $attendanceSummary['excused'] }}
            </p>
            @if ($attendanceSummary['below_minimum'])
                <p class="mt-2 text-sm font-medium text-amber-700 dark:text-amber-300">
                    Kehadiran Anda di bawah ambang {{ number_format($attendanceSummary['minimum_percentage'], 1) }}%. Informasi ini tidak memblokir aktivitas kelas.
                </p>
            @endif
        </div>
    @endif

    @if ($canManageSessions)
        <div class="mt-5 grid gap-5 border-t border-gray-200 pt-5 dark:border-gray-800">
            <details>
                <summary class="cursor-pointer text-sm font-semibold text-brand-500">Tambah pertemuan</summary>
                <form method="POST" action="{{ route($sessionRoutePrefix.'.store', $item) }}" class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    @csrf
                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Nomor pertemuan
                        <input class="{{ $sessionField }}" type="number" name="meeting_number" min="1" max="32767" value="{{ old('meeting_number', $nextMeetingNumber) }}" required>
                    </label>
                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Judul
                        <input class="{{ $sessionField }}" name="title" maxlength="150" value="{{ old('title') }}">
                    </label>
                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Mode presensi
                        <select class="{{ $sessionField }}" name="attendance_mode" required>
                            <option value="manual">Manual</option>
                            <option value="self_checkin">Check-in mandiri</option>
                        </select>
                    </label>
                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Mulai
                        <input class="{{ $sessionField }}" type="datetime-local" name="start_at" value="{{ old('start_at', now()->format('Y-m-d\TH:i')) }}" required>
                    </label>
                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Selesai
                        <input class="{{ $sessionField }}" type="datetime-local" name="end_at" value="{{ old('end_at', now()->addHour()->format('Y-m-d\TH:i')) }}" required>
                    </label>
                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Ruang
                        <input class="{{ $sessionField }}" name="room" maxlength="100">
                    </label>
                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Tautan pertemuan
                        <input class="{{ $sessionField }}" type="url" name="meeting_link">
                    </label>
                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300 md:col-span-2 xl:col-span-3">Deskripsi
                        <textarea class="{{ $sessionField }} h-auto py-2" name="description" rows="2">{{ old('description') }}</textarea>
                    </label>
                    <p class="text-xs text-gray-500 dark:text-gray-400 md:col-span-2 xl:col-span-3">Kode check-in dibuat otomatis saat mode mandiri dipilih. Buka jendela check-in dari halaman kelola presensi.</p>
                    <button class="w-fit rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white hover:bg-brand-600">Simpan pertemuan</button>
                </form>
            </details>

            <details>
                <summary class="cursor-pointer text-sm font-semibold text-brand-500">Buat pertemuan dari jadwal</summary>
                <form method="POST" action="{{ route($sessionRoutePrefix.'.generate', $item) }}"
                    x-data="{
                        days: @js($sessionScheduleDays),
                        startDate: @js($item->semester->start_date->toDateString()),
                        endDate: @js($item->semester->end_date->toDateString()),
                        matchingCount: 0,
                        calculate() {
                            this.matchingCount = 0;
                            if (!this.startDate || !this.endDate) return;
                            const day = new Date(`${this.startDate}T12:00:00`);
                            const last = new Date(`${this.endDate}T12:00:00`);
                            while (day <= last) {
                                const weekday = day.getDay() || 7;
                                if (this.days.includes(weekday)) this.matchingCount++;
                                day.setDate(day.getDate() + 1);
                            }
                        }
                    }"
                    x-init="calculate()"
                    class="mt-4 grid gap-4 md:grid-cols-2"
                >
                    @csrf
                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Tanggal awal
                        <input class="{{ $sessionField }}" type="date" name="start_date" x-model="startDate" @change="calculate()" min="{{ $item->semester->start_date->toDateString() }}" max="{{ $item->semester->end_date->toDateString() }}" required>
                    </label>
                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Tanggal akhir
                        <input class="{{ $sessionField }}" type="date" name="end_date" x-model="endDate" @change="calculate()" min="{{ $item->semester->start_date->toDateString() }}" max="{{ $item->semester->end_date->toDateString() }}" required>
                    </label>
                    <p class="text-sm text-gray-600 dark:text-gray-400 md:col-span-2">
                        Pratinjau: <strong x-text="`${matchingCount} pertemuan cocok dengan jadwal`"></strong>. Maksimal 16 per permintaan. Tanggal bawaan mengikuti rentang semester.
                    </p>
                    @if ($sessionScheduleDays->isEmpty())
                        <p class="text-sm text-amber-700 dark:text-amber-300 md:col-span-2">Kelas belum memiliki jadwal mingguan.</p>
                    @endif
                    <button @disabled($sessionScheduleDays->isEmpty()) class="w-fit rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white hover:bg-brand-600 disabled:cursor-not-allowed disabled:opacity-50">Buat pertemuan</button>
                </form>
            </details>
        </div>
    @endif

    <div class="mt-5 grid gap-3">
        @forelse ($sessions as $session)
            <article class="rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="font-semibold text-gray-800 dark:text-white/90">
                                Pertemuan {{ $session->meeting_number }}@if ($session->title) — {{ $session->title }}@endif
                            </h3>
                            <span class="rounded-full bg-gray-100 px-2.5 py-1 text-xs text-gray-700 dark:bg-white/10 dark:text-gray-300">{{ $sessionStatusLabels[$session->status] }}</span>
                            <span class="rounded-full bg-blue-50 px-2.5 py-1 text-xs text-blue-700 dark:bg-blue-500/10 dark:text-blue-300">{{ $session->attendance_mode === 'self_checkin' ? 'Check-in mandiri' : 'Presensi manual' }}</span>
                        </div>
                        <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">
                            {{ $session->start_at->format('d/m/Y H:i') }}–{{ $session->end_at->format('H:i') }}
                        </p>
                        @if ($session->room)
                            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">Ruang: {{ $session->room }}</p>
                        @endif
                        @if ($session->meeting_link)
                            <a href="{{ $session->meeting_link }}" target="_blank" rel="noopener noreferrer" class="mt-1 inline-flex text-sm text-brand-500 hover:underline">Buka tautan pertemuan</a>
                        @endif
                        @if ($session->description)
                            <p class="mt-2 whitespace-pre-line text-sm text-gray-600 dark:text-gray-400">{{ $session->description }}</p>
                        @endif
                        @if (($isStudent ?? false)
                            && $item->status === 'active'
                            && $session->attendance_mode === 'self_checkin'
                            && $session->status === 'open'
                            && $session->attendance_open_at
                            && $session->attendance_close_at
                            && now()->greaterThanOrEqualTo($session->attendance_open_at)
                            && now()->lessThanOrEqualTo($session->attendance_close_at))
                            <form method="POST" action="{{ route('my-classes.check-in', [$item, $session]) }}" class="mt-4 flex flex-wrap items-end gap-3">
                                @csrf
                                <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">
                                    Check-in mandiri
                                    <input class="{{ $sessionField }} min-w-48 uppercase" name="code" maxlength="12" autocomplete="one-time-code" autocapitalize="characters" required>
                                </label>
                                <button class="rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white hover:bg-brand-600">Check-in</button>
                                <p class="text-xs text-gray-500 dark:text-gray-400">
                                    Ditutup {{ $session->attendance_close_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB
                                </p>
                            </form>
                        @endif
                        @if ($canManageSessions && ! ($isStudent ?? false) && $session->attendance_code)
                            <p class="mt-2 text-sm font-medium text-gray-700 dark:text-gray-300">Kode check-in: <code>{{ $session->attendance_code }}</code></p>
                        @endif
                    </div>

                    @if ($canManageSessions)
                        <div class="flex flex-wrap gap-2">
                            <a href="{{ route($sessionRoutePrefix.'.attendance.show', [$item, $session]) }}" class="rounded-lg bg-brand-500 px-3 py-2 text-xs font-medium text-white hover:bg-brand-600">Kelola presensi</a>
                            @if (in_array($session->status, ['scheduled', 'open'], true))
                                <form method="POST" action="{{ route($sessionRoutePrefix.'.status', [$item, $session]) }}" class="flex items-center gap-2">
                                    @csrf
                                    <select name="status" class="{{ $sessionField }} min-w-36">
                                        @if ($session->status === 'scheduled')
                                            <option value="open">Buka presensi</option>
                                            <option value="cancelled">Batalkan</option>
                                        @else
                                            <option value="completed">Tandai selesai</option>
                                            <option value="cancelled">Batalkan</option>
                                            <option value="scheduled">Jadwalkan kembali</option>
                                        @endif
                                    </select>
                                    <button class="rounded-lg border border-gray-300 px-3 py-2 text-xs font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300">Ubah status</button>
                                </form>
                                <details>
                                    <summary class="cursor-pointer rounded-lg border border-gray-300 px-3 py-2 text-xs font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300">Ubah</summary>
                                    <form method="POST" action="{{ route($sessionRoutePrefix.'.update', [$item, $session]) }}" class="mt-3 grid min-w-64 gap-3 rounded-xl border border-gray-200 p-4 dark:border-gray-700">
                                        @csrf @method('PUT')
                                        <input type="hidden" name="meeting_number" value="{{ $session->meeting_number }}">
                                        <label class="grid gap-1 text-xs text-gray-600 dark:text-gray-400">Judul
                                            <input class="{{ $sessionField }}" name="title" maxlength="150" value="{{ $session->title }}">
                                        </label>
                                        <label class="grid gap-1 text-xs text-gray-600 dark:text-gray-400">Deskripsi
                                            <textarea class="{{ $sessionField }} h-auto py-2" name="description" rows="2">{{ $session->description }}</textarea>
                                        </label>
                                        <label class="grid gap-1 text-xs text-gray-600 dark:text-gray-400">Mulai
                                            <input class="{{ $sessionField }}" type="datetime-local" name="start_at" value="{{ $session->start_at->format('Y-m-d\TH:i') }}" required>
                                        </label>
                                        <label class="grid gap-1 text-xs text-gray-600 dark:text-gray-400">Selesai
                                            <input class="{{ $sessionField }}" type="datetime-local" name="end_at" value="{{ $session->end_at->format('Y-m-d\TH:i') }}" required>
                                        </label>
                                        <label class="grid gap-1 text-xs text-gray-600 dark:text-gray-400">Mode presensi
                                            <select class="{{ $sessionField }}" name="attendance_mode">
                                                <option value="manual" @selected($session->attendance_mode === 'manual')>Manual</option>
                                                <option value="self_checkin" @selected($session->attendance_mode === 'self_checkin')>Check-in mandiri</option>
                                            </select>
                                        </label>
                                        <label class="grid gap-1 text-xs text-gray-600 dark:text-gray-400">Ruang
                                            <input class="{{ $sessionField }}" name="room" maxlength="100" value="{{ $session->room }}">
                                        </label>
                                        <label class="grid gap-1 text-xs text-gray-600 dark:text-gray-400">Tautan pertemuan
                                            <input class="{{ $sessionField }}" type="url" name="meeting_link" value="{{ $session->meeting_link }}">
                                        </label>
                                        <button class="w-fit rounded-lg bg-brand-500 px-3 py-2 text-xs font-medium text-white">Simpan perubahan</button>
                                    </form>
                                </details>
                                <form method="POST" action="{{ route($sessionRoutePrefix.'.destroy', [$item, $session]) }}" onsubmit="return confirm('Hapus pertemuan ini?')">
                                    @csrf @method('DELETE')
                                    <button class="rounded-lg border border-red-300 px-3 py-2 text-xs font-medium text-red-700 dark:border-red-800 dark:text-red-300">Hapus</button>
                                </form>
                            @endif
                        </div>
                    @endif
                </div>
            </article>
        @empty
            <p class="py-4 text-sm text-gray-500 dark:text-gray-400">Belum ada pertemuan pada kelas ini.</p>
        @endforelse
    </div>
</section>
