<?php

namespace App\Services\Learning;

use App\Models\AssessmentItem;
use App\Models\CourseOffering;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Komponen penilaian per kelas (bobot total harus 100% sebelum nilai akhir dipublikasikan). */
class AssessmentItemService
{
    private const TOTAL_WEIGHT_CENTS = 10000;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @return array{
     *     items: Collection<int, AssessmentItem>,
     *     summary: array{total_weight: float, remaining_weight: float, is_complete: bool, is_locked: bool}
     * }
     */
    public function listForOffering(CourseOffering $offering, User $viewer): array
    {
        Gate::forUser($viewer)->authorize('viewSubmissions', $offering);

        $items = AssessmentItem::query()
            ->where('course_offering_id', $offering->id)
            ->with(['assignment:id,title', 'quiz:id,title'])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $totalCents = $items->sum(fn (AssessmentItem $item) => $this->cents($item->weight));

        return [
            'items' => $items,
            'summary' => [
                'total_weight' => $totalCents / 100,
                'remaining_weight' => max(0, self::TOTAL_WEIGHT_CENTS - $totalCents) / 100,
                'is_complete' => $totalCents === self::TOTAL_WEIGHT_CENTS,
                'is_locked' => $this->hasPublishedGrades($offering),
            ],
        ];
    }

    /**
     * Tugas dan kuis kelas ini yang belum menjadi sumber komponen mana pun.
     *
     * @return array{
     *     assignments: array<int, array{id: string, title: string, max_score: float, status: string}>,
     *     quizzes: array<int, array{id: string, title: string, max_score: float, status: string}>
     * }
     */
    public function linkableSources(CourseOffering $offering, User $viewer): array
    {
        Gate::forUser($viewer)->authorize('viewSubmissions', $offering);

        $usedAssignments = AssessmentItem::query()->whereNotNull('assignment_id')->pluck('assignment_id')->all();
        $usedQuizzes = AssessmentItem::query()->whereNotNull('quiz_id')->pluck('quiz_id')->all();

        $assignments = $offering->assignments()
            ->whereNotIn('assignments.id', $usedAssignments)
            ->orderBy('assignments.title')
            ->get()
            ->map(fn ($assignment) => [
                'id' => $assignment->id,
                'title' => $assignment->title,
                'max_score' => (float) $assignment->max_score,
                'status' => $assignment->status,
            ])->values()->all();

        $quizModels = $offering->quizzes()
            ->whereNotIn('quizzes.id', $usedQuizzes)
            ->orderBy('quizzes.title')
            ->get();

        $totals = $quizModels->isEmpty() ? [] : DB::table('quiz_questions')
            ->whereIn('quiz_id', $quizModels->pluck('id')->all())
            ->groupBy('quiz_id')
            ->selectRaw('quiz_id, SUM(points) as total_points')
            ->pluck('total_points', 'quiz_id')
            ->all();

        $quizzes = $quizModels->map(fn ($quiz) => [
            'id' => $quiz->id,
            'title' => $quiz->title,
            'max_score' => (float) ($totals[$quiz->id] ?? 0),
            'status' => $quiz->status,
        ])->values()->all();

        return ['assignments' => $assignments, 'quizzes' => $quizzes];
    }

