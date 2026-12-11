@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
        $input = 'h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 py-2.5 text-sm text-gray-800 focus:border-brand-300 focus:ring-3 focus:ring-brand-500/10 focus:outline-hidden dark:border-gray-700 dark:bg-gray-900 dark:text-white/90';
        $label = 'mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-400';
        $fmt = fn ($value) => number_format((float) $value, 2, ',', '.');
        $editable = $canManage && ! $summary['is_locked'];
        $progress = max(0, min(100, $summary['total_weight']));
    @endphp
    <div class="space-y-6">
        <x-common.page-breadcrumb :pageTitle="$title" />
        @include('admin.academic._flash')

        <section class="{{ $card }}">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p class="text-sm font-medium text-brand-500">{{ $item->course->code }} · Kelas {{ $item->class_code }}</p>
                    <h1 class="mt-1 text-xl font-semibold text-gray-800 dark:text-white/90">Komponen penilaian — {{ $item->course->name }}</h1>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $item->semester->name }} {{ $item->semester->academicYear?->name }}</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('my-classes.gradebook.show', $item) }}" class="rounded-lg bg-brand-500 px-3 py-2 text-sm font-medium text-white hover:bg-brand-600">Buku nilai</a>
                    <a href="{{ route('my-classes.show', $item) }}" class="rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300">Kembali ke kelas</a>
                </div>
            </div>

            <div class="mt-5">
                <div class="flex items-center justify-between text-sm">
                    <span class="font-medium text-gray-800 dark:text-white/90">Total bobot: {{ $fmt($summary['total_weight']) }}% dari 100%</span>
                    @if ($summary['is_complete'])
                        <span class="rounded-full bg-green-50 px-3 py-1 text-xs font-medium text-green-700 dark:bg-green-500/10 dark:text-green-400">Lengkap</span>
                    @else
                        <span class="rounded-full bg-amber-50 px-3 py-1 text-xs font-medium text-amber-800 dark:bg-amber-500/10 dark:text-amber-300">Sisa {{ $fmt($summary['remaining_weight']) }}%</span>
                    @endif
                </div>
                <div class="mt-2 h-2 w-full rounded-full bg-gray-100 dark:bg-white/10">
                    <div class="h-2 rounded-full bg-brand-500" style="width: {{ $progress }}%"></div>
                </div>
                <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">Total bobot harus tepat 100% sebelum nilai akhir dapat dipublikasikan.</p>
            </div>

            @if ($summary['is_locked'])
                <div class="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300">
                    Nilai akhir kelas ini sudah dipublikasikan, sehingga komponen penilaian tidak dapat diubah.
                </div>
            @elseif (! $canManage)
                <div class="mt-4 rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-600 dark:border-gray-800 dark:bg-white/5 dark:text-gray-400">
                    Anda dapat melihat komponen penilaian, tetapi tidak dapat mengubahnya.
                </div>
            @endif
        </section>

        <section class="{{ $card }}">
            <h2 class="font-semibold text-gray-800 dark:text-white/90">Daftar komponen</h2>

            @forelse ($items as $component)
                @php
                    $linked = $component->assignment_id !== null || $component->quiz_id !== null;
                    $sourceLabel = $component->assignment_id !== null
                        ? 'Tugas: '.($component->assignment?->title ?? '—')
                        : ($component->quiz_id !== null ? 'Kuis: '.($component->quiz?->title ?? '—') : 'Nilai manual');
                @endphp
                <div class="mt-4 rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="font-medium text-gray-800 dark:text-white/90">{{ $component->name }}</p>
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                {{ $categoryLabels[$component->category] ?? $component->category }} · {{ $sourceLabel }} · Nilai maks. {{ $fmt($component->max_score) }}
                            </p>
                        </div>
                        <span class="rounded-full bg-gray-100 px-3 py-1 text-sm font-semibold text-gray-800 dark:bg-white/10 dark:text-white/90">{{ $fmt($component->weight) }}%</span>
                    </div>
                    @unless ($linked)
                        <a href="{{ route('my-classes.assessment-items.scores.edit', [$item, $component]) }}" class="mt-3 inline-flex text-sm font-medium text-brand-500 hover:text-brand-600">Isi nilai mahasiswa</a>
                    @endunless

                    @if ($editable)
                        <details class="mt-3">
                            <summary class="cursor-pointer text-sm font-medium text-brand-500">Ubah</summary>
                            <form method="POST" action="{{ route('my-classes.assessment-items.update', [$item, $component]) }}" class="mt-3 grid gap-4 md:grid-cols-2">
                                @csrf
                                @method('PUT')
                                <label class="block">
                                    <span class="{{ $label }}">Nama komponen</span>
                                    <input name="name" value="{{ $component->name }}" required maxlength="150" class="{{ $input }}">
                                </label>
                                <label class="block">
                                    <span class="{{ $label }}">Bobot (%)</span>
                                    <input name="weight" type="number" step="0.01" min="0.01" max="100" value="{{ $component->weight }}" required class="{{ $input }}">
                                </label>
                                @unless ($linked)
                                    <label class="block">
                                        <span class="{{ $label }}">Kategori</span>
                                        <select name="category" class="{{ $input }}">
                                            @foreach ($categoryLabels as $value => $text)
                                                <option value="{{ $value }}" @selected($component->category === $value)>{{ $text }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <label class="block">
                                        <span class="{{ $label }}">Nilai maksimum</span>
                                        <input name="max_score" type="number" step="0.01" min="0.01" value="{{ $component->max_score }}" class="{{ $input }}">
                                    </label>
                                @endunless
                                <div class="md:col-span-2">
                                    <button class="h-10 rounded-lg bg-brand-500 px-4 text-sm font-medium text-white hover:bg-brand-600">Simpan perubahan</button>
                                </div>
                            </form>
                            <form method="POST" action="{{ route('my-classes.assessment-items.destroy', [$item, $component]) }}" class="mt-3" onsubmit="return confirm('Hapus komponen ini?')">
                                @csrf
                                @method('DELETE')
                                <button class="rounded-lg border border-red-300 px-3 py-2 text-sm text-red-700 dark:border-red-500/40 dark:text-red-400">Hapus komponen</button>
                            </form>
                        </details>
                    @endif
                </div>
            @empty
                <p class="mt-4 rounded-lg bg-gray-50 px-4 py-6 text-center text-sm text-gray-500 dark:bg-white/5 dark:text-gray-400">
                    Belum ada komponen penilaian. @if ($editable) Tambahkan komponen pertama di bawah. @endif
                </p>
            @endforelse
        </section>

        @if ($editable)
            <section class="{{ $card }}">
                <h2 class="font-semibold text-gray-800 dark:text-white/90">Tambah komponen</h2>
                <form method="POST" action="{{ route('my-classes.assessment-items.store', $item) }}" class="mt-4 grid gap-4 md:grid-cols-2">
                    @csrf
                    <label class="block">
                        <span class="{{ $label }}">Nama komponen <span class="text-error-500">*</span></span>
                        <input name="name" value="{{ old('name') }}" required maxlength="150" placeholder="Mis. UTS, Tugas 1, Kuis Bab 2" class="{{ $input }}">
                    </label>
                    <label class="block">
                        <span class="{{ $label }}">Bobot (%) <span class="text-error-500">*</span></span>
                        <input name="weight" type="number" step="0.01" min="0.01" max="100" value="{{ old('weight') }}" required placeholder="Sisa {{ $fmt($summary['remaining_weight']) }}" class="{{ $input }}">
                    </label>
                    <label class="block md:col-span-2">
                        <span class="{{ $label }}">Sumber nilai</span>
                        <select name="source" class="{{ $input }}">
                            <option value="">Manual (nilai diisi dosen)</option>
                            @if (count($sources['assignments']) > 0)
                                <optgroup label="Tugas">
                                    @foreach ($sources['assignments'] as $assignment)
                                        <option value="assignment:{{ $assignment['id'] }}" @selected(old('source') === 'assignment:'.$assignment['id'])>{{ $assignment['title'] }} (maks. {{ $fmt($assignment['max_score']) }})</option>
                                    @endforeach
                                </optgroup>
                            @endif
                            @if (count($sources['quizzes']) > 0)
                                <optgroup label="Kuis">
                                    @foreach ($sources['quizzes'] as $quiz)
                                        <option value="quiz:{{ $quiz['id'] }}" @selected(old('source') === 'quiz:'.$quiz['id'])>{{ $quiz['title'] }} (maks. {{ $fmt($quiz['max_score']) }})</option>
                                    @endforeach
                                </optgroup>
                            @endif
                        </select>
                        <span class="mt-1.5 block text-xs text-gray-500 dark:text-gray-400">Pilih tugas atau kuis agar nilainya diambil otomatis. Pilih "Manual" untuk UTS, UAS, partisipasi, dan sejenisnya.</span>
                    </label>
                    <label class="block">
                        <span class="{{ $label }}">Kategori (komponen manual)</span>
                        <select name="category" class="{{ $input }}">
                            @foreach ($categoryLabels as $value => $text)
                                <option value="{{ $value }}" @selected(old('category', 'other') === $value)>{{ $text }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block">
                        <span class="{{ $label }}">Nilai maksimum (komponen manual)</span>
                        <input name="max_score" type="number" step="0.01" min="0.01" value="{{ old('max_score', 100) }}" class="{{ $input }}">
                    </label>
                    <div class="md:col-span-2">
                        <button class="h-11 rounded-lg bg-brand-500 px-5 text-sm font-medium text-white hover:bg-brand-600">Tambah komponen</button>
                    </div>
                </form>
            </section>
        @endif
    </div>
@endsection
