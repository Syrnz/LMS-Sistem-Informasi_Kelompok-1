@extends('layouts.app')

@section('content')
    @php
        $editing = $item !== null;
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3 md:p-6';
        $selectedCourse = old('course_id', $item?->course_id);
        $selectedSemester = old('semester_id', $item?->semester_id);
    @endphp
    <div>
        <x-common.page-breadcrumb :pageTitle="$title" />
        @include('admin.academic._flash')

        <form method="POST" action="{{ $editing ? route('admin.course-offerings.update', $item) : route('admin.course-offerings.store') }}" class="space-y-6">
            @csrf
            @if ($editing) @method('PUT') @endif
            <div class="{{ $card }}">
                <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                    <x-form.select label="Mata kuliah" name="course_id" :required="true">
                        <option value="">Pilih mata kuliah</option>
                        @foreach ($courses as $course)
                            <option value="{{ $course->id }}" @selected($selectedCourse === $course->id)>{{ $course->code }} — {{ $course->name }}</option>
                        @endforeach
                    </x-form.select>
                    <x-form.select label="Semester" name="semester_id" :required="true">
                        <option value="">Pilih semester</option>
                        @foreach ($semesters as $semester)
                            <option value="{{ $semester->id }}" @selected($selectedSemester === $semester->id)>{{ $semester->name }} ({{ $semester->academicYear?->name }})</option>
                        @endforeach
                    </x-form.select>
                    <x-form.input label="Kode kelas" name="class_code" :value="$item?->class_code" :required="true" />
                    <x-form.input label="Kapasitas" name="capacity" type="number" min="1" :value="$item?->capacity" :required="true" />
                    <x-form.select label="Mode perkuliahan" name="delivery_mode" :required="true">
                        @foreach (['offline' => 'Luring', 'online' => 'Daring', 'hybrid' => 'Hybrid'] as $value => $label)
                            <option value="{{ $value }}" @selected(old('delivery_mode', $item?->delivery_mode ?? 'offline') === $value)>{{ $label }}</option>
                        @endforeach
                    </x-form.select>
                    <x-form.select label="Status kelas" name="status" :required="true">
                        @foreach (['draft' => 'Draft', 'active' => 'Aktif', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan'] as $value => $label)
                            <option value="{{ $value }}" @selected(old('status', $item?->status ?? 'draft') === $value)>{{ $label }}</option>
                        @endforeach
                    </x-form.select>
                </div>
            </div>
            <div class="flex items-center gap-3">
                <button class="h-11 rounded-lg bg-brand-500 px-5 text-sm font-medium text-white transition hover:bg-brand-600">{{ $editing ? 'Simpan perubahan' : 'Buat kelas' }}</button>
                <a href="{{ $editing ? route('admin.course-offerings.show', $item) : route('admin.course-offerings.index') }}" class="text-sm text-gray-500 hover:text-gray-700 dark:text-gray-400">Batal</a>
            </div>
        </form>
    </div>
@endsection
