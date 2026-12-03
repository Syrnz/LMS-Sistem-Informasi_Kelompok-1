@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
        $studentLabels = [
            'belum_dikumpulkan' => 'Belum dikumpulkan',
            'dikumpulkan' => 'Dikumpulkan',
            'terlambat' => 'Terlambat',
            'dinilai' => 'Dinilai',
        ];
    @endphp
    <div class="space-y-6">
        <x-common.page-breadcrumb :pageTitle="$title" />
        @include('admin.academic._flash')

        <section class="{{ $card }}">
            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">{{ $isStudent ? 'Tugas dari seluruh kelas saya' : 'Tugas yang perlu dinilai' }}</h2>
            <div class="mt-4 grid gap-3">
                @forelse ($items as $assignment)
                    @php
                        $offering = $assignment->section->courseOffering;
                    @endphp
                    <article class="rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h3 class="font-semibold text-gray-800 dark:text-white/90">{{ $assignment->title }}</h3>
                                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                    {{ $offering->course->code }} · {{ $offering->course->name }} · Kelas {{ $offering->class_code }} · {{ $assignment->section->title }}
                                </p>
                                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                    Tenggat: {{ $assignment->due_at?->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') ?? 'Tidak ditentukan' }} WIB
                                </p>
                                @if ($isStudent && $assignment->due_at)
                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                        {{ now()->lessThan($assignment->due_at) ? 'Sisa waktu: '.now()->locale('id')->diffForHumans($assignment->due_at) : 'Tenggat telah terlewati' }}
                                    </p>
                                @endif
                            </div>
                            @if ($isStudent)
                                <span class="rounded-full bg-gray-100 px-3 py-1 text-xs text-gray-700 dark:bg-white/10 dark:text-gray-300">{{ $studentLabels[$assignment->student_status] ?? 'Belum dikumpulkan' }}</span>
                            @else
                                <span class="rounded-full bg-amber-100 px-3 py-1 text-xs text-amber-800 dark:bg-amber-900/30 dark:text-amber-200">{{ $assignment->pending_grading_count }} belum dinilai</span>
                            @endif
                        </div>
                        <div class="mt-3 flex flex-wrap gap-3">
                            @if ($isStudent)
                                <a href="{{ route('my-classes.assignments.show', [$offering, $assignment]) }}" class="text-sm font-medium text-brand-600 hover:underline dark:text-brand-400">Lihat detail dan kumpulkan</a>
                            @else
                                <a href="{{ route('my-classes.submissions.index', [$offering, $assignment]) }}" class="text-sm font-medium text-brand-600 hover:underline dark:text-brand-400">Buka penilaian</a>
                            @endif
                            <a href="{{ route('my-classes.show', $offering) }}" class="text-sm font-medium text-brand-600 hover:underline dark:text-brand-400">Buka kelas</a>
                        </div>
                    </article>
                @empty
                    <p class="py-8 text-center text-sm text-gray-500 dark:text-gray-400">{{ $isStudent ? 'Tidak ada tugas yang tersedia.' : 'Tidak ada tugas yang perlu dinilai.' }}</p>
                @endforelse
            </div>
            @if ($items->hasPages())
                <div class="mt-4">{{ $items->links() }}</div>
            @endif
        </section>
    </div>
@endsection
