<?php

namespace App\Services\Learning;

use App\Models\AssessmentItem;
use App\Models\AssessmentScore;
use App\Models\CourseOffering;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Buku nilai per kelas: nilai komponen tiap mahasiswa dan nilai akhir berbobot (pratinjau).
 * Nilai tugas/kuis dihitung langsung dari sumbernya; nilai komponen manual disimpan di assessment_scores.
 */
class GradebookService
{
    public const STATE_GRADED = 'graded';

    public const STATE_PENDING = 'pending';

    public const STATE_MISSING = 'missing';

    public function __construct(
        private readonly GradeScaleService $scale,
        private readonly AuditLogger $audit,
        private readonly QuizAttemptService $quizAttempts,
    ) {}

    /**
     * @return array{
     *     items: array<int, array<string, mixed>>,
     *     rows: array<int, array<string, mixed>>,
     *     summary: array<string, mixed>
     * }
     */
    public function forOffering(CourseOffering $offering, User $viewer): array
    {
        Gate::forUser($viewer)->authorize('viewSubmissions', $offering);

        return $this->compute($offering);
    }

    /**
     * Lembar isian nilai untuk satu komponen manual.
     *
     * @return array{
     *     item: array<string, mixed>,
     *     is_manual: bool,
     *     is_locked: bool,
     *     rows: array<int, array{student_id: string, nim: string, full_name: string, score: ?float, feedback: ?string}>
     * }
     */
    public function scoreSheet(CourseOffering $offering, AssessmentItem $item, User $viewer): array
    {
        Gate::forUser($viewer)->authorize('viewSubmissions', $offering);

        $students = $this->students($offering);
        $scores = AssessmentScore::query()->where('assessment_item_id', $item->id)->get()->keyBy('student_id');

        return [
            'item' => [
                'id' => $item->id,
                'name' => $item->name,
                'category' => $item->category,
                'weight' => (float) $item->weight,
                'max_score' => (float) $item->max_score,
            ],
            'is_manual' => $this->isManual($item),
            'is_locked' => $this->hasPublishedGrades($offering),
            'rows' => $students->map(fn (object $student) => [
                'student_id' => $student->student_id,
                'nim' => $student->nim,
                'full_name' => $student->full_name,
                'score' => $scores->has($student->student_id) ? (float) $scores->get($student->student_id)->score : null,
                'feedback' => $scores->get($student->student_id)?->feedback,
            ])->values()->all(),
        ];
    }

    /**
     * Simpan (atau hapus bila kosong) nilai manual banyak mahasiswa sekaligus.
     *
     * @param  array<int, array{student_id: string, score?: float|int|string|null, feedback?: ?string}>  $scores
     * @return array{saved: int, cleared: int}
     */
    public function saveManualScores(CourseOffering $offering, AssessmentItem $item, array $scores, User $actor): array
    {
        Gate::forUser($actor)->authorize('manageGrading', $offering);

        return DB::transaction(function () use ($offering, $item, $scores, $actor) {
            $offering = CourseOffering::query()->lockForUpdate()->findOrFail($offering->id);
            Gate::forUser($actor)->authorize('manageGrading', $offering);

            if ($this->hasPublishedGrades($offering)) {
                throw ValidationException::withMessages([
                    'scores' => 'Nilai akhir kelas ini sudah dipublikasikan sehingga nilai tidak dapat diubah.',
                ]);
            }

            $item = AssessmentItem::query()->lockForUpdate()->findOrFail($item->id);

            if ($item->course_offering_id !== $offering->id) {
                throw ValidationException::withMessages(['scores' => 'Komponen bukan milik kelas ini.']);
            }

            if (! $this->isManual($item)) {
                throw ValidationException::withMessages([
                    'scores' => 'Nilai komponen dari tugas atau kuis diambil otomatis dan tidak dapat diisi manual.',
                ]);
            }

            $enrolled = $this->students($offering)->pluck('student_id')->flip();
            $maxScore = (float) $item->max_score;
            $saved = 0;
            $cleared = 0;

            foreach ($scores as $index => $row) {
                $studentId = (string) ($row['student_id'] ?? '');

                if (! $enrolled->has($studentId)) {
                    throw ValidationException::withMessages([
                        "scores.{$index}.student_id" => 'Mahasiswa bukan peserta kelas ini.',
                    ]);
                }

                $rawScore = $row['score'] ?? null;
                $existing = AssessmentScore::query()
                    ->where('assessment_item_id', $item->id)
                    ->where('student_id', $studentId)
                    ->first();

                if ($rawScore === null || $rawScore === '') {
                    if ($existing !== null) {
                        $existing->delete();
                        $cleared++;
                    }

                    continue;
                }

                $score = round((float) $rawScore, 2);

                if ($score < 0 || $score > $maxScore) {
                    throw ValidationException::withMessages([
                        "scores.{$index}.score" => 'Nilai harus antara 0 dan '.number_format($maxScore, 2, ',', '.').'.',
                    ]);
                }

                $feedback = isset($row['feedback']) ? trim((string) $row['feedback']) : null;

                AssessmentScore::query()->updateOrCreate(
                    ['assessment_item_id' => $item->id, 'student_id' => $studentId],
                    [
                        'score' => $score,
                        'feedback' => $feedback === '' ? null : $feedback,
                        'graded_by' => $actor->id,
                        'graded_at' => now(),
                    ],
                );
                $saved++;
            }

            $this->audit->log(
                'assessment_score.saved',
                'academic',
                $item,
                null,
                ['saved' => $saved, 'cleared' => $cleared],
                $actor->id,
            );

            return ['saved' => $saved, 'cleared' => $cleared];
        });
    }

