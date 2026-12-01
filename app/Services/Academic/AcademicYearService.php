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

/**
 * Invarian yang dijaga di sini (dan oleh indeks unik parsial di database):
 *  - paling banyak satu tahun akademik aktif;
 *  - semester aktif selalu milik tahun akademik yang aktif.
 */
class AcademicYearService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function paginate(array $filters, int $perPage = 15): LengthAwarePaginator
    {
        return AcademicYear::query()
            ->withCount('semesters')
            ->when(! empty($filters['q']), fn ($q) => $q->where('name', 'like', '%'.trim($filters['q']).'%'))
            ->orderByDesc('start_date')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function create(array $data, User $actor): AcademicYear
    {
        return DB::transaction(function () use ($data, $actor) {
            $year = AcademicYear::create(Arr::only($data, ['name', 'start_date', 'end_date']) + ['is_active' => false]);

            if ($data['is_active'] ?? false) {
                $this->makeActive($year);
            }

            $this->audit->log('academic_year.created', 'academic', $year, null, $this->snapshot($year->refresh()), $actor->id);

            return $year;
        });
    }

    public function update(AcademicYear $year, array $data, User $actor): AcademicYear
    {
        return DB::transaction(function () use ($year, $data, $actor) {
            $old = $this->snapshot($year);

            $this->guardDateRange($year, $data);

            $wantsActive = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $year->is_active;
            $nameChanged = isset($data['name']) && $data['name'] !== $year->name;

            $year->fill(Arr::only($data, ['name', 'start_date', 'end_date']))->save();

            if ($nameChanged) {
                // Nama semester diturunkan dari nama tahun akademik ("Ganjil 2025/2026").
                $year->semesters()->get()->each(fn (Semester $s) => $s->update(['name' => ucfirst($s->code).' '.$year->name]));
            }

            if ($wantsActive) {
                $this->makeActive($year);
            } elseif ($year->is_active) {
                $this->deactivate($year);
            }

            $this->audit->log('academic_year.updated', 'academic', $year, $old, $this->snapshot($year->refresh()), $actor->id);

            return $year;
        });
    }

    public function activate(AcademicYear $year, User $actor): AcademicYear
    {
        return DB::transaction(function () use ($year, $actor) {
            $old = $this->snapshot($year);

            $this->makeActive($year);

            $this->audit->log('academic_year.activated', 'academic', $year, $old, $this->snapshot($year->refresh()), $actor->id);

            return $year;
        });
    }

    public function delete(AcademicYear $year, User $actor): void
    {
        $count = $year->semesters()->count();

        if ($count > 0) {
            throw ValidationException::withMessages([
                'academic_year' => "Tahun akademik {$year->name} masih memiliki {$count} semester. Hapus semesternya lebih dulu.",
            ]);
        }

        $old = $this->snapshot($year);
        $year->delete();

        $this->audit->log('academic_year.deleted', 'academic', $year, $old, null, $actor->id);
    }

    /**
     * Jadikan $year satu-satunya tahun aktif. Dipakai juga oleh SemesterService.
     * Urutannya penting: yang lain dinonaktifkan dulu sebelum yang ini diaktifkan (indeks unik parsial).
     */
    public function makeActive(AcademicYear $year): void
    {
        Semester::query()->where('is_active', true)->where('academic_year_id', '!=', $year->id)->update(['is_active' => false]);
        AcademicYear::query()->where('is_active', true)->whereKeyNot($year->id)->update(['is_active' => false]);

        if (! $year->is_active) {
            $year->update(['is_active' => true]);
        }
    }

    /** Menonaktifkan tahun akademik ikut menonaktifkan semesternya. */
    private function deactivate(AcademicYear $year): void
    {
        Semester::query()->where('academic_year_id', $year->id)->update(['is_active' => false]);
        $year->update(['is_active' => false]);
    }

    /** Rentang tanggal baru tidak boleh mengeluarkan semester yang sudah ada dari tahun akademik ini. */
    private function guardDateRange(AcademicYear $year, array $data): void
    {
        if (! isset($data['start_date']) && ! isset($data['end_date'])) {
            return;
        }

        $start = $data['start_date'] ?? $year->start_date->toDateString();
        $end = $data['end_date'] ?? $year->end_date->toDateString();

        $outside = $year->semesters()
            ->where(fn ($q) => $q->whereDate('start_date', '<', $start)->orWhereDate('end_date', '>', $end))
            ->exists();

        if ($outside) {
            throw ValidationException::withMessages([
                'start_date' => 'Rentang tanggal tidak boleh mengeluarkan semester yang sudah ada dari tahun akademik ini.',
            ]);
        }
    }

    private function snapshot(AcademicYear $year): array
    {
        return [
            'name' => $year->name,
            'start_date' => $year->start_date?->toDateString(),
            'end_date' => $year->end_date?->toDateString(),
            'is_active' => $year->is_active,
        ];
    }
}