    /** @param  array<string, mixed>  $data */
    public function create(CourseOffering $offering, array $data, User $actor): AssessmentItem
    {
        Gate::forUser($actor)->authorize('manageGrading', $offering);

        return DB::transaction(function () use ($offering, $data, $actor) {
            $offering = CourseOffering::query()->lockForUpdate()->findOrFail($offering->id);
            Gate::forUser($actor)->authorize('manageGrading', $offering);
            $this->assertEditable($offering);

            $name = trim((string) $data['name']);
            $this->assertNameFree($offering, $name, null);
            $source = $this->resolveSource($offering, $data);
            $weight = round((float) $data['weight'], 2);
            $this->assertWeightFits($offering, $weight, null);

            $item = AssessmentItem::create([
                'course_offering_id' => $offering->id,
                'name' => $name,
                'weight' => $weight,
            ] + $source);

            $this->audit->log('assessment_item.created', 'academic', $item, null, $this->snapshot($item), $actor->id);

            return $item->load(['assignment:id,title', 'quiz:id,title']);
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(AssessmentItem $item, array $data, User $actor): AssessmentItem
    {
        $offering = CourseOffering::query()->findOrFail($item->course_offering_id);
        Gate::forUser($actor)->authorize('manageGrading', $offering);

        return DB::transaction(function () use ($item, $data, $actor) {
            $offering = CourseOffering::query()->lockForUpdate()->findOrFail($item->course_offering_id);
            Gate::forUser($actor)->authorize('manageGrading', $offering);
            $this->assertEditable($offering);

            $item = AssessmentItem::query()->lockForUpdate()->findOrFail($item->id);
            $old = $this->snapshot($item);
            $changes = [];

            if (array_key_exists('name', $data)) {
                $name = trim((string) $data['name']);
                $this->assertNameFree($offering, $name, $item->id);
                $changes['name'] = $name;
            }

            if (array_key_exists('weight', $data)) {
                $weight = round((float) $data['weight'], 2);
                $this->assertWeightFits($offering, $weight, $item->id);
                $changes['weight'] = $weight;
            }

            $linked = $item->assignment_id !== null || $item->quiz_id !== null;
            $wantsCategory = ($data['category'] ?? null) !== null;
            $wantsMaxScore = ($data['max_score'] ?? null) !== null;

            if ($linked && ($wantsCategory || $wantsMaxScore)) {
                throw ValidationException::withMessages([
                    'category' => 'Kategori dan nilai maksimum komponen dari tugas/kuis mengikuti sumbernya.',
                ]);
            }

            if (! $linked) {
                if ($wantsCategory) {
                    $changes['category'] = $this->assertCategory((string) $data['category']);
                }

                if ($wantsMaxScore) {
                    $maxScore = round((float) $data['max_score'], 2);

                    if ($maxScore !== round((float) $item->max_score, 2) && $this->hasScores($item)) {
                        throw ValidationException::withMessages([
                            'max_score' => 'Nilai maksimum tidak dapat diubah karena komponen sudah memiliki nilai.',
                        ]);
                    }

                    $changes['max_score'] = $maxScore;
                }
            }

            $item->update($changes);
            $item->refresh()->load(['assignment:id,title', 'quiz:id,title']);
            $this->audit->log('assessment_item.updated', 'academic', $item, $old, $this->snapshot($item), $actor->id);

            return $item;
        });
    }

    public function delete(AssessmentItem $item, User $actor): void
    {
        $offering = CourseOffering::query()->findOrFail($item->course_offering_id);
        Gate::forUser($actor)->authorize('manageGrading', $offering);

        DB::transaction(function () use ($item, $actor) {
            $offering = CourseOffering::query()->lockForUpdate()->findOrFail($item->course_offering_id);
            Gate::forUser($actor)->authorize('manageGrading', $offering);
            $this->assertEditable($offering);

            $item = AssessmentItem::query()->lockForUpdate()->findOrFail($item->id);

            if ($this->hasScores($item)) {
                throw ValidationException::withMessages([
                    'assessment_item' => 'Komponen sudah memiliki nilai mahasiswa sehingga tidak dapat dihapus.',
                ]);
            }

            $old = $this->snapshot($item);
            $item->delete();
            $this->audit->log('assessment_item.deleted', 'academic', $item, $old, null, $actor->id);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{category: string, max_score: float, assignment_id: ?string, quiz_id: ?string}
     */
    private function resolveSource(CourseOffering $offering, array $data): array
    {
        $assignmentId = $data['assignment_id'] ?? null;
        $quizId = $data['quiz_id'] ?? null;

        if ($assignmentId !== null && $quizId !== null) {
            throw ValidationException::withMessages([
                'assignment_id' => 'Pilih salah satu sumber nilai: tugas atau kuis.',
            ]);
        }

        if ($assignmentId !== null) {
            $assignment = $offering->assignments()->where('assignments.id', $assignmentId)->first();

            if ($assignment === null) {
                throw ValidationException::withMessages(['assignment_id' => 'Tugas tidak ditemukan di kelas ini.']);
            }

            $this->assertSourceFree('assignment_id', $assignment->id);

            return [
                'category' => 'assignment',
                'max_score' => (float) $assignment->max_score,
                'assignment_id' => $assignment->id,
                'quiz_id' => null,
            ];
        }

        if ($quizId !== null) {
            $quiz = $offering->quizzes()->where('quizzes.id', $quizId)->first();

            if ($quiz === null) {
                throw ValidationException::withMessages(['quiz_id' => 'Kuis tidak ditemukan di kelas ini.']);
            }

            $this->assertSourceFree('quiz_id', $quiz->id);
            $totalPoints = (float) DB::table('quiz_questions')->where('quiz_id', $quiz->id)->sum('points');

            if ($totalPoints <= 0) {
                throw ValidationException::withMessages(['quiz_id' => 'Kuis belum memiliki soal bernilai.']);
            }

            return [
                'category' => 'quiz',
                'max_score' => round($totalPoints, 2),
                'assignment_id' => null,
                'quiz_id' => $quiz->id,
            ];
        }

        $category = $data['category'] ?? null;

        if ($category === null) {
            throw ValidationException::withMessages(['category' => 'Kategori wajib dipilih untuk komponen manual.']);
        }

        return [
            'category' => $this->assertCategory((string) $category),
            'max_score' => round((float) ($data['max_score'] ?? 100), 2),
            'assignment_id' => null,
            'quiz_id' => null,
        ];
    }

    private function assertCategory(string $category): string
    {
        if (! in_array($category, AssessmentItem::CATEGORIES, true)) {
            throw ValidationException::withMessages(['category' => 'Kategori tidak valid.']);
        }

        return $category;
    }

    private function assertSourceFree(string $column, string $id): void
    {
        if (AssessmentItem::query()->where($column, $id)->exists()) {
            throw ValidationException::withMessages([$column => 'Sumber nilai ini sudah dipakai oleh komponen lain.']);
        }
    }

    private function assertNameFree(CourseOffering $offering, string $name, ?string $ignoreId): void
    {
        $exists = AssessmentItem::query()
            ->where('course_offering_id', $offering->id)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->when($ignoreId !== null, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages(['name' => 'Nama komponen sudah dipakai di kelas ini.']);
        }
    }

    private function assertWeightFits(CourseOffering $offering, float $weight, ?string $ignoreId): void
    {
        $otherCents = AssessmentItem::query()
            ->where('course_offering_id', $offering->id)
            ->when($ignoreId !== null, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->get(['weight'])
            ->sum(fn (AssessmentItem $item) => $this->cents($item->weight));

        if ($otherCents + $this->cents($weight) > self::TOTAL_WEIGHT_CENTS) {
            $remaining = number_format(max(0, self::TOTAL_WEIGHT_CENTS - $otherCents) / 100, 2, ',', '.');

            throw ValidationException::withMessages([
                'weight' => "Total bobot melebihi 100%. Sisa bobot yang tersedia: {$remaining}%.",
            ]);
        }
    }

    private function assertEditable(CourseOffering $offering): void
    {
        if ($this->hasPublishedGrades($offering)) {
            throw ValidationException::withMessages([
                'assessment_item' => 'Nilai akhir kelas ini sudah dipublikasikan sehingga komponen penilaian tidak dapat diubah.',
            ]);
        }
    }

    private function hasPublishedGrades(CourseOffering $offering): bool
    {
        return DB::table('final_grades')
            ->where('course_offering_id', $offering->id)
            ->where('status', 'published')
            ->exists();
    }

    private function hasScores(AssessmentItem $item): bool
    {
        return DB::table('assessment_scores')->where('assessment_item_id', $item->id)->exists();
    }

    private function cents(float|int|string|null $value): int
    {
        return (int) round(((float) $value) * 100);
    }

    /** @return array<string, mixed> */
    private function snapshot(AssessmentItem $item): array
    {
        return Arr::only($item->getAttributes(), [
            'course_offering_id',
            'name',
            'category',
            'weight',
            'max_score',
            'assignment_id',
            'quiz_id',
        ]);
    }
}