    /** @return array{filename: string, content: string} */
    public function csvForOffering(CourseOffering $offering, User $actor): array
    {
        $book = $this->forOffering($offering, $actor);
        $maxRows = (int) config('lms.assignments.report_csv_max_rows', 5000);

        if ($maxRows < 1 || count($book['rows']) > $maxRows) {
            throw ValidationException::withMessages([
                'report' => 'Jumlah peserta melebihi batas ekspor CSV.',
            ]);
        }

        $format = fn (float $value): string => number_format($value, 2, ',', '.');
        $stream = fopen('php://temp', 'r+');

        $header = ['NIM', 'Nama', 'Status enrollment'];
        foreach ($book['items'] as $item) {
            $header[] = $item['name'].' (bobot '.$format($item['weight']).'%, maks '.$format($item['max_score']).')';
        }
        $header[] = 'Nilai akhir (pratinjau)';
        $header[] = 'Huruf';
        $header[] = 'Bobot angka';
        fputcsv($stream, array_map($this->safeCell(...), $header), ';', '"', '');

        foreach ($book['rows'] as $row) {
            $cells = [$row['nim'], $row['full_name'], $row['enrollment_status'] === 'completed' ? 'Selesai' : 'Aktif'];

            foreach ($book['items'] as $item) {
                $cell = $row['cells'][$item['id']];
                $cells[] = match ($cell['state']) {
                    self::STATE_GRADED => $format($cell['score']),
                    self::STATE_PENDING => 'Belum dinilai',
                    default => 'Belum ada',
                };
            }

            $cells[] = $format($row['final_score']);
            $cells[] = $row['letter'] ?? '-';
            $cells[] = $row['grade_point'] === null ? '-' : $format($row['grade_point']);
            fputcsv($stream, array_map($this->safeCell(...), $cells), ';', '"', '');
        }

        rewind($stream);
        $content = "\xEF\xBB\xBF".(string) stream_get_contents($stream);
        fclose($stream);

        $filename = sprintf(
            'nilai-%s-%s-%s.csv',
            Str::slug((string) $offering->course?->code ?: 'kelas'),
            Str::slug((string) $offering->class_code),
            now('Asia/Jakarta')->format('Ymd'),
        );

        return ['filename' => $filename, 'content' => $content];
    }

