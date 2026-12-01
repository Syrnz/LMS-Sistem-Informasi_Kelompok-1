<?php

namespace App\Services\Academic;

use App\Models\StudyProgram;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StudyProgramService
{
    private const FIELDS = ['code', 'name', 'degree_level', 'faculty_name', 'description', 'is_active'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function paginate(array $filters, int $perPage = 15): LengthAwarePaginator
    {
        return StudyProgram::query()
            ->withCount(['students', 'lecturers'])
            ->when(! empty($filters['q']), function ($query) use ($filters) {
                $term = '%'.mb_strtolower(trim($filters['q'])).'%';
                $query->where(fn ($q) => $q
                    ->whereRaw('lower(code) like ?', [$term])
                    ->orWhereRaw('lower(name) like ?', [$term]));
            })
            ->when(
                isset($filters['is_active']) && $filters['is_active'] !== '',
                fn ($query) => $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN)),
            )
            ->orderBy('code')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function create(array $data, User $actor): StudyProgram
    {
        $program = StudyProgram::create(Arr::only($data, self::FIELDS) + ['is_active' => true]);

        $this->audit->log('study_program.created', 'academic', $program, null, $this->snapshot($program), $actor->id);

        return $program;
    }

    public function update(StudyProgram $program, array $data, User $actor): StudyProgram
    {
        $old = $this->snapshot($program);

        $program->fill(Arr::only($data, self::FIELDS))->save();

        $this->audit->log('study_program.updated', 'academic', $program, $old, $this->snapshot($program), $actor->id);

        return $program;
    }

    /** Prodi yang sudah dipakai tidak boleh dihapus (sarankan menonaktifkan). */
    public function delete(StudyProgram $program, User $actor): void
    {
        $usage = array_filter([
            'mahasiswa' => $program->students()->count(),
            'dosen' => $program->lecturers()->count(),
            'mata kuliah' => DB::table('courses')->where('study_program_id', $program->id)->count(),
            'admin/kaprodi' => DB::table('user_study_programs')->where('study_program_id', $program->id)->count(),
        ]);

        if ($usage !== []) {
            $detail = collect($usage)->map(fn (int $count, string $label) => "{$count} {$label}")->implode(', ');

            throw ValidationException::withMessages([
                'study_program' => "Prodi {$program->code} masih dipakai ({$detail}). Nonaktifkan saja, atau pindahkan datanya lebih dulu.",
            ]);
        }

        $old = $this->snapshot($program);
        $program->delete();

        $this->audit->log('study_program.deleted', 'academic', $program, $old, null, $actor->id);
    }

    private function snapshot(StudyProgram $program): array
    {
        return Arr::only($program->getAttributes(), self::FIELDS);
    }
}
