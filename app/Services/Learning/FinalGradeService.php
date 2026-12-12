<?php

namespace App\Services\Learning;

use App\Models\CourseOffering;
use App\Models\FinalGrade;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Notifications\NotificationService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Nilai akhir resmi per mahasiswa (snapshot buku nilai): publikasi, pencabutan,
 * tampilan staf, tampilan mahasiswa, dan ekspor CSV.
 */
class FinalGradeService
{
    private const TOTAL_WEIGHT_CENTS = 10000;

    public function __construct(
        private readonly GradebookService $gradebook,
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * @return array{
     *     status: string,
     *     published_at: ?string,
     *     published_by: ?string,
     *     student_count: int,
     *     row_count: int,
     *     can_publish: bool,
     *     cannot_publish_reasons: array<int, string>,
     *     pending: array{student_count: int, cell_count: int},
     *     differences: array<int, array<string, mixed>>
     * }
     */
    public function overview(CourseOffering $offering, User $viewer): array
    {
        Gate::forUser($viewer)->authorize('viewSubmissions', $offering);

        $book = $this->gradebook->compute($offering);
        $published = FinalGrade::query()
            ->with('publishedBy:id,name')
            ->where('course_offering_id', $offering->id)
            ->where('status', 'published')
            ->orderBy('published_at')
            ->first();

        $snapshots = FinalGrade::query()
            ->where('course_offering_id', $offering->id)
            ->get(['student_id', 'final_score', 'letter_grade', 'status'])
            ->keyBy('student_id');

        $differences = [];

        foreach ($book['rows'] as $row) {
            $snapshot = $snapshots->get($row['student_id']);

            if ($snapshot === null || $snapshot->status !== 'published') {
                continue;
            }

            if (abs((float) $snapshot->final_score - (float) $row['final_score']) > 0.005) {
                $differences[] = [
                    'student_id' => $row['student_id'],
                    'nim' => $row['nim'],
                    'full_name' => $row['full_name'],
                    'snapshot_score' => (float) $snapshot->final_score,
                    'snapshot_letter' => $snapshot->letter_grade,
                    'current_score' => (float) $row['final_score'],
                    'current_letter' => $row['letter'],
                ];
            }
        }

        $pendingStudents = count(array_filter($book['rows'], fn (array $row) => $row['pending_count'] > 0));
        $pendingCells = (int) array_sum(array_column($book['rows'], 'pending_count'));
        $canPublishAbility = Gate::forUser($viewer)->allows('publishGrades', $offering);

        $reasons = [];

        if (! $canPublishAbility) {
            $reasons[] = 'Anda tidak memiliki izin mempublikasikan nilai akhir.';
        }

        if ($offering->status === 'draft') {
            $reasons[] = 'Kelas masih berstatus draf.';
        }

        if ($published !== null) {
            $reasons[] = 'Nilai akhir sudah dipublikasikan. Cabut publikasi dulu bila perlu merevisi.';
        }

        if (count($book['items']) === 0) {
            $reasons[] = 'Kelas belum memiliki komponen penilaian.';
        }

        if ((int) round($book['summary']['total_weight'] * 100) !== self::TOTAL_WEIGHT_CENTS) {
            $reasons[] = 'Total bobot komponen harus tepat 100%.';
        }

        if ($book['summary']['student_count'] === 0) {
            $reasons[] = 'Belum ada mahasiswa aktif atau selesai di kelas ini.';
        }

        return [
            'status' => $published === null ? 'not_published' : 'published',
            'published_at' => $published?->published_at?->toIso8601String(),
            'published_by' => $published?->publishedBy?->name,
            'student_count' => $book['summary']['student_count'],
            'row_count' => FinalGrade::query()->where('course_offering_id', $offering->id)->count(),
            'can_publish' => $reasons === [],
            'cannot_publish_reasons' => $reasons,
            'pending' => [
                'student_count' => $pendingStudents,
                'cell_count' => $pendingCells,
            ],
            'differences' => $differences,
        ];
    }

    /**
     * @return array{status: string, student_count: int, published_at: ?string, published_by: ?string, confirm_incomplete: bool}
     */
    public function publish(CourseOffering $offering, bool $confirmIncomplete, User $actor): array
    {
        Gate::forUser($actor)->authorize('publishGrades', $offering);

        $result = DB::transaction(function () use ($offering, $confirmIncomplete, $actor) {
            $locked = CourseOffering::query()->lockForUpdate()->findOrFail($offering->id);
            Gate::forUser($actor)->authorize('publishGrades', $locked);

            $alreadyPublished = FinalGrade::query()
                ->where('course_offering_id', $locked->id)
                ->where('status', 'published')
                ->exists();

            if ($alreadyPublished) {
                throw ValidationException::withMessages([
                    'final_grades' => 'Nilai akhir sudah dipublikasikan. Cabut publikasi dulu bila perlu merevisi.',
                ]);
            }

            $book = $this->gradebook->compute($locked);

            if (count($book['items']) === 0) {
                throw ValidationException::withMessages([
                    'final_grades' => 'Kelas belum memiliki komponen penilaian.',
                ]);
            }

            $totalWeightCents = (int) round($book['summary']['total_weight'] * 100);

            if ($totalWeightCents !== self::TOTAL_WEIGHT_CENTS) {
                throw ValidationException::withMessages([
                    'final_grades' => 'Total bobot komponen harus tepat 100% sebelum nilai akhir dipublikasikan.',
                ]);
            }

            if ($book['summary']['student_count'] === 0) {
                throw ValidationException::withMessages([
                    'final_grades' => 'Belum ada mahasiswa aktif atau selesai di kelas ini.',
                ]);
            }

            $pendingStudents = count(array_filter($book['rows'], fn (array $row) => $row['pending_count'] > 0));
            $pendingCells = (int) array_sum(array_column($book['rows'], 'pending_count'));

            if ($pendingCells > 0 && ! $confirmIncomplete) {
                throw ValidationException::withMessages([
                    'final_grades' => "Masih ada {$pendingStudents} mahasiswa dengan {$pendingCells} sel yang menunggu penilaian. Kirim confirm_incomplete=true untuk tetap mempublikasikan.",
                ]);
            }

            $publishedAt = now();

            foreach ($book['rows'] as $row) {
                FinalGrade::query()->updateOrCreate(
                    [
                        'course_offering_id' => $locked->id,
                        'student_id' => $row['student_id'],
                    ],
                    [
                        'final_score' => $row['final_score'],
                        'letter_grade' => $row['letter'],
                        'grade_point' => $row['grade_point'],
                        'status' => 'published',
                        'published_at' => $publishedAt,
                        'published_by' => $actor->id,
                    ],
                );
            }

            $studentCount = count($book['rows']);

            $this->audit->log(
                'final_grade.published',
                'academic',
                $locked,
                ['status' => 'not_published', 'student_count' => $studentCount],
                [
                    'status' => 'published',
                    'student_count' => $studentCount,
                    'confirm_incomplete' => $confirmIncomplete,
                ],
                $actor->id,
            );

            return [
                'status' => 'published',
                'student_count' => $studentCount,
                'published_at' => $publishedAt->toIso8601String(),
                'published_by' => $actor->name,
                'confirm_incomplete' => $confirmIncomplete,
            ];
        });

        $this->notifications->finalGradesPublished($offering);

        return $result;
    }

    /**
     * @return array{status: string, student_count: int, reason: string}
     */
    public function unpublish(CourseOffering $offering, string $reason, User $actor): array
    {
        Gate::forUser($actor)->authorize('publishGrades', $offering);

        $reason = trim($reason);

        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 500) {
            throw ValidationException::withMessages([
                'reason' => 'Alasan pencabutan wajib diisi minimal 10 dan maksimal 500 karakter.',
            ]);
        }

        return DB::transaction(function () use ($offering, $reason, $actor) {
            $locked = CourseOffering::query()->lockForUpdate()->findOrFail($offering->id);
            Gate::forUser($actor)->authorize('publishGrades', $locked);

            $publishedCount = FinalGrade::query()
                ->where('course_offering_id', $locked->id)
                ->where('status', 'published')
                ->count();

            if ($publishedCount === 0) {
                throw ValidationException::withMessages([
                    'final_grades' => 'Nilai akhir belum dipublikasikan.',
                ]);
            }

            FinalGrade::query()
                ->where('course_offering_id', $locked->id)
                ->update([
                    'status' => 'draft',
                    'published_at' => null,
                    'published_by' => null,
                ]);

            $this->audit->log(
                'final_grade.unpublished',
                'academic',
                $locked,
                ['status' => 'published', 'student_count' => $publishedCount],
                ['status' => 'not_published', 'student_count' => $publishedCount, 'reason' => $reason],
                $actor->id,
            );

            return [
                'status' => 'not_published',
                'student_count' => $publishedCount,
                'reason' => $reason,
            ];
        });
    }