    /**
     * @return array{
     *     items: array<int, array<string, mixed>>,
     *     rows: array<int, array<string, mixed>>,
     *     summary: array<string, mixed>
     * }
     */
    public function compute(CourseOffering $offering): array
    {
        // Finalisasi malas attempt kuis kedaluwarsa agar buku nilai/nilai akhir benar
        // walau penjadwal (Vercel Cron harian) belum berjalan.
        $this->quizAttempts->expireDueForOffering($offering);

        $items = AssessmentItem::query()
            ->where('course_offering_id', $offering->id)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $students = $this->students($offering);
        $studentIds = $students->pluck('student_id')->all();

        $assignmentMax = $this->assignmentMax($items);
        $quizMax = $this->quizMax($items);
        $assignmentScores = $this->assignmentScores($items, $studentIds);
        $quizScores = $this->quizScores($items, $studentIds);
        $manualScores = $this->manualScores($items, $studentIds);
        $entries = $this->scale->entries();

        $itemMeta = [];
        foreach ($items as $item) {
            $maxScore = match (true) {
                $item->assignment_id !== null => $assignmentMax[$item->assignment_id] ?? (float) $item->max_score,
                $item->quiz_id !== null => ($quizMax[$item->quiz_id] ?? 0.0) > 0 ? $quizMax[$item->quiz_id] : (float) $item->max_score,
                default => (float) $item->max_score,
            };

            $itemMeta[$item->id] = [
                'id' => $item->id,
                'name' => $item->name,
                'category' => $item->category,
                'weight' => (float) $item->weight,
                'max_score' => $maxScore,
                'source_type' => $item->assignment_id !== null ? 'assignment' : ($item->quiz_id !== null ? 'quiz' : 'manual'),
            ];
        }

        $rows = [];
        foreach ($students as $student) {
            $cells = [];
            $final = 0.0;
            $missing = 0;
            $pending = 0;

            foreach ($items as $item) {
                $meta = $itemMeta[$item->id];
                $cell = match ($meta['source_type']) {
                    'assignment' => $assignmentScores[$item->assignment_id][$student->student_id] ?? null,
                    'quiz' => $quizScores[$item->quiz_id][$student->student_id] ?? null,
                    default => $manualScores[$item->id][$student->student_id] ?? null,
                } ?? ['state' => self::STATE_MISSING, 'score' => null, 'feedback' => null];

                $percent = ($cell['state'] === self::STATE_GRADED && $meta['max_score'] > 0)
                    ? min(100.0, max(0.0, $cell['score'] / $meta['max_score'] * 100))
                    : 0.0;

                $missing += $cell['state'] === self::STATE_MISSING ? 1 : 0;
                $pending += $cell['state'] === self::STATE_PENDING ? 1 : 0;
                $final += $meta['weight'] * $percent / 100;

                $cells[$item->id] = [
                    'state' => $cell['state'],
                    'score' => $cell['score'],
                    'max_score' => $meta['max_score'],
                    'percent' => round($percent, 2),
                    'feedback' => $cell['feedback'] ?? null,
                ];
            }

            $final = round(min(100.0, $final), 2);
            $entry = $entries->first(fn ($candidate) => $candidate->min_score <= $final);

            $rows[] = [
                'student_id' => $student->student_id,
                'nim' => $student->nim,
                'full_name' => $student->full_name,
                'enrollment_status' => $student->enrollment_status,
                'cells' => $cells,
                'final_score' => $final,
                'letter' => $entry?->letter,
                'grade_point' => $entry?->grade_point,
                'missing_count' => $missing,
                'pending_count' => $pending,
            ];
        }

        $totalWeightCents = (int) $items->sum(fn (AssessmentItem $item) => (int) round($item->weight * 100));
        $finals = array_column($rows, 'final_score');

        return [
            'items' => array_values($itemMeta),
            'rows' => $rows,
            'summary' => [
                'student_count' => count($rows),
                'total_weight' => $totalWeightCents / 100,
                'is_complete' => $totalWeightCents === 10000,
                'is_locked' => $this->hasPublishedGrades($offering),
                'average_final_score' => $finals === [] ? null : round(array_sum($finals) / count($finals), 2),
            ],
        ];
    }

    /** @return Collection<int, object{student_id: string, nim: string, full_name: string, enrollment_status: string}> */
    private function students(CourseOffering $offering): Collection
    {
        return DB::table('enrollments')
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->where('enrollments.course_offering_id', $offering->id)
            ->whereIn('enrollments.status', ['active', 'completed'])
            ->orderBy('students.nim')
            ->get([
                'students.id as student_id',
                'students.nim',
                'students.full_name',
                'enrollments.status as enrollment_status',
            ]);
    }

    /**
     * @param  EloquentCollection<int, AssessmentItem>  $items
     * @return array<string, float>
     */
    private function assignmentMax(EloquentCollection $items): array
    {
        $ids = $items->pluck('assignment_id')->filter()->values()->all();

        if ($ids === []) {
            return [];
        }

        return DB::table('assignments')->whereIn('id', $ids)->pluck('max_score', 'id')
            ->map(fn ($value) => (float) $value)->all();
    }

