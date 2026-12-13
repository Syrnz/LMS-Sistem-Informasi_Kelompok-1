<?php

namespace App\Services\Learning;

use App\Models\GradeScaleEntry;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Skala nilai huruf (global). Batas bawah dan bobot angka dapat diubah Super Admin. */
class GradeScaleService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @return Collection<int, GradeScaleEntry> Urut dari batas bawah tertinggi. */
    public function entries(): Collection
    {
        return GradeScaleEntry::query()->orderByDesc('min_score')->orderBy('letter')->get();
    }

    /** Huruf untuk nilai 0–100: entri dengan batas bawah tertinggi yang masih <= nilai. */
    public function resolve(float $score): ?GradeScaleEntry
    {
        $score = max(0.0, min(100.0, $score));

        return $this->entries()->first(fn (GradeScaleEntry $entry) => $entry->min_score <= $score);
    }

    /**
     * @param  array<int, array{letter: string, min_score: float|int|string, grade_point: float|int|string}>  $rows
     * @return Collection<int, GradeScaleEntry>
     */
    public function update(array $rows, User $actor): Collection
    {
        if (! $actor->can('manage study programs')) {
            throw new AuthorizationException('Hanya Super Admin yang dapat mengubah skala nilai.');
        }

        $byLetter = $this->indexByLetter($rows);
        $this->assertConsistent($byLetter);

        DB::transaction(function () use ($byLetter, $actor) {
            $current = GradeScaleEntry::query()->lockForUpdate()->get()->keyBy('letter');
            $old = $this->snapshot($current->all());

            foreach ($byLetter as $letter => $row) {
                $entry = $current->get($letter) ?? new GradeScaleEntry(['letter' => $letter]);
                $entry->fill([
                    'min_score' => $row['min_score'],
                    'grade_point' => $row['grade_point'],
                ])->save();
            }

            $this->audit->log(
                'grade_scale.updated',
                'academic',
                null,
                $old,
                $this->snapshot($this->entries()->all()),
                $actor->id,
            );
        });

        return $this->entries();
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, array{min_score: float, grade_point: float}>
     */
    private function indexByLetter(array $rows): array
    {
        $indexed = [];

        foreach ($rows as $row) {
            $letter = (string) ($row['letter'] ?? '');

            if (! in_array($letter, GradeScaleEntry::LETTERS, true)) {
                throw ValidationException::withMessages(['entries' => "Huruf {$letter} tidak dikenal."]);
            }

            $indexed[$letter] = [
                'min_score' => round((float) $row['min_score'], 2),
                'grade_point' => round((float) $row['grade_point'], 2),
            ];
        }

        return $indexed;
    }

    /** @param  array<string, array{min_score: float, grade_point: float}>  $rows */
    private function assertConsistent(array $rows): void
    {
        $previousLetter = null;

        foreach (GradeScaleEntry::LETTERS as $letter) {
            if (! isset($rows[$letter])) {
                throw ValidationException::withMessages(['entries' => "Nilai huruf {$letter} wajib diisi."]);
            }

            if ($previousLetter !== null) {
                $above = $rows[$previousLetter];
                $current = $rows[$letter];

                if ($current['min_score'] >= $above['min_score']) {
                    throw ValidationException::withMessages([
                        'entries' => "Batas bawah {$letter} harus lebih kecil daripada batas bawah {$previousLetter}.",
                    ]);
                }

                if ($current['grade_point'] > $above['grade_point']) {
                    throw ValidationException::withMessages([
                        'entries' => "Bobot angka {$letter} tidak boleh lebih besar daripada {$previousLetter}.",
                    ]);
                }
            }

            $previousLetter = $letter;
        }

        if (abs($rows['E']['min_score']) > 0.00001) {
            throw ValidationException::withMessages([
                'entries' => 'Batas bawah huruf E harus 0 agar setiap nilai memiliki huruf.',
            ]);
        }
    }

    /**
     * @param  array<int|string, GradeScaleEntry>  $entries
     * @return array<string, array{min_score: float, grade_point: float}>
     */
    private function snapshot(array $entries): array
    {
        $snapshot = [];

        foreach ($entries as $entry) {
            $snapshot[$entry->letter] = [
                'min_score' => (float) $entry->min_score,
                'grade_point' => (float) $entry->grade_point,
            ];
        }

        return $snapshot;
    }
}
