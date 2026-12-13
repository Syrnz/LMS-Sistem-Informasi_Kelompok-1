@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
    @endphp
    <div class="space-y-6">
        <x-common.page-breadcrumb :pageTitle="$title" />
        @if (session('status'))
            <div class="rounded-xl border border-green-300 bg-green-50 p-4 text-sm text-green-800 dark:border-green-800 dark:bg-green-900/20 dark:text-green-200" role="status">
                {{ session('status') }}
            </div>
        @endif

        @if ($isStudentPreview)
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-blue-300 bg-blue-50 p-4 text-sm text-blue-900 dark:border-blue-700 dark:bg-blue-900/20 dark:text-blue-200">
                <p>Anda sedang melihat kelas dalam mode Pratinjau Mahasiswa — hanya bagian dan materi berstatus Terbit yang ditampilkan.</p>
                <a href="{{ route('my-classes.show', $item) }}" class="font-semibold underline">Keluar dari Pratinjau</a>
            </div>
        @endif

        <section class="{{ $card }}">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p class="text-sm font-medium text-brand-500">{{ $item->course->code }} · Kelas {{ $item->class_code }}</p>
                    <h2 class="mt-1 text-xl font-semibold text-gray-800 dark:text-white/90">{{ $item->course->name }}</h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $item->semester->name }} {{ $item->semester->academicYear?->name }} · {{ $item->course->credits }} SKS</p>
                </div>
                @if ($isLecturer || $isStudent)
                    <nav aria-label="Navigasi kelas" class="mt-4 flex flex-wrap gap-2 border-t border-gray-200 pt-4 dark:border-gray-800">
                        <a href="#learning-materials" class="inline-flex rounded-lg bg-gray-100 px-3 py-2 text-sm text-gray-700 hover:bg-gray-200 dark:bg-white/5 dark:text-gray-300 dark:hover:bg-white/10">Materi</a>
                        <a href="#class-sessions" class="inline-flex rounded-lg bg-gray-100 px-3 py-2 text-sm text-gray-700 hover:bg-gray-200 dark:bg-white/5 dark:text-gray-300 dark:hover:bg-white/10">Presensi</a>
                        <a href="#class-assignments" class="inline-flex rounded-lg bg-gray-100 px-3 py-2 text-sm text-gray-700 hover:bg-gray-200 dark:bg-white/5 dark:text-gray-300 dark:hover:bg-white/10">Tugas</a>
                        <a href="{{ route('my-classes.quizzes.index', $item) }}" class="inline-flex rounded-lg bg-brand-500 px-3 py-2 text-sm font-medium text-white">Kuis</a>
                        @can('viewDiscussions', $item)
                            <a href="{{ route('my-classes.discussions.index', $item) }}" class="inline-flex rounded-lg bg-gray-100 px-3 py-2 text-sm text-gray-700 hover:bg-gray-200 dark:bg-white/5 dark:text-gray-300 dark:hover:bg-white/10">Diskusi</a>
                        @endcan
                    </nav>
                @endif
                <span class="rounded-full bg-gray-100 px-3 py-1 text-sm text-gray-700 dark:bg-white/10 dark:text-gray-300">{{ ucfirst($item->status) }}</span>
            </div>
            @if ($isLecturer && ! $isStudentPreview)
                <div class="mt-4 border-t border-gray-200 pt-4 dark:border-gray-800">
                    <a href="{{ route('my-classes.show', $item) }}?preview=student" class="inline-flex rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300">Pratinjau sebagai Mahasiswa</a>
                    @if ($canManageSessions)
                        <a href="{{ route('my-classes.attendance-report.show', $item) }}" class="ml-2 inline-flex rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300">Rekap presensi</a>
                    @endif
                    @if ($canViewAssignmentReport)
                        <a href="{{ route('my-classes.assignment-report.show', $item) }}" class="ml-2 inline-flex rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300">Rekap tugas</a>
                        <a href="{{ route('my-classes.assessment-items.index', $item) }}" class="ml-2 inline-flex rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300">Komponen nilai</a>
                        <a href="{{ route('my-classes.gradebook.show', $item) }}" class="ml-2 inline-flex rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300">Buku nilai</a>
                    @endif
                </div>
            @endif
            @if ($isStudent)
                <div class="mt-4 border-t border-gray-200 pt-4 dark:border-gray-800">
                    <a href="{{ route('my-classes.my-attendance.show', $item) }}" class="inline-flex rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300">Riwayat presensi saya</a>
                </div>
            @endif
        </section>

        @if ($studentFinalGrade !== null)
            <section class="{{ $card }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Nilai akhir</h2>
                    @if ($studentFinalGrade['published'])
                        <span class="rounded-full bg-green-50 px-2.5 py-1 text-xs font-medium text-green-700 dark:bg-green-500/10 dark:text-green-300">Terbit</span>
                    @endif
                </div>

                @if ($studentFinalGrade['published'])
                    <dl class="mt-4 grid gap-4 sm:grid-cols-3">
                        <div class="rounded-xl bg-gray-50 p-4 dark:bg-white/5">
                            <dt class="text-xs text-gray-500 dark:text-gray-400">Nilai akhir</dt>
                            <dd class="mt-1 text-lg font-semibold text-gray-800 dark:text-white/90">{{ number_format((float) $studentFinalGrade['final']['final_score'], 2, ',', '.') }}</dd>
                        </div>
                        <div class="rounded-xl bg-gray-50 p-4 dark:bg-white/5">
                            <dt class="text-xs text-gray-500 dark:text-gray-400">Huruf</dt>
                            <dd class="mt-1 text-lg font-semibold text-gray-800 dark:text-white/90">{{ $studentFinalGrade['final']['letter'] ?? '-' }}</dd>
                        </div>
                        <div class="rounded-xl bg-gray-50 p-4 dark:bg-white/5">
                            <dt class="text-xs text-gray-500 dark:text-gray-400">Bobot angka</dt>
                            <dd class="mt-1 text-lg font-semibold text-gray-800 dark:text-white/90">{{ $studentFinalGrade['final']['grade_point'] === null ? '-' : number_format((float) $studentFinalGrade['final']['grade_point'], 2, ',', '.') }}</dd>
                        </div>
                    </dl>
                    @if ($studentFinalGrade['final']['published_at'])
                        <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">Dipublikasikan {{ \Illuminate\Support\Carbon::parse($studentFinalGrade['final']['published_at'])->timezone('Asia/Jakarta')->format('d M Y H:i') }}.</p>
                    @endif

                    <div class="mt-5 overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="border-b border-gray-200 text-xs text-gray-500 uppercase dark:border-gray-800 dark:text-gray-400">
                                <tr>
                                    <th class="px-3 py-3 font-medium">Komponen</th>
                                    <th class="px-3 py-3 font-medium">Bobot</th>
                                    <th class="px-3 py-3 font-medium">Nilai</th>
                                    <th class="px-3 py-3 font-medium">Maksimum</th>
                                    <th class="px-3 py-3 font-medium">Persen</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                @forelse ($studentFinalGrade['components'] as $component)
                                    <tr>
                                        <td class="px-3 py-3 font-medium text-gray-800 dark:text-white/90">{{ $component['name'] }}</td>
                                        <td class="px-3 py-3 text-gray-700 dark:text-gray-300">{{ number_format((float) $component['weight'], 2, ',', '.') }}%</td>
                                        <td class="px-3 py-3 text-gray-700 dark:text-gray-300">
                                            @if ($component['state'] === 'graded')
                                                {{ number_format((float) $component['score'], 2, ',', '.') }}
                                            @elseif ($component['state'] === 'pending')
                                                <span class="rounded-full bg-amber-50 px-2 py-1 text-xs text-amber-800 dark:bg-amber-500/10 dark:text-amber-300">Belum dinilai</span>
                                            @else
                                                <span class="text-gray-400">—</span>
                                            @endif
                                        </td>
                                        <td class="px-3 py-3 text-gray-700 dark:text-gray-300">{{ number_format((float) $component['max_score'], 2, ',', '.') }}</td>
                                        <td class="px-3 py-3 text-gray-700 dark:text-gray-300">{{ number_format((float) $component['percent'], 2, ',', '.') }}%</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="px-3 py-6 text-center text-gray-500 dark:text-gray-400">Belum ada komponen nilai.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                @else
                    <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">Belum dipublikasikan oleh dosen.</p>
                @endif
            </section>
        @endif

        <section class="{{ $card }}">
            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Jadwal Mingguan</h2>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-gray-200 text-xs text-gray-500 uppercase dark:border-gray-800 dark:text-gray-400">
                        <tr><th class="px-3 py-3 font-medium">Hari</th><th class="px-3 py-3 font-medium">Waktu</th><th class="px-3 py-3 font-medium">Lokasi</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @forelse ($item->schedules as $schedule)
                            <tr>
                                <td class="px-3 py-3 font-medium text-gray-800 dark:text-white/90">{{ $schedule->dayLabel() }}</td>
                                <td class="px-3 py-3 text-gray-700 dark:text-gray-300">{{ substr((string) $schedule->start_time, 0, 5) }}–{{ substr((string) $schedule->end_time, 0, 5) }}</td>
                                <td class="px-3 py-3 text-gray-700 dark:text-gray-300">
                                    @if ($schedule->room)
                                        {{ $schedule->room }}
                                    @endif
                                    @if ($schedule->meeting_link)
                                        <a href="{{ $schedule->meeting_link }}" target="_blank" rel="noopener noreferrer" class="text-brand-500 hover:underline">{{ $schedule->room ? ' · Gabung pertemuan' : 'Gabung pertemuan' }}</a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">Jadwal belum tersedia.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        @php
            $isStudent = $isStudent || $isStudentPreview;
        @endphp
        @include('assignments._class-list')

        @include('academic._class-sessions')

        <section class="{{ $card }}">
            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Dosen Pengampu</h2>
            <div class="mt-4 flex flex-wrap gap-3">
                @forelse ($item->offeringLecturers as $assignment)
                    <div class="rounded-xl border border-gray-200 px-4 py-3 dark:border-gray-800">
                        <p class="font-medium text-gray-800 dark:text-white/90">{{ $assignment->lecturer->full_name }}</p>
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ ucfirst($assignment->teaching_role) }} · {{ $assignment->lecturer->nidn }}</p>
                    </div>
                @empty
                    <p class="text-sm text-gray-500 dark:text-gray-400">Informasi dosen belum tersedia.</p>
                @endforelse
            </div>
        </section>

        @if (in_array($item->status, ['completed', 'cancelled'], true))
            <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-900/20 dark:text-amber-200">
                Kelas {{ $item->status === 'completed' ? 'telah selesai' : 'dibatalkan' }}. Materi dan bagian kelas hanya dapat dilihat.
            </div>
        @endif
        @if ($isAssistant && ! $isStudentPreview)
            <div class="rounded-xl border border-blue-300 bg-blue-50 p-4 text-sm text-blue-900 dark:border-blue-700 dark:bg-blue-900/20 dark:text-blue-200">
                Anda terdaftar sebagai asisten. Anda dapat melihat materi kelas, tetapi tidak dapat mengelola bagian maupun materi.
            </div>
        @endif

        @if ($errors->any())
            <div class="rounded-xl border border-red-300 bg-red-50 p-4 text-sm text-red-800 dark:border-red-800 dark:bg-red-900/20 dark:text-red-200">
                <ul class="list-inside list-disc space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($isContentManager)
            <section class="{{ $card }}">
                <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Tambah Bagian Kelas</h2>
                <form method="POST" action="{{ route('my-classes.sections.store', $item) }}" class="mt-4 grid gap-4 md:grid-cols-2">
                    @csrf
                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">
                        Judul bagian
                        <input name="title" required maxlength="150" class="rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900">
                    </label>
                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">
                        Posisi
                        <input name="position" type="number" min="1" placeholder="Otomatis" class="rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900">
                    </label>
                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300 md:col-span-2">
                        Deskripsi
                        <textarea name="description" rows="2" class="rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900"></textarea>
                    </label>
                    <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300 md:col-span-2">
                        <input type="checkbox" name="is_published" value="1" class="rounded border-gray-300">
                        Terbitkan bagian agar terlihat oleh mahasiswa
                    </label>
                    <button class="w-fit rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white">Tambah bagian</button>
                </form>
            </section>
        @endif

        <section id="learning-materials" class="{{ $card }} scroll-mt-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Bagian & Materi Pembelajaran</h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Materi privat hanya dapat diunduh melalui tautan yang memeriksa hak akses.</p>
                </div>
            </div>

            @if ($sections->isNotEmpty())
                <nav aria-label="Navigasi bagian kelas" class="mt-4">
                    <p class="text-sm font-medium text-gray-700 dark:text-gray-300">Daftar bagian</p>
                    <ul class="mt-2 flex flex-wrap gap-2">
                        @foreach ($sections as $section)
                            <li>
                                <a href="#section-{{ $section->id }}" class="inline-flex rounded-lg bg-gray-100 px-3 py-2 text-sm text-gray-700 hover:bg-gray-200 dark:bg-white/5 dark:text-gray-300 dark:hover:bg-white/10">{{ $loop->iteration }}. {{ $section->title }}</a>
                            </li>
                        @endforeach
                    </ul>
                </nav>
            @endif

            @if ($isContentManager && $sections->count() > 1)
                <form method="POST" action="{{ route('my-classes.sections.reorder', $item) }}" class="mt-4 rounded-xl bg-gray-50 p-4 dark:bg-white/5">
                    @csrf
                    <p class="text-sm font-medium text-gray-800 dark:text-white/90">Urutkan bagian</p>
                    <div class="mt-3 grid gap-3 md:grid-cols-2">
                        @foreach ($sections as $section)
                            <label class="grid gap-1 text-xs text-gray-600 dark:text-gray-400">
                                Posisi {{ $loop->iteration }}
                                <select name="ordered_ids[]" required class="rounded-lg border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-900">
                                    @foreach ($sections as $option)
                                        <option value="{{ $option->id }}" @selected($section->id === $option->id)>{{ $option->title }}</option>
                                    @endforeach
                                </select>
                            </label>
                        @endforeach
                    </div>
                    <button class="mt-3 rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-700">Simpan urutan</button>
                </form>
            @endif

            <div class="mt-5 grid gap-5">
                @forelse ($sections as $section)
                    <article id="section-{{ $section->id }}" class="scroll-mt-6 rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="font-semibold text-gray-800 dark:text-white/90">{{ $section->title }}</h3>
                                    <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600 dark:bg-white/10 dark:text-gray-300">{{ $section->is_published ? 'Terbit' : 'Draf' }}</span>
                                </div>
                                @if ($section->description)
                                    <p class="mt-1 whitespace-pre-line text-sm text-gray-600 dark:text-gray-400">{{ $section->description }}</p>
                                @endif
                            </div>
                            @if ($isContentManager)
                                <div class="flex flex-wrap gap-2">
                                    <form method="POST" action="{{ route('my-classes.sections.update', [$item, $section]) }}" class="flex flex-wrap items-center gap-2">
                                        @csrf
                                        @method('PUT')
                                        <input name="title" value="{{ $section->title }}" required maxlength="150" aria-label="Judul bagian" class="w-40 rounded-lg border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-900">
                                        <input name="description" value="{{ $section->description }}" aria-label="Deskripsi bagian" class="w-40 rounded-lg border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-900">
                                        <input type="hidden" name="is_published" value="0">
                                        <label class="flex items-center gap-1 text-xs text-gray-600 dark:text-gray-400">
                                            <input type="checkbox" name="is_published" value="1" @checked($section->is_published)>
                                            Terbit
                                        </label>
                                        <button class="rounded-lg border border-gray-300 px-3 py-2 text-xs dark:border-gray-700">Simpan</button>
                                    </form>
                                    <form method="POST" action="{{ route('my-classes.sections.destroy', [$item, $section]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button class="rounded-lg border border-red-300 px-3 py-2 text-xs text-red-700 dark:border-red-800 dark:text-red-300">Hapus bagian</button>
                                    </form>
                                </div>
                            @endif
                        </div>

                        <div class="mt-4 grid gap-3">
                            @forelse ($section->materials as $material)
                                <div class="rounded-lg bg-gray-50 p-4 dark:bg-white/5">
                                    <div class="flex flex-wrap items-start justify-between gap-3">
                                        <div>
                                            <div class="flex flex-wrap items-center gap-2">
                                                <h4 class="font-medium text-gray-800 dark:text-white/90">{{ $material->title }}</h4>
                                                <span class="rounded-full bg-gray-200 px-2 py-0.5 text-xs text-gray-700 dark:bg-white/10 dark:text-gray-300">{{ ucfirst($material->material_type) }} · {{ ucfirst($material->status) }}</span>
                                            </div>
                                            @if ($material->material_type === 'text' && $material->content)
                                                <div class="mt-2 whitespace-pre-line break-words text-sm text-gray-600 dark:text-gray-400">{{ $material->content }}</div>
                                            @elseif ($material->material_type === 'video_link' && $material->content)
                                                @if ($material->youtubeEmbedUrl())
                                                    <div class="mt-3 aspect-video overflow-hidden rounded-lg">
                                                        <iframe src="{{ $material->youtubeEmbedUrl() }}" title="{{ $material->title }}" class="h-full w-full" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
                                                    </div>
                                                @else
                                                    <a href="{{ $material->content }}" target="_blank" rel="noopener noreferrer" class="mt-3 block rounded-lg border border-gray-200 p-3 text-sm text-brand-600 hover:bg-gray-100 dark:border-gray-700 dark:text-brand-400 dark:hover:bg-white/5">Buka video di tab baru ↗</a>
                                                @endif
                                                <a href="{{ $material->content }}" target="_blank" rel="noopener noreferrer" class="mt-2 inline-flex text-sm font-medium text-brand-500 hover:underline">Buka di Tab Baru</a>
                                            @elseif ($material->material_type === 'external_link' && $material->content)
                                                <a href="{{ $material->content }}" target="_blank" rel="noopener noreferrer" class="mt-3 block rounded-lg border border-gray-200 p-3 text-sm text-brand-600 hover:bg-gray-100 dark:border-gray-700 dark:text-brand-400 dark:hover:bg-white/5">Buka tautan eksternal ↗</a>
                                            @endif
                                            @if ($material->attachments->isNotEmpty())
                                                <ul class="mt-3 grid gap-2">
                                                    @foreach ($material->attachments as $attachment)
                                                        @if ($attachment->mediaFile)
                                                            <li class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-200 p-3 text-sm dark:border-gray-700">
                                                                <div>
                                                                    <p class="font-medium text-gray-800 dark:text-white/90">{{ $attachment->mediaFile->original_name }}</p>
                                                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                                                        @if ($attachment->mediaFile->size_bytes >= 1048576)
                                                                            {{ number_format($attachment->mediaFile->size_bytes / 1048576, 2) }} MB
                                                                        @else
                                                                            {{ number_format($attachment->mediaFile->size_bytes / 1024, 1) }} KB
                                                                        @endif
                                                                    </p>
                                                                </div>
                                                                <a href="{{ route('media.download', $attachment->mediaFile) }}" class="rounded-lg bg-brand-500 px-3 py-2 text-xs font-medium text-white hover:bg-brand-600">Unduh</a>
                                                                @if ($isContentManager)
                                                                    <form method="POST" action="{{ route('my-classes.materials.attachments.destroy', [$item, $material, $attachment->mediaFile]) }}">
                                                                        @csrf
                                                                        @method('DELETE')
                                                                        <button class="text-xs text-red-600 hover:underline">Hapus lampiran</button>
                                                                    </form>
                                                                @endif
                                                            </li>
                                                        @endif
                                                    @endforeach
                                                </ul>
                                            @endif
                                        </div>

                                        @if ($isContentManager)
                                            <div class="flex flex-wrap gap-2">
                                                @if ($material->status === 'draft')
                                                    <form method="POST" action="{{ route('my-classes.materials.publish', [$item, $material]) }}">@csrf<button class="rounded-lg bg-brand-500 px-3 py-2 text-xs text-white">Terbitkan</button></form>
                                                @elseif ($material->status === 'published')
                                                    <form method="POST" action="{{ route('my-classes.materials.unpublish', [$item, $material]) }}">@csrf<button class="rounded-lg border border-gray-300 px-3 py-2 text-xs dark:border-gray-700">Tarik</button></form>
                                                @endif
                                                @if ($material->status !== 'archived')
                                                    <form method="POST" action="{{ route('my-classes.materials.archive', [$item, $material]) }}">@csrf<button class="rounded-lg border border-amber-300 px-3 py-2 text-xs text-amber-800 dark:border-amber-700 dark:text-amber-300">Arsipkan</button></form>
                                                @endif
                                                <form method="POST" action="{{ route('my-classes.materials.destroy', [$item, $material]) }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button class="rounded-lg border border-red-300 px-3 py-2 text-xs text-red-700 dark:border-red-800 dark:text-red-300">Hapus</button>
                                                </form>
                                            </div>
                                        @endif
                                    </div>

                                    @if ($isContentManager)
                                        <details class="mt-4">
                                            <summary class="cursor-pointer text-sm font-medium text-brand-500">Edit materi / tambah lampiran</summary>
                                            <form method="POST" enctype="multipart/form-data" action="{{ route('my-classes.materials.update', [$item, $material]) }}" class="mt-3 grid gap-3 md:grid-cols-2">
                                                @csrf
                                                @method('PUT')
                                                <input type="hidden" name="course_section_id" value="{{ $section->id }}">
                                                <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Judul
                                                    <input name="title" value="{{ $material->title }}" required maxlength="200" class="rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900">
                                                </label>
                                                <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Tipe
                                                    <select name="material_type" required class="rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900">
                                                        @foreach (['text', 'file', 'video_link', 'external_link'] as $type)
                                                            <option value="{{ $type }}" @selected($material->material_type === $type)>{{ ucfirst(str_replace('_', ' ', $type)) }}</option>
                                                        @endforeach
                                                    </select>
                                                </label>
                                                <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300 md:col-span-2">Konten / URL
                                                    <textarea name="content" rows="3" class="rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900">{{ $material->content }}</textarea>
                                                </label>
                                                @if ($material->material_type === 'file')
                                                    <fieldset class="grid gap-2 text-sm text-gray-700 dark:text-gray-300 md:col-span-2">
                                                        <legend>Lampiran yang dipertahankan (maksimal 5)</legend>
                                                        @foreach ($material->attachments as $attachment)
                                                            @if ($attachment->mediaFile)
                                                                <label class="flex items-center gap-2">
                                                                    <input type="checkbox" name="keep_attachment_ids[]" value="{{ $attachment->media_file_id }}" checked>
                                                                    {{ $attachment->mediaFile->original_name }}
                                                                </label>
                                                            @endif
                                                        @endforeach
                                                        <input type="file" name="attachments[]" multiple accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.zip,.jpg,.jpeg,.png,.webp" class="text-sm">
                                                    </fieldset>
                                                @else
                                                    <input type="file" name="attachments[]" multiple class="text-sm md:col-span-2">
                                                @endif
                                                <button class="w-fit rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white">Simpan materi</button>
                                            </form>
                                        </details>
                                    @endif
                                </div>
                            @empty
                                <p class="text-sm text-gray-500 dark:text-gray-400">Belum ada materi pada bagian ini.</p>
                            @endforelse
                        </div>

                        @if ($isContentManager)
                            <details class="mt-4 rounded-lg border border-dashed border-gray-300 p-4 dark:border-gray-700">
                                <summary class="cursor-pointer text-sm font-medium text-brand-500">Tambah materi ke bagian ini</summary>
                                <form method="POST" enctype="multipart/form-data" action="{{ route('my-classes.materials.store', $item) }}" class="mt-3 grid gap-3 md:grid-cols-2">
                                    @csrf
                                    <input type="hidden" name="course_section_id" value="{{ $section->id }}">
                                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Judul
                                        <input name="title" required maxlength="200" class="rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900">
                                    </label>
                                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Tipe materi
                                        <select name="material_type" required class="rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900">
                                            <option value="text">Teks</option><option value="file">Berkas</option><option value="video_link">Tautan video</option><option value="external_link">Tautan eksternal</option>
                                        </select>
                                    </label>
                                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300 md:col-span-2">Konten / URL
                                        <textarea name="content" rows="3" class="rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900"></textarea>
                                    </label>
                                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300 md:col-span-2">Lampiran (wajib untuk tipe berkas, maksimal 5)
                                        <input type="file" name="attachments[]" multiple accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.zip,.jpg,.jpeg,.png,.webp">
                                    </label>
                                    <button class="w-fit rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white">Buat draf materi</button>
                                </form>
                            </details>
                        @endif
                    </article>
                @empty
                    <p class="py-4 text-sm text-gray-500 dark:text-gray-400">Belum ada bagian atau materi pembelajaran.</p>
                @endforelse
            </div>
        </section>

        @if ($isLecturer && ! $isStudentPreview)
            <section class="{{ $card }}">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Mahasiswa Terdaftar</h2>
                    <span class="text-sm text-gray-500 dark:text-gray-400">{{ $item->enrollments->count() }} peserta</span>
                </div>
                <div class="mt-4 overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-gray-200 text-xs text-gray-500 uppercase dark:border-gray-800 dark:text-gray-400">
                            <tr><th class="px-3 py-3 font-medium">NIM</th><th class="px-3 py-3 font-medium">Nama</th><th class="px-3 py-3 font-medium">Status</th></tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @forelse ($item->enrollments as $enrollment)
                                <tr>
                                    <td class="px-3 py-3 text-gray-700 dark:text-gray-300">{{ $enrollment->student->nim }}</td>
                                    <td class="px-3 py-3 font-medium text-gray-800 dark:text-white/90">{{ $enrollment->student->full_name }}</td>
                                    <td class="px-3 py-3 text-gray-700 dark:text-gray-300">{{ ucfirst($enrollment->status) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">Belum ada mahasiswa terdaftar.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        <a href="{{ route('my-classes.index') }}" class="inline-flex text-sm text-gray-500 hover:text-gray-700 dark:text-gray-400">← Kembali ke Kelas Saya</a>
    </div>
@endsection