    /**
     * @param  EloquentCollection<int, AssessmentItem>  $items
     * @return array<string, float>
     */
    private function quizMax(EloquentCollection $items): array
    {
        $ids = $items->pluck('quiz_id')->filter()->values()->all();

        if ($ids === []) {
            return [];
        }

        return DB::table('quiz_questions')->whereIn('quiz_id', $ids)->groupBy('quiz_id')
            ->selectRaw('quiz_id, SUM(points) as total_points')->pluck('total_points', 'quiz_id')
            ->map(fn ($value) => (float) $value)->all();
    }

    /**
     * @param  EloquentCollection<int, AssessmentItem>  $items
     * @param  array<int, string>  $studentIds
     * @return array<string, array<string, array{state: string, score: ?float, feedback: ?string}>>
     */
    private function assignmentScores(EloquentCollection $items, array $studentIds): array
    {
        $ids = $items->pluck('assignment_id')->filter()->values()->all();

        if ($ids === [] || $studentIds === []) {
            return [];
        }

        $result = [];
        $rows = DB::table('assignment_submissions')
            ->whereIn('assignment_id', $ids)
            ->whereIn('student_id', $studentIds)
            ->get(['assignment_id', 'student_id', 'status', 'score', 'feedback']);

        foreach ($rows as $row) {
            $graded = $row->status === 'graded' && $row->score !== null;
            $result[$row->assignment_id][$row->student_id] = [
                'state' => $graded
                    ? self::STATE_GRADED
                    : ($row->status === 'submitted' || $row->status === 'graded' ? self::STATE_PENDING : self::STATE_MISSING),
                'score' => $graded ? (float) $row->score : null,
                'feedback' => $row->feedback,
            ];
        }

        return $result;
    }

    /**
     * @param  EloquentCollection<int, AssessmentItem>  $items
     * @param  array<int, string>  $studentIds
     * @return array<string, array<string, array{state: string, score: ?float, feedback: ?string}>>
     */
    private function quizScores(EloquentCollection $items, array $studentIds): array
    {
        $ids = $items->pluck('quiz_id')->filter()->values()->all();

        if ($ids === [] || $studentIds === []) {
            return [];
        }

        $result = [];
        $rows = DB::table('quiz_attempts')
            ->whereIn('quiz_id', $ids)
            ->whereIn('student_id', $studentIds)
            ->groupBy('quiz_id', 'student_id')
            ->selectRaw("quiz_id, student_id, MAX(CASE WHEN status = 'graded' THEN score END) AS best_score, SUM(CASE WHEN status = 'submitted' THEN 1 ELSE 0 END) AS pending_count")
            ->get();

        foreach ($rows as $row) {
            $result[$row->quiz_id][$row->student_id] = [
                'state' => $row->best_score !== null
                    ? self::STATE_GRADED
                    : ((int) $row->pending_count > 0 ? self::STATE_PENDING : self::STATE_MISSING),
                'score' => $row->best_score !== null ? (float) $row->best_score : null,
                'feedback' => null,
            ];
        }

        return $result;
    }

    /**
     * @param  EloquentCollection<int, AssessmentItem>  $items
     * @param  array<int, string>  $studentIds
     * @return array<string, array<string, array{state: string, score: ?float, feedback: ?string}>>
     */
    private function manualScores(EloquentCollection $items, array $studentIds): array
    {
        $ids = $items->filter(fn (AssessmentItem $item) => $this->isManual($item))->pluck('id')->all();

        if ($ids === [] || $studentIds === []) {
            return [];
        }

        $result = [];

        foreach (AssessmentScore::query()->whereIn('assessment_item_id', $ids)->whereIn('student_id', $studentIds)->get() as $row) {
            $result[$row->assessment_item_id][$row->student_id] = [
                'state' => self::STATE_GRADED,
                'score' => (float) $row->score,
                'feedback' => $row->feedback,
            ];
        }

        return $result;
    }

    private function isManual(AssessmentItem $item): bool
    {
        return $item->assignment_id === null && $item->quiz_id === null;
    }

    private function hasPublishedGrades(CourseOffering $offering): bool
    {
        return DB::table('final_grades')
            ->where('course_offering_id', $offering->id)
            ->where('status', 'published')
            ->exists();
    }

    private function safeCell(mixed $value): string
    {
        $value = (string) $value;
        $first = $value[0] ?? '';

        $risky = in_array($first, ['=', '@', "\t", "\r"], true)
            || (in_array($first, ['+', '-'], true) && ! preg_match('/^[+-]\d/', $value));

        return $risky ? "'".$value : $value;
    }
}