    /**
     * @return array{
     *     published: bool,
     *     offering: array<string, mixed>,
     *     final: ?array<string, mixed>,
     *     components: array<int, array<string, mixed>>
     * }
     */
    public function forStudentInOffering(CourseOffering $offering, User $student): array
    {
        $studentModel = $student->student;

        if ($studentModel === null) {
            throw new AuthorizationException('Hanya mahasiswa yang dapat melihat nilai akhir ini.');
        }

        $enrolled = $offering->enrollments()
            ->where('student_id', $studentModel->id)
            ->whereIn('status', ['active', 'completed'])
            ->exists();

        if (! $enrolled) {
            throw new AuthorizationException('Anda tidak terdaftar di kelas ini.');
        }

        $offering->loadMissing(['course', 'semester.academicYear']);

        $payload = [
            'published' => false,
            'offering' => [
                'id' => $offering->id,
                'course_code' => $offering->course?->code,
                'course_name' => $offering->course?->name,
                'credits' => (int) ($offering->course?->credits ?? 0),
                'class_code' => $offering->class_code,
                'semester_name' => $offering->semester?->name,
                'academic_year_name' => $offering->semester?->academicYear?->name,
            ],
            'final' => null,
            'components' => [],
        ];

        $final = FinalGrade::query()
            ->where('course_offering_id', $offering->id)
            ->where('student_id', $studentModel->id)
            ->where('status', 'published')
            ->first();

        if ($final === null) {
            return $payload;
        }

        $book = $this->gradebook->compute($offering);
        $row = collect($book['rows'])->firstWhere('student_id', $studentModel->id);
        $components = [];

        if ($row !== null) {
            foreach ($book['items'] as $item) {
                $cell = $row['cells'][$item['id']];

                $components[] = [
                    'id' => $item['id'],
                    'name' => $item['name'],
                    'weight' => (float) $item['weight'],
                    'score' => $cell['score'] === null ? null : (float) $cell['score'],
                    'max_score' => (float) $cell['max_score'],
                    'percent' => (float) $cell['percent'],
                    'state' => $cell['state'],
                ];
            }
        }

        $payload['published'] = true;
        $payload['final'] = [
            'final_score' => (float) $final->final_score,
            'letter' => $final->letter_grade,
            'grade_point' => $final->grade_point === null ? null : (float) $final->grade_point,
            'published_at' => $final->published_at?->toIso8601String(),
        ];
        $payload['components'] = $components;

        return $payload;
    }

