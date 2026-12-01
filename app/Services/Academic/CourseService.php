<?php

namespace App\Services\Academic;

use App\Models\Course;
use App\Models\StudyProgram;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CourseService
{
    private const FIELDS = ['study_program_id', 'code', 'name', 'credits', 'description', 'is_active'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AcademicScopeService $scope,
    ) {}

    public function paginate(array $filters, User $actor, int $perPage = 15): LengthAwarePaginator
    {
        $query = $this->scope->constrainCourses(Course::query(), $actor)
            ->with('studyProgram')
            ->withCount('offerings');

        if (! empty($filters['study_program_id'])) {
            $this->scope->assertStudyProgramAccess($actor, $filters['study_program_id']);
            $query->where('study_program_id', $filters['study_program_id']);
        }

        return $query
            ->when(! empty($filters['q']), function ($query) use ($filters) {
                $term = '%'.mb_strtolower(trim($filters['q'])).'%';
                $query->where(fn ($q) => $q
                    ->whereRaw('lower(code) like ?', [$term])
                    ->orWhereRaw('lower(name) like ?', [$term]));
            })
            ->orderBy('code')
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function studyPrograms(User $actor)
    {
        return StudyProgram::query()
            ->when(! $actor->hasRole('super_admin'), fn ($query) => $query->whereIn('id', $this->scope->studyProgramIds($actor)))
            ->orderBy('code')
            ->get(['id', 'code', 'name']);
    }

    public function create(array $data, User $actor): Course
    {
        return DB::transaction(function () use ($data, $actor) {
            $this->scope->assertStudyProgramAccess($actor, $data['study_program_id']);

            $course = Course::create(Arr::only($data, self::FIELDS) + ['is_active' => true]);
            $this->audit->log('course.created', 'academic', $course, null, $this->snapshot($course), $actor->id);

            return $course;
        });
    }

    public function update(Course $course, array $data, User $actor): Course
    {
        return DB::transaction(function () use ($course, $data, $actor) {
            $course = Course::query()->lockForUpdate()->findOrFail($course->id);
            $this->scope->assertCourseAccess($actor, $course);
            $old = $this->snapshot($course);

            $studyProgramId = $data['study_program_id'] ?? $course->study_program_id;
            $code = $data['code'] ?? $course->code;
            $identityChanged = $studyProgramId !== $course->study_program_id || $code !== $course->code;

            if ($identityChanged && $course->offerings()->exists()) {
                throw ValidationException::withMessages([
                    'code' => 'Program studi dan kode mata kuliah tidak dapat diubah karena sudah memiliki kelas perkuliahan.',
                ]);
            }

            $this->scope->assertStudyProgramAccess($actor, $studyProgramId);
            $course->fill(Arr::only($data, self::FIELDS))->save();
            $this->audit->log('course.updated', 'academic', $course, $old, $this->snapshot($course->refresh()), $actor->id);

            return $course;
        });
    }

    public function delete(Course $course, User $actor): void
    {
        DB::transaction(function () use ($course, $actor) {
            $course = Course::query()->lockForUpdate()->findOrFail($course->id);
            $this->scope->assertCourseAccess($actor, $course);

            if ($course->offerings()->exists()) {
                throw ValidationException::withMessages([
                    'course' => "Mata kuliah {$course->code} sudah memiliki kelas perkuliahan dan tidak dapat dihapus.",
                ]);
            }

            $old = $this->snapshot($course);
            $course->delete();
            $this->audit->log('course.deleted', 'academic', $course, $old, null, $actor->id);
        });
    }

    public function ensureAccess(Course $course, User $actor): void
    {
        $this->scope->assertCourseAccess($actor, $course);
    }

    private function snapshot(Course $course): array
    {
        return Arr::only($course->getAttributes(), self::FIELDS);
    }
}
