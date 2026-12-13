@php
    $tabs = [
        'summary' => ['label' => 'Ringkasan', 'route' => 'reports.summary'],
        'offerings' => ['label' => 'Rekap per Kelas', 'route' => 'reports.offerings'],
        'at-risk-students' => ['label' => 'Mahasiswa Berisiko', 'route' => 'reports.at-risk-students'],
        'lecturer-workload' => ['label' => 'Beban Dosen', 'route' => 'reports.lecturer-workload'],
    ];
    $baseQuery = array_filter([
        'semester_id' => $filter->semesterId,
        'study_program_id' => $query['study_program_id'] ?? null,
    ]);
    $showSearch = $tab === 'offerings';
    $exportQuery = array_filter($baseQuery + ['q' => $filter->search]);
@endphp

<section class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3">
    <div class="flex flex-wrap gap-2 border-b border-gray-200 pb-4 dark:border-gray-800">
        @foreach ($tabs as $key => $item)
            <a href="{{ route($item['route'], $baseQuery) }}"
                @class([
                    'rounded-lg px-3 py-2 text-sm font-medium',
                    'bg-brand-500 text-white' => $tab === $key,
                    'text-gray-600 hover:bg-gray-100 dark:text-gray-400 dark:hover:bg-white/5' => $tab !== $key,
                ])>{{ $item['label'] }}</a>
        @endforeach
    </div>

    <form method="GET" action="{{ route($tabs[$tab]['route']) }}" class="mt-4 flex flex-wrap items-end gap-3">
        <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">
            Semester
            <select name="semester_id" class="h-10 min-w-48 rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                @foreach ($options['semesters'] as $semester)
                    <option value="{{ $semester->id }}" @selected($semester->id === $filter->semesterId)>{{ $semester->name }}{{ $semester->is_active ? ' (aktif)' : '' }}</option>
                @endforeach
            </select>
        </label>

        @if ($options['programs']->count() > 1)
            <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">
                Program studi
                <select name="study_program_id" class="h-10 min-w-48 rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
                    <option value="">Semua program studi</option>
                    @foreach ($options['programs'] as $program)
                        <option value="{{ $program->id }}" @selected($program->id === $filter->studyProgramId)>{{ $program->code }} - {{ $program->name }}</option>
                    @endforeach
                </select>
            </label>
        @endif

        @if ($showSearch)
            <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">
                Cari kode atau mata kuliah
                <input name="q" value="{{ $filter->search }}" maxlength="150" class="h-10 min-w-56 rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
            </label>
        @endif

        <button class="h-10 rounded-lg bg-gray-800 px-4 text-sm font-medium text-white hover:bg-gray-700 dark:bg-white/10">Terapkan</button>
        <a href="{{ route('reports.export', ['report' => $tab] + $exportQuery) }}" class="inline-flex h-10 items-center rounded-lg bg-brand-500 px-4 text-sm font-medium text-white hover:bg-brand-600">Unduh CSV</a>
    </form>

    @if ($filter->semester === null)
        <p class="mt-4 text-sm text-gray-500 dark:text-gray-400">Belum ada semester terdaftar.</p>
    @endif
</section>