    /**
     * @return array{
     *     has_grades: bool,
     *     semesters: array<int, array<string, mixed>>,
     *     cumulative: array{total_credits: int, total_grade_points: float, ipk: ?float}
     * }
     */
    public function listForStudent(User $student): array
    {
        $studentModel = $student->student;

        if ($studentModel === null) {
            throw new AuthorizationException('Hanya mahasiswa yang dapat melihat daftar nilai ini.');
        }

        $grades = FinalGrade::query()
            ->where('student_id', $studentModel->id)
            ->where('status', 'published')
            ->with(['courseOffering.course', 'courseOffering.semester.academicYear'])
            ->get();

        $grouped = $grades->groupBy(fn (FinalGrade $grade) => $grade->courseOffering?->semester_id);

        $semesters = [];

        foreach ($grouped as $semesterId => $items) {
            $semester = $items->first()->courseOffering?->semester;

            if ($semester === null) {
                continue;
            }

            $courses = [];
            $totalCredits = 0;
            $totalGradePoints = 0.0;

            foreach ($items as $grade) {
                $course = $grade->courseOffering?->course;

                if ($course === null) {
                    continue;
                }

                $credits = (int) $course->credits;
                $gradePoint = $grade->grade_point === null ? null : (float) $grade->grade_point;

                if ($gradePoint !== null) {
                    $totalCredits += $credits;
                    $totalGradePoints += $gradePoint * $credits;
                }

                $courses[] = [
                    'final_grade_id' => $grade->id,
                    'course_code' => $course->code,
                    'course_name' => $course->name,
                    'credits' => $credits,
                    'final_score' => (float) $grade->final_score,
                    'letter' => $grade->letter_grade,
                    'grade_point' => $gradePoint,
                    'published_at' => $grade->published_at?->toIso8601String(),
                ];
            }

            if ($courses === []) {
                continue;
            }

            $semesters[] = [
                'semester_id' => $semesterId,
                'semester_name' => $semester->name,
                'academic_year_name' => $semester->academicYear?->name,
                'start_date' => $semester->start_date?->toDateString(),
                'courses' => $courses,
                'total_credits' => $totalCredits,
                'total_grade_points' => round($totalGradePoints, 2),
                'ip' => $totalCredits > 0 ? round($totalGradePoints / $totalCredits, 2) : null,
            ];
        }

        usort($semesters, fn (array $a, array $b) => strcmp((string) $b['start_date'], (string) $a['start_date']));

        $allCredits = 0;
        $allGradePoints = 0.0;

        foreach ($grades as $grade) {
            $gradePoint = $grade->grade_point === null ? null : (float) $grade->grade_point;
            $credits = (int) ($grade->courseOffering?->course?->credits ?? 0);

            if ($gradePoint === null) {
                continue;
            }

            $allCredits += $credits;
            $allGradePoints += $gradePoint * $credits;
        }

        return [
            'has_grades' => $grades->isNotEmpty(),
            'semesters' => $semesters,
            'cumulative' => [
                'total_credits' => $allCredits,
                'total_grade_points' => round($allGradePoints, 2),
                'ipk' => $allCredits > 0 ? round($allGradePoints / $allCredits, 2) : null,
            ],
        ];
    }

