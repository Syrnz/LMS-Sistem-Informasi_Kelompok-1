@if ($assignments)
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
        $input = 'mt-1 w-full rounded-lg border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white';
        $submissionsLabels = [
            'belum_dikumpulkan' => 'Belum dikumpulkan',
            'dikumpulkan' => 'Dikumpulkan',
            'terlambat' => 'Terlambat',
            'dinilai' => 'Dinilai',
        ];
    @endphp
    <section id="class-assignments" class="{{ $card }} scroll-mt-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Tugas</h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Tenggat ditampilkan dalam zona waktu WIB.</p>
            </div>
            @if ($assignments->isEmpty())
                <span class="text-sm text-gray-500 dark:text-gray-400">Belum ada tugas yang tersedia.</span>
            @endif
        </div>

        @if ($canManageAssignments)
            <form method="POST" action="{{ route($assignmentRoutePrefix.'.store', $item) }}" enctype="multipart/form-data" class="mt-5 grid gap-4 border-t border-gray-200 pt-5 md:grid-cols-2 dark:border-gray-800" x-data="{ type: 'both' }">
                @csrf
                <h3 class="font-medium text-gray-800 dark:text-white/90 md:col-span-2">Tambah tugas</h3>
                <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Bagian kelas
                    <select name="course_section_id" required class="{{ $input }}">
                        @foreach ($assignmentSections as $section)
                            <option value="{{ $section->id }}">{{ $section->title }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Judul
                    <input name="title" required maxlength="200" class="{{ $input }}">
                </label>
                <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Bentuk jawaban
                    <select name="submission_type" x-model="type" required class="{{ $input }}">
                        <option value="file">Berkas saja</option>
                        <option value="text">Teks saja</option>
                        <option value="both">Berkas dan teks</option>
                    </select>
                </label>
                <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Nilai maksimum
                    <input name="max_score" type="number" min="0.01" max="9999.99" step="0.01" value="100" required class="{{ $input }}">
                </label>
                <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Jumlah percobaan
                    <input name="max_attempts" type="number" min="1" max="{{ config('lms.assignments.max_attempts', 10) }}" value="1" required class="{{ $input }}">
                </label>
                <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Tenggat (WIB)
                    <input name="due_at" type="datetime-local" class="{{ $input }}">
                </label>
                <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Batas akhir mutlak (opsional, WIB)
                    <input name="close_at" type="datetime-local" class="{{ $input }}">
                </label>
                <input type="hidden" name="allow_late_submission" value="0">
                <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300 md:col-span-2">
                    <input type="checkbox" name="allow_late_submission" value="1" checked class="rounded border-gray-300">
                    Terima pengumpulan setelah tenggat hingga batas akhir mutlak
                </label>
                <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300 md:col-span-2">Instruksi
                    <textarea name="description" rows="4" class="{{ $input }}"></textarea>
                </label>
                <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300 md:col-span-2">Lampiran tugas (maks. 5 berkas, 25 MB per berkas)
                    <input name="attachments[]" type="file" multiple class="{{ $input }}">
                </label>
                <button class="w-fit rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white">Simpan sebagai draf</button>
            </form>
        @endif

        <div class="mt-5 grid gap-4">
            @foreach ($assignments as $assignment)
                @if ($isStudent)
                    <article class="rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h3 class="font-semibold text-gray-800 dark:text-white/90">{{ $assignment->title }}</h3>
                                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $assignment->section->title }} · Tenggat: {{ $assignment->due_at?->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') ?? 'Tidak ditentukan' }} WIB</p>
                                @if ($assignment->due_at)
                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                        {{ now()->lessThan($assignment->due_at) ? 'Sisa waktu: '.now()->locale('id')->diffForHumans($assignment->due_at) : 'Tenggat telah terlewati' }}
                                    </p>
                                @endif
                            </div>
                            <span class="rounded-full bg-gray-100 px-3 py-1 text-xs text-gray-700 dark:bg-white/10 dark:text-gray-300">{{ $submissionsLabels[$assignment->student_status ?? 'belum_dikumpulkan'] ?? 'Belum dikumpulkan' }}</span>
                        </div>
                        @if ($assignment->description)
                            <p class="mt-3 whitespace-pre-line text-sm text-gray-700 dark:text-gray-300">{{ $assignment->description }}</p>
                        @endif
                        @if ($assignment->attachments->isNotEmpty())
                            <ul class="mt-3 list-inside list-disc text-sm text-brand-600 dark:text-brand-400">
                                @foreach ($assignment->attachments as $attachment)
                                    @if ($attachment->mediaFile)
                                        <li><a href="{{ route('media.download', $attachment->mediaFile) }}" class="hover:underline">{{ $attachment->mediaFile->original_name }}</a></li>
                                    @endif
                                @endforeach
                            </ul>
                        @endif
                        <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">Nilai maksimum {{ number_format((float) $assignment->max_score, 2, ',', '.') }} · {{ $assignment->max_attempts }} percobaan</p>
                        <a href="{{ route('my-classes.assignments.show', [$item, $assignment]) }}" class="mt-3 inline-flex text-sm font-medium text-brand-600 hover:underline dark:text-brand-400">Lihat detail dan kumpulkan</a>
                    </article>
                @else
                    <article class="rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h3 class="font-semibold text-gray-800 dark:text-white/90">{{ $assignment->title }}</h3>
                                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $assignment->section->title }} · {{ $assignment->due_at?->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') ?? 'Tanpa tenggat' }} WIB · {{ ucfirst($assignment->status) }}</p>
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $assignment->submission_count }} pengumpulan · {{ $assignment->pending_grading_count ?? 0 }} belum dinilai</p>
                            </div>
                            @if ($canViewSubmissions)
                                <a href="{{ route($submissionRoutePrefix.'.index', [$item, $assignment]) }}" class="text-sm font-medium text-brand-600 hover:underline dark:text-brand-400">Lihat penilaian</a>
                            @endif
                            @if ($canManageAssignments)
                                <div class="flex gap-2">
                                    @if ($assignment->status === 'published')
                                        <form method="POST" action="{{ route($assignmentRoutePrefix.'.unpublish', [$item, $assignment]) }}">@csrf<button class="text-sm font-medium text-amber-700 hover:underline dark:text-amber-400">Tarik</button></form>
                                    @else
                                        <form method="POST" action="{{ route($assignmentRoutePrefix.'.publish', [$item, $assignment]) }}">@csrf<button class="text-sm font-medium text-brand-600 hover:underline">Terbitkan</button></form>
                                    @endif
                                    <form method="POST" action="{{ route($assignmentRoutePrefix.'.destroy', [$item, $assignment]) }}" onsubmit="return confirm('Hapus atau tutup tugas ini?')">@csrf @method('DELETE')<button class="text-sm font-medium text-red-600 hover:underline dark:text-red-400">Hapus</button></form>
                                </div>
                            @endif
                        </div>

                        @if ($canManageAssignments)
                            <details class="mt-4">
                                <summary class="cursor-pointer text-sm font-medium text-brand-600 dark:text-brand-400">Ubah tugas</summary>
                                <form method="POST" action="{{ route($assignmentRoutePrefix.'.update', [$item, $assignment]) }}" enctype="multipart/form-data" class="mt-4 grid gap-3 md:grid-cols-2">
                                    @csrf @method('PUT')
                                    @foreach ($assignment->attachments as $attachment)
                                        @if ($attachment->mediaFile)
                                            <input type="hidden" name="keep_attachment_ids[]" value="{{ $attachment->media_file_id }}">
                                        @endif
                                    @endforeach
                                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Bagian kelas
                                        <select name="course_section_id" required @disabled($assignment->submission_count > 0) class="{{ $input }}">
                                            @foreach ($assignmentSections as $section)
                                                <option value="{{ $section->id }}" @selected($assignment->course_section_id === $section->id)>{{ $section->title }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Judul
                                        <input name="title" value="{{ $assignment->title }}" required maxlength="200" class="{{ $input }}">
                                    </label>
                                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Bentuk jawaban
                                        <select name="submission_type" required @disabled($assignment->submission_count > 0) class="{{ $input }}">
                                            <option value="file" @selected($assignment->submission_type === 'file')>Berkas saja</option>
                                            <option value="text" @selected($assignment->submission_type === 'text')>Teks saja</option>
                                            <option value="both" @selected($assignment->submission_type === 'both')>Berkas dan teks</option>
                                        </select>
                                    </label>
                                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Nilai maksimum
                                        <input name="max_score" type="number" min="0.01" max="9999.99" step="0.01" value="{{ $assignment->max_score }}" required @disabled($assignment->submission_count > 0) class="{{ $input }}">
                                    </label>
                                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Jumlah percobaan
                                        <input name="max_attempts" type="number" min="1" max="{{ config('lms.assignments.max_attempts', 10) }}" value="{{ $assignment->max_attempts }}" required class="{{ $input }}">
                                    </label>
                                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Tenggat (WIB)
                                        <input name="due_at" type="datetime-local" value="{{ $assignment->due_at?->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i') }}" class="{{ $input }}">
                                    </label>
                                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Batas akhir mutlak (WIB)
                                        <input name="close_at" type="datetime-local" value="{{ $assignment->close_at?->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i') }}" class="{{ $input }}">
                                    </label>
                                    <input type="hidden" name="allow_late_submission" value="0">
                                    <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300 md:col-span-2">
                                        <input type="checkbox" name="allow_late_submission" value="1" @checked($assignment->allow_late_submission) class="rounded border-gray-300">
                                        Terima pengumpulan setelah tenggat hingga batas akhir mutlak
                                    </label>
                                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300 md:col-span-2">Instruksi
                                        <textarea name="description" rows="3" class="{{ $input }}">{{ $assignment->description }}</textarea>
                                    </label>
                                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300 md:col-span-2">Tambah lampiran (maks. 5 berkas, 25 MB per berkas)
                                        <input name="attachments[]" type="file" multiple class="{{ $input }}">
                                    </label>
                                    <button class="w-fit rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300">Simpan perubahan</button>
                                </form>
                            </details>
                        @endif
                    </article>
                @endif
            @endforeach
        </div>
        @if ($assignments->hasPages())
            <div class="mt-4">{{ $assignments->links() }}</div>
        @endif
    </section>
@endif
