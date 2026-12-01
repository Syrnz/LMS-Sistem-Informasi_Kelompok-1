<?php

namespace App\Services\Academic;

use App\Models\AcademicYear;
use App\Models\Semester;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SemesterService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AcademicYearService $years,
    ) {}

    public function paginate(array $filters, int $perPage = 15): LengthAwarePaginator
    {
        return Semester::query()
            ->with('academicYear')
            ->when(! empty($filters['academic_year_id']), fn ($q) => $q->where('academic_year_id', $filters['academic_year_id']))
            ->orderByDesc('start_date')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function create(array $data, User $actor): Semester
    {
        return DB::transaction(function () use ($data, $actor) {
            $year = AcademicYear::findOrFail($data['academic_year_id']);

            $semester = Semester::create([
                'academic_year_id' => $year->id,
                'code' => $data['code'],
                'name' => $this->nameFor($data['code'], $year),
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
                'is_active' => false,
            ]);

            if ($data['is_active'] ?? false) {
                $this->makeActive($semester);
            }

            $this->audit->log('semester.created', 'academic', $semester, null, $this->snapshot($semester->refresh()), $actor->id);

            return $semester;
        });
    }

    public function update(Semester $semester, array $data, User $actor): Semester
    {
        return DB::transaction(function () use ($semester, $data, $actor) {
            $old = $this->snapshot($semester);

            $identityChanged = (isset($data['academic_year_id']) && $data['academic_year_id'] !== $semester->academic_year_id)
                || (isset($data['code']) && $data['code'] !== $semester->code);

            if ($identityChanged && $this->hasOfferings($semester)) {
                throw ValidationException::withMessages([
                    'code' => 'Tahun akademik dan jenis semester tidak dapat diubah karena sudah ada kelas perkuliahan.',
                ]);
            }

            $wantsActive = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $semester->is_active;

            $semester->fill(Arr::only($data, ['academic_year_id', 'code', 'start_date', 'end_date']));

            if ($identityChanged) {
                $semester->name = $this->nameFor($semester->code, AcademicYear::findOrFail($semester->academic_year_id));
            }

            $semester->save();

            if ($wantsActive) {
                $this->makeActive($semester);
            } elseif ($semester->is_active) {
                $semester->update(['is_active' => false]);
            }

            $this->audit->log('semester.updated', 'academic', $semester, $old, $this->snapshot($semester->refresh()), $actor->id);

            return $semester;
        });
    }

    public function activate(Semester $semester, User $actor): Semester
    {
        return DB::transaction(function () use ($semester, $actor) {
            $old = $this->snapshot($semester);

            $this->makeActive($semester);

            $this->audit->log('semester.activated', 'academic', $semester, $old, $this->snapshot($semester->refresh()), $actor->id);

            return $semester;
        });
    }

    public function delete(Semester $semester, User $actor): void
    {
        if ($this->hasOfferings($semester)) {
            throw ValidationException::withMessages([
                'semester' => "Semester {$semester->name} sudah memiliki kelas perkuliahan dan tidak dapat dihapus.",
            ]);
        }

        $old = $this->snapshot($semester);
        $semester->delete();

        $this->audit->log('semester.deleted', 'academic', $semester, $old, null, $actor->id);
    }

    /**
     * Jadikan $semester satu-satunya semester aktif, sekaligus mengaktifkan tahun akademiknya.
     * Semester lain dinonaktifkan lebih dulu (indeks unik parsial).
     */
    private function makeActive(Semester $semester): void
    {
        Semester::query()->where('is_active', true)->whereKeyNot($semester->id)->update(['is_active' => false]);

        $this->years->makeActive(AcademicYear::findOrFail($semester->academic_year_id));

        if (! $semester->is_active) {
            $semester->update(['is_active' => true]);
        }
    }

    private function hasOfferings(Semester $semester): bool
    {
        return DB::table('course_offerings')->where('semester_id', $semester->id)->exists();
    }

    private function nameFor(string $code, AcademicYear $year): string
    {
        return ucfirst($code).' '.$year->name;
    }

    private function snapshot(Semester $semester): array
    {
        return [
            'academic_year_id' => $semester->academic_year_id,
            'code' => $semester->code,
            'name' => $semester->name,
            'start_date' => $semester->start_date?->toDateString(),
            'end_date' => $semester->end_date?->toDateString(),
            'is_active' => $semester->is_active,
        ];
    }
}