    /** @return array{filename: string, content: string} */
    public function csvForOffering(CourseOffering $offering, User $viewer): array
    {
        Gate::forUser($viewer)->authorize('viewSubmissions', $offering);

        $rows = DB::table('final_grades')
            ->join('students', 'students.id', '=', 'final_grades.student_id')
            ->where('final_grades.course_offering_id', $offering->id)
            ->where('final_grades.status', 'published')
            ->orderBy('students.nim')
            ->get([
                'students.nim',
                'students.full_name',
                'final_grades.final_score',
                'final_grades.letter_grade',
                'final_grades.grade_point',
                'final_grades.published_at',
            ]);

        if ($rows->isEmpty()) {
            throw ValidationException::withMessages([
                'final_grades' => 'Nilai akhir belum dipublikasikan sehingga belum dapat diunduh.',
            ]);
        }

        $maxRows = (int) config('lms.assignments.report_csv_max_rows', 5000);

        if ($maxRows < 1 || $rows->count() > $maxRows) {
            throw ValidationException::withMessages([
                'final_grades' => 'Jumlah peserta melebihi batas ekspor CSV.',
            ]);
        }

        $number = fn ($value): string => number_format((float) $value, 2, ',', '.');
        $stream = fopen('php://temp', 'r+');

        fputcsv($stream, array_map($this->safeCell(...), [
            'NIM',
            'Nama',
            'Nilai akhir',
            'Huruf',
            'Bobot angka',
            'Tanggal publikasi',
        ]), ';', '"', '');

        foreach ($rows as $row) {
            fputcsv($stream, array_map($this->safeCell(...), [
                (string) $row->nim,
                (string) $row->full_name,
                $number($row->final_score),
                $row->letter_grade ?? '-',
                $row->grade_point === null ? '-' : $number($row->grade_point),
                $row->published_at === null
                    ? '-'
                    : CarbonImmutable::parse($row->published_at)->timezone('Asia/Jakarta')->format('d/m/Y H:i'),
            ]), ';', '"', '');
        }

        rewind($stream);
        $content = "\xEF\xBB\xBF".(string) stream_get_contents($stream);
        fclose($stream);

        $filename = sprintf(
            'nilai-akhir-%s-%s-%s.csv',
            Str::slug((string) $offering->course?->code ?: 'kelas'),
            Str::slug((string) $offering->class_code),
            now('Asia/Jakarta')->format('Ymd'),
        );

        return ['filename' => $filename, 'content' => $content];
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
