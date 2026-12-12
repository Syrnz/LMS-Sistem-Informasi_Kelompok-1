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
                <div class="flex flex-wrap gap-3">
                    <a href="{{ route('admin.course-offerings.assignment-report.show', $item) }}" class="text-sm font-medium text-brand-500 hover:text-brand-600">Rekap tugas</a>
                    <a href="{{ route('my-classes.assessment-items.index', $item) }}" class="text-sm font-medium text-brand-500 hover:text-brand-600">Komponen nilai</a>
                    <a href="{{ route('my-classes.gradebook.show', $item) }}" class="text-sm font-medium text-brand-500 hover:text-brand-600">Buku nilai</a>
                    @if ($canManageSessions)
                        <a href="{{ route('admin.course-offerings.attendance-report.show', $item) }}" class="text-sm font-medium text-brand-500 hover:text-brand-600">Rekap presensi</a>
                    @endif
                    @can('viewDiscussions', $item)
                        <a href="{{ route('my-classes.discussions.index', $item) }}" class="text-sm font-medium text-brand-500 hover:text-brand-600">Diskusi</a>
                    @endcan
                    <a href="{{ route('admin.course-offerings.edit', $item) }}" class="text-sm font-medium text-brand-500 hover:text-brand-600">Ubah kelas</a>
                </div>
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

        <section class="{{ $card }}">
            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Jadwal Mingguan</h2>
            <div class="mt-4 space-y-4">
                @forelse ($schedules as $schedule)
                    <div class="rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                        <form method="POST" action="{{ route('admin.course-offerings.schedules.update', [$item, $schedule]) }}" class="grid grid-cols-1 items-end gap-3 md:grid-cols-6">
                            @csrf @method('PUT')
                            <x-form.select label="Hari" name="day_of_week" :required="true">
                                @foreach ([1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'] as $day => $label)
                                    <option value="{{ $day }}" @selected($schedule->day_of_week === $day)>{{ $label }}</option>
                                @endforeach
                            </x-form.select>
                            <x-form.input label="Mulai" name="start_time" type="time" :value="substr((string) $schedule->start_time, 0, 5)" :required="true" />
                            <x-form.input label="Selesai" name="end_time" type="time" :value="substr((string) $schedule->end_time, 0, 5)" :required="true" />
                            <x-form.input label="Ruang" name="room" :value="$schedule->room" />
                            <x-form.input label="Tautan pertemuan" name="meeting_link" type="url" :value="$schedule->meeting_link" />
                            <button class="h-10 rounded-lg bg-brand-500 px-3 text-sm font-medium text-white hover:bg-brand-600">Simpan</button>
                        </form>
                        <form method="POST" action="{{ route('admin.course-offerings.schedules.destroy', [$item, $schedule]) }}" class="mt-3 text-right" onsubmit="return confirm('Hapus jadwal {{ $schedule->dayLabel() }}?')">
                            @csrf @method('DELETE')
                            <button class="text-sm font-medium text-red-600 hover:text-red-700 dark:text-red-400">Hapus jadwal</button>
                        </form>
                    </div>
                @empty
                    <p class="py-4 text-sm text-gray-500 dark:text-gray-400">Belum ada jadwal mingguan.</p>
                @endforelse
            </div>

            <form method="POST" action="{{ route('admin.course-offerings.schedules.store', $item) }}" class="mt-6 grid grid-cols-1 items-end gap-3 border-t border-gray-200 pt-5 md:grid-cols-3 dark:border-gray-800">
                @csrf
                <x-form.select label="Hari" name="day_of_week" :required="true">
                    <option value="">Pilih hari</option>
                    @foreach ([1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'] as $day => $label)
                        <option value="{{ $day }}">{{ $label }}</option>
                    @endforeach
                </x-form.select>
                <x-form.input label="Mulai" name="start_time" type="time" :required="true" />
                <x-form.input label="Selesai" name="end_time" type="time" :required="true" />
                <x-form.input label="Ruang" name="room" />
                <x-form.input label="Tautan pertemuan" name="meeting_link" type="url" />
                <button class="h-10 rounded-lg bg-brand-500 px-4 text-sm font-medium text-white transition hover:bg-brand-600">Tambah jadwal</button>
                <p class="text-xs text-gray-500 dark:text-gray-400 md:col-span-3">Luring wajib memiliki ruang, daring wajib memiliki tautan, dan hybrid minimal salah satu.</p>
            </form>
        </section>

        @php
            $isStudent = false;
        @endphp
        @include('assignments._class-list')

        @include('academic._class-sessions')

        @php
            $activePercentage = $item->capacity > 0 ? min(100, (int) round($activeEnrollmentCount / $item->capacity * 100)) : 0;
        @endphp
        <section class="{{ $card }}">
            <div class="flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
                <div>
                    <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Peserta Kelas</h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Aktif {{ $activeEnrollmentCount }} / kapasitas {{ $item->capacity }} · {{ $enrollments->total() }} enrollment ditampilkan</p>
                    <div class="mt-3 h-2 w-full max-w-sm overflow-hidden rounded-full bg-gray-200 dark:bg-gray-800" role="progressbar" aria-label="Kapasitas kelas" aria-valuemin="0" aria-valuemax="{{ $item->capacity }}" aria-valuenow="{{ min($activeEnrollmentCount, $item->capacity) }}">
                        <div class="h-full rounded-full bg-brand-500 transition-all" style="width: {{ $activePercentage }}%"></div>
                    </div>
                </div>
                <form method="GET" action="{{ route('admin.course-offerings.show', $item) }}" class="flex flex-wrap items-end gap-3">
                    <x-form.input label="Cari mahasiswa" name="q" :value="$enrollmentFilters['q'] ?? ''" />
                    <x-form.select label="Status enrollment" name="status">
                        <option value="">Semua status</option>
                        @foreach (['active' => 'Aktif', 'dropped' => 'Mengundurkan diri', 'completed' => 'Selesai'] as $value => $label)
                            <option value="{{ $value }}" @selected(($enrollmentFilters['status'] ?? null) === $value)>{{ $label }}</option>
                        @endforeach
                    </x-form.select>
                    <button class="h-10 rounded-lg bg-gray-800 px-4 text-sm font-medium text-white hover:bg-gray-700 dark:bg-white/10">Terapkan</button>
                </form>
            </div>

            <form id="bulk-enrollment-status-form" method="POST" action="{{ route('admin.course-offerings.enrollments.bulk-update', $item) }}" class="mt-5 flex flex-wrap items-end gap-3 rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                @csrf
                <x-form.select label="Ubah status peserta terpilih" name="status" :required="true">
                    <option value="active">Aktif</option>
                    <option value="dropped">Mengundurkan diri</option>
                    <option value="completed">Selesai</option>
                </x-form.select>
                <button class="h-10 rounded-lg bg-gray-800 px-4 text-sm font-medium text-white hover:bg-gray-700 dark:bg-white/10">Terapkan ke pilihan</button>
                <span class="text-xs text-gray-500 dark:text-gray-400">Pilih peserta melalui kotak centang pada tabel. Maksimal 100 peserta per permintaan.</span>
            </form>

            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-gray-200 text-xs text-gray-500 uppercase dark:border-gray-800 dark:text-gray-400">
                        <tr>
                            <th class="px-3 py-3 font-medium"><span class="sr-only">Pilih</span></th>
                            <th class="px-3 py-3 font-medium">NIM</th><th class="px-3 py-3 font-medium">Mahasiswa</th><th class="px-3 py-3 font-medium">Terdaftar</th><th class="px-3 py-3 font-medium">Status</th><th class="px-3 py-3 text-right font-medium">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @forelse ($enrollments as $enrollment)
                            <tr>
                                <td class="px-3 py-3">
                                    <input type="checkbox" name="enrollment_ids[]" value="{{ $enrollment->id }}" form="bulk-enrollment-status-form" aria-label="Pilih {{ $enrollment->student->full_name }}">
                                </td>
                                <td class="px-3 py-3 text-gray-700 dark:text-gray-300">{{ $enrollment->student->nim }}</td>
                                <td class="px-3 py-3 font-medium text-gray-800 dark:text-white/90">{{ $enrollment->student->full_name }}</td>
                                <td class="px-3 py-3 text-gray-700 dark:text-gray-300">{{ $enrollment->enrolled_at?->format('d/m/Y H:i') }}</td>
                                <td class="px-3 py-3">
                                    <form method="POST" action="{{ route('admin.course-offerings.enrollments.update', [$item, $enrollment]) }}" class="flex items-center gap-2">
                                        @csrf @method('PUT')
                                        <select name="status" class="{{ $field }}">
                                            @foreach (['active' => 'Aktif', 'dropped' => 'Mengundurkan diri', 'completed' => 'Selesai'] as $value => $label)
                                                <option value="{{ $value }}" @selected($enrollment->status === $value)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                        <button class="text-sm font-medium text-brand-500 hover:text-brand-600">Simpan</button>
                                    </form>
                                </td>
                                <td class="px-3 py-3 text-right">
                                    <form method="POST" action="{{ route('admin.course-offerings.enrollments.destroy', [$item, $enrollment]) }}" onsubmit="return confirm('Hapus enrollment ini?')">
                                        @csrf @method('DELETE')
                                        <button class="text-sm font-medium text-red-600 hover:text-red-700 dark:text-red-400">Hapus</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">Belum ada mahasiswa terdaftar.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $enrollments->links() }}</div>

            <div
                x-data="enrollmentManager({
                    searchUrl: @js(route('admin.course-offerings.students.available', $item)),
                    previewUrl: @js(route('admin.course-offerings.enrollments.preview', $item)),
                    storeUrl: @js(route('admin.course-offerings.enrollments.store', $item)),
                    courseProgramId: @js($item->course->study_program_id),
                    remainingCapacity: @js(max(0, $item->capacity - $activeEnrollmentCount)),
                    canExpandPrograms: @js($canExpandStudyPrograms),
                })"
                x-init="init()"
                class="mt-6 space-y-6 border-t border-gray-200 pt-5 dark:border-gray-800"
            >
                <div>
                    <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Daftarkan mahasiswa</h3>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Cari mahasiswa aktif yang memenuhi syarat. Pilihan tetap tersimpan saat berpindah halaman atau mengubah filter.</p>
                </div>

                <form method="POST" :action="storeUrl" class="space-y-4">
                    @csrf
                    <div class="grid grid-cols-1 items-end gap-4 md:grid-cols-2 xl:grid-cols-4">
                        <label class="block">
                            <span class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Cari NIM atau nama</span>
                            <input type="search" x-model="q" @input.debounce.300ms="fetchAvailable(1)" placeholder="Minimal 2 karakter" class="{{ $field }} w-full">
                        </label>
                        <label class="block">
                            <span class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Angkatan</span>
                            <input type="number" x-model="entryYear" @change="fetchAvailable(1)" min="1900" max="2100" class="{{ $field }} w-full">
                        </label>
                        <label class="block">
                            <span class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">Program studi</span>
                            <select x-model="studyProgramId" @change="fetchAvailable(1)" :disabled="!allPrograms" class="{{ $field }} w-full disabled:cursor-not-allowed disabled:opacity-70">
                                <option value="" x-show="allPrograms">Semua prodi dalam scope</option>
                                @foreach ($studyPrograms as $program)
                                    <option value="{{ $program->id }}">{{ $program->code }} — {{ $program->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        @if ($canExpandStudyPrograms)
                            <label class="flex min-h-10 items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                                <input type="checkbox" x-model="allPrograms" @change="scopeChanged()" class="rounded border-gray-300 text-brand-500 focus:ring-brand-500">
                                Cari di semua prodi dalam scope saya
                            </label>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-gray-50 px-4 py-3 dark:bg-gray-900">
                        <span class="text-sm font-medium text-gray-800 dark:text-white/90" x-text="`${selectedCount} dipilih · sisa kapasitas ${remainingCapacity}`"></span>
                        <span class="text-xs text-gray-500 dark:text-gray-400" x-show="selectedCount > remainingCapacity">Pilihan melebihi sisa kapasitas.</span>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <label class="flex items-center gap-2 text-sm font-medium text-gray-700 dark:text-gray-300">
                            <input type="checkbox" :checked="currentPageSelected" @change="toggleCurrentPage($event.target.checked)" :disabled="students.length === 0" class="rounded border-gray-300 text-brand-500 focus:ring-brand-500">
                            Pilih semua di halaman ini
                        </label>
                        <div class="flex items-center gap-2">
                            <button type="button" @click="fetchAvailable(meta.current_page - 1)" :disabled="meta.current_page <= 1 || loading" class="rounded-lg border border-gray-300 px-3 py-2 text-sm text-gray-700 disabled:opacity-50 dark:border-gray-700 dark:text-gray-300">Sebelumnya</button>
                            <span class="text-sm text-gray-500 dark:text-gray-400" x-text="`Halaman ${meta.current_page} dari ${meta.last_page}`"></span>
                            <button type="button" @click="fetchAvailable(meta.current_page + 1)" :disabled="meta.current_page >= meta.last_page || loading" class="rounded-lg border border-gray-300 px-3 py-2 text-sm text-gray-700 disabled:opacity-50 dark:border-gray-700 dark:text-gray-300">Berikutnya</button>
                        </div>
                    </div>

                    <div x-show="availableError" x-text="availableError" role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-400"></div>
                    <div x-show="loading" class="py-6 text-center text-sm text-gray-500 dark:text-gray-400">Memuat daftar mahasiswa...</div>
                    <div x-show="!loading && !availableError && students.length === 0" class="py-6 text-center text-sm text-gray-500 dark:text-gray-400">Tidak ada mahasiswa yang cocok dengan filter.</div>

                    <div x-show="!loading && students.length > 0" class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-800">
                        <table class="w-full text-left text-sm">
                            <thead class="border-b border-gray-200 bg-gray-50 text-xs text-gray-500 uppercase dark:border-gray-800 dark:bg-gray-900 dark:text-gray-400">
                                <tr><th class="px-3 py-3">Pilih</th><th class="px-3 py-3">NIM</th><th class="px-3 py-3">Nama</th><th class="px-3 py-3">Angkatan</th><th class="px-3 py-3">Prodi</th></tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                <template x-for="student in students" :key="student.id">
                                    <tr>
                                        <td class="px-3 py-3"><input type="checkbox" :checked="Boolean(selected[student.id])" @change="toggleStudent(student, $event.target.checked)" :aria-label="`Pilih ${student.full_name}`" class="rounded border-gray-300 text-brand-500 focus:ring-brand-500"></td>
                                        <td class="px-3 py-3 text-gray-700 dark:text-gray-300" x-text="student.nim"></td>
                                        <td class="px-3 py-3 font-medium text-gray-800 dark:text-white/90" x-text="student.full_name"></td>
                                        <td class="px-3 py-3 text-gray-700 dark:text-gray-300" x-text="student.entry_year"></td>
                                        <td class="px-3 py-3 text-gray-700 dark:text-gray-300" x-text="student.study_program"></td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>

                    <div x-show="selectedCount > 0" class="flex flex-wrap gap-2">
                        <template x-for="student in selectedStudents" :key="`selected-${student.id}`">
                            <span class="inline-flex items-center gap-2 rounded-full bg-brand-50 px-3 py-1 text-sm text-brand-700 dark:bg-brand-500/10 dark:text-brand-300">
                                <span x-text="`${student.nim} — ${student.full_name}`"></span>
                                <button type="button" @click="removeStudent(student.id)" :aria-label="`Hapus pilihan ${student.nim}`" class="font-bold">×</button>
                            </span>
                        </template>
                    </div>

                    <template x-for="student in selectedStudents" :key="`selected-input-${student.id}`">
                        <input type="hidden" name="student_ids[]" :value="student.id">
                    </template>
                    <button type="submit" :disabled="selectedCount === 0 || selectedCount > remainingCapacity" class="h-10 rounded-lg bg-brand-500 px-4 text-sm font-medium text-white transition hover:bg-brand-600 disabled:cursor-not-allowed disabled:opacity-50">Daftarkan mahasiswa terpilih</button>
                </form>

                <div class="space-y-4 border-t border-gray-200 pt-5 dark:border-gray-800">
                    <div>
                        <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Daftar via tempel NIM</h3>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Tempel maksimal 200 NIM. Pisahkan dengan baris baru, koma, titik koma, atau spasi.</p>
                    </div>
                    <label class="block">
                        <span class="sr-only">Daftar NIM</span>
                        <textarea x-model="nimsInput" rows="4" class="w-full rounded-lg border border-gray-300 bg-transparent px-3 py-2 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90" placeholder="Contoh: 221411100001, 221411100002"></textarea>
                    </label>
                    <div class="flex flex-wrap items-center gap-3">
                        <button type="button" @click="previewNims()" :disabled="previewLoading || previewNimCount === 0 || previewNimCount > 200" class="h-10 rounded-lg border border-gray-300 px-4 text-sm font-medium text-gray-700 disabled:opacity-50 dark:border-gray-700 dark:text-gray-300">Periksa</button>
                        <span class="text-xs text-gray-500 dark:text-gray-400" x-text="`${previewNimCount} NIM`"></span>
                        <span x-show="previewNimCount > 200" class="text-sm text-red-600 dark:text-red-400">Maksimal 200 NIM per pemeriksaan.</span>
                    </div>
                    <div x-show="previewError" x-text="previewError" role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-400"></div>
                    <div x-show="previewLoading" class="py-4 text-sm text-gray-500 dark:text-gray-400">Memeriksa NIM...</div>

                    <div x-show="previewItems.length > 0" class="space-y-3">
                        <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-800">
                            <table class="w-full text-left text-sm">
                                <thead class="border-b border-gray-200 bg-gray-50 text-xs text-gray-500 uppercase dark:border-gray-800 dark:bg-gray-900 dark:text-gray-400">
                                    <tr><th class="px-3 py-3">NIM</th><th class="px-3 py-3">Mahasiswa</th><th class="px-3 py-3">Status</th><th class="px-3 py-3">Alasan</th></tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                    <template x-for="(item, index) in previewItems" :key="`${item.nim}-${index}`">
                                        <tr>
                                            <td class="px-3 py-3" x-text="item.nim"></td>
                                            <td class="px-3 py-3" x-text="item.full_name || '—'"></td>
                                            <td class="px-3 py-3" x-text="item.status === 'ok' ? 'Valid' : 'Ditolak'"></td>
                                            <td class="px-3 py-3" x-text="item.pesan || 'Siap didaftarkan.'"></td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                        <form method="POST" action="{{ route('admin.course-offerings.enrollments.store', $item) }}" class="flex flex-wrap items-center gap-3">
                            @csrf
                            <template x-for="(item, index) in validPreviewItems" :key="`preview-input-${item.id}-${index}`">
                                <input type="hidden" name="student_ids[]" :value="item.id">
                            </template>
                            <button type="submit" :disabled="validPreviewCount === 0" class="h-10 rounded-lg bg-brand-500 px-4 text-sm font-medium text-white transition hover:bg-brand-600 disabled:cursor-not-allowed disabled:opacity-50">
                                Daftarkan <span x-text="validPreviewCount"></span> mahasiswa valid
                            </button>
                            <span class="text-xs text-gray-500 dark:text-gray-400">Server tetap memeriksa ulang seluruh syarat pendaftaran.</span>
                        </form>
                    </div>
                </div>
            </div>
        </section>

        <a href="{{ route('admin.course-offerings.index') }}" class="inline-flex text-sm text-gray-500 hover:text-gray-700 dark:text-gray-400">Kembali ke daftar kelas</a>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('enrollmentManager', (config) => ({
                searchUrl: config.searchUrl,
                previewUrl: config.previewUrl,
                storeUrl: config.storeUrl,
                courseProgramId: config.courseProgramId,
                remainingCapacity: config.remainingCapacity,
                canExpandPrograms: config.canExpandPrograms,
                allPrograms: false,
                q: '',
                entryYear: '',
                studyProgramId: config.courseProgramId,
                students: [],
                selected: {},
                meta: { current_page: 1, last_page: 1 },
                searchSequence: 0,
                loading: false,
                availableError: '',
                nimsInput: '',
                previewItems: [],
                previewLoading: false,
                previewError: '',
                init() {
                    this.fetchAvailable(1);
                },
                get selectedStudents() {
                    return Object.values(this.selected);
                },
                get selectedCount() {
                    return this.selectedStudents.length;
                },
                get currentPageSelected() {
                    return this.students.length > 0 && this.students.every((student) => Boolean(this.selected[student.id]));
                },
                get previewNimCount() {
                    return this.nimsInput.split(/[,\s;]+/).filter(Boolean).length;
                },
                get validPreviewItems() {
                    return this.previewItems.filter((item) => item.status === 'ok');
                },
                get validPreviewCount() {
                    return this.validPreviewItems.length;
                },
                scopeChanged() {
                    this.studyProgramId = this.allPrograms ? '' : this.courseProgramId;
                    this.fetchAvailable(1);
                },
                async fetchAvailable(page) {
                    const sequence = ++this.searchSequence;
                    const term = this.q.trim();
                    if (term.length === 1) {
                        this.students = [];
                        this.availableError = 'Masukkan minimal 2 karakter untuk mencari mahasiswa.';
                        this.meta = { current_page: 1, last_page: 1 };
                        this.loading = false;
                        return;
                    }

                    this.loading = true;
                    this.availableError = '';
                    const params = new URLSearchParams({
                        page: String(page),
                        all_programs: this.allPrograms ? '1' : '0',
                    });
                    if (term.length > 0) params.set('q', term);
                    if (this.entryYear) params.set('entry_year', this.entryYear);
                    if (this.studyProgramId) params.set('study_program_id', this.studyProgramId);

                    try {
                        const response = await window.axios.get(`${this.searchUrl}?${params.toString()}`, {
                            headers: { Accept: 'application/json' },
                        });
                        if (sequence !== this.searchSequence) return;
                        this.students = response.data.data;
                        this.meta = response.data.meta;
                    } catch (error) {
                        if (sequence !== this.searchSequence) return;
                        const errors = error.response && error.response.data ? error.response.data.errors : null;
                        this.availableError = errors ? Object.values(errors).flat()[0] : 'Daftar mahasiswa tidak dapat dimuat. Coba lagi.';
                        this.students = [];
                    } finally {
                        if (sequence === this.searchSequence) this.loading = false;
                    }
                },
                toggleStudent(student, checked) {
                    if (checked) {
                        this.selected[student.id] = student;
                    } else {
                        delete this.selected[student.id];
                    }
                },
                toggleCurrentPage(checked) {
                    this.students.forEach((student) => this.toggleStudent(student, checked));
                },
                removeStudent(id) {
                    delete this.selected[id];
                },
                async previewNims() {
                    this.previewLoading = true;
                    this.previewError = '';
                    this.previewItems = [];

                    try {
                        const response = await window.axios.post(this.previewUrl, {
                            nims: this.nimsInput,
                            all_programs: this.allPrograms ? 1 : 0,
                        }, {
                            headers: {
                                Accept: 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            },
                        });
                        this.previewItems = response.data.items;
                    } catch (error) {
                        const errors = error.response && error.response.data ? error.response.data.errors : null;
                        this.previewError = errors ? Object.values(errors).flat()[0] : 'Pratinjau tidak dapat diproses. Coba lagi.';
                    } finally {
                        this.previewLoading = false;
                    }
                },
            }));
        });
    </script>
@endpush
