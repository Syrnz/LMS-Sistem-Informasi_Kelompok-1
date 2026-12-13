<?php

namespace App\Services\Learning;

use App\Models\CourseOffering;
use App\Models\Quiz;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class QuizReportService
{
    public function __construct(private readonly QuizAttemptService $attempts) {}

    /**
     * @param  array{status?: string|null, q?: string|null, page?: int|string|null, per_page?: int|string|null}  $filters
     * @return array{rows: LengthAwarePaginator<int, array<string, mixed>>, quiz: Quiz, summary: array<string, int|float|null>, question_stats: array<string, array<string, mixed>>}
     */
    public function forQuiz(Quiz $quiz, array $filters, User $actor): array
    {
        $quiz->loadMissing('section.courseOffering', 'questions.options');
        $offering = $this->offering($quiz);
        Gate::forUser($actor)->authorize('viewSubmissions', $offering);

        // Finalisasi malas: attempt kedaluwarsa tidak boleh bergantung pada penjadwal.
        $this->attempts->expireDueForQuiz($quiz);

        $query = $this->studentQueryForQuiz($offering, $quiz);

        $statusFilter = trim((string) ($filters['status'] ?? ''));
        if ($statusFilter === 'submitted') {
            $query->whereExists(function (QueryBuilder $q) use ($quiz) {
                $q->selectRaw('1')
                    ->from('quiz_attempts')
                    ->whereColumn('quiz_attempts.student_id', 'enrollments.student_id')
                    ->where('quiz_attempts.quiz_id', $quiz->id)
                    ->whereIn('quiz_attempts.status', ['submitted', 'graded', 'expired']);
            });
        } elseif ($statusFilter === 'not_submitted') {
            $query->whereNotExists(function (QueryBuilder $q) use ($quiz) {
                $q->selectRaw('1')
                    ->from('quiz_attempts')
                    ->whereColumn('quiz_attempts.student_id', 'enrollments.student_id')
                    ->where('quiz_attempts.quiz_id', $quiz->id)
                    ->whereIn('quiz_attempts.status', ['submitted', 'graded', 'expired']);
            });
        } elseif ($statusFilter === 'graded') {
            $query->whereExists(function (QueryBuilder $q) use ($quiz) {
                $q->selectRaw('1')
                    ->from('quiz_attempts')
                    ->whereColumn('quiz_attempts.student_id', 'enrollments.student_id')
                    ->where('quiz_attempts.quiz_id', $quiz->id)
                    ->where('quiz_attempts.status', 'graded');
            });
        } elseif ($statusFilter === 'waiting') {
            $query->whereExists(function (QueryBuilder $q) use ($quiz) {
                $q->selectRaw('1')
                    ->from('quiz_attempts')
                    ->whereColumn('quiz_attempts.student_id', 'enrollments.student_id')
                    ->where('quiz_attempts.quiz_id', $quiz->id)
                    ->whereIn('quiz_attempts.status', ['submitted', 'expired']);
            })->whereNotExists(function (QueryBuilder $q) use ($quiz) {
                $q->selectRaw('1')
                    ->from('quiz_attempts')
                    ->whereColumn('quiz_attempts.student_id', 'enrollments.student_id')
                    ->where('quiz_attempts.quiz_id', $quiz->id)
                    ->where('quiz_attempts.status', 'graded');
            });
        }

        $term = trim((string) ($filters['q'] ?? ''));
        if ($term !== '') {
            if (mb_strlen($term) < 2) {
                throw ValidationException::withMessages([
                    'q' => 'Masukkan minimal 2 karakter untuk mencari mahasiswa.',
                ]);
            }

            $like = '%'.mb_strtolower($term).'%';
            $query->where(fn (QueryBuilder $students) => $students
                ->whereRaw('lower(students.nim) like ?', [$like])
                ->orWhereRaw('lower(students.full_name) like ?', [$like]));
        }

        $rows = $query
            ->orderBy('students.nim')
            ->orderBy('students.full_name')
            ->paginate(
                min(100, max(1, (int) ($filters['per_page'] ?? 20))),
                ['*'],
                'page',
                max(1, (int) ($filters['page'] ?? 1)),
            )
            ->withQueryString();

        $studentIds = $rows->getCollection()->pluck('student_id')->all();
        $attempts = $this->studentAttempts($quiz, $studentIds);
        $attemptsByStudent = $attempts->groupBy('student_id');

        $rows->setCollection($rows->getCollection()->map(function (object $student) use ($attemptsByStudent): array {
            $studentAttempts = $attemptsByStudent->get($student->student_id, collect());
            $bestAttempt = $studentAttempts->where('status', 'graded')
                ->sortByDesc(fn ($a) => [(float) $a->score, $a->submitted_at ?? $a->started_at])
                ->first();
            $hasSubmitted = $studentAttempts->whereIn('status', ['submitted', 'graded', 'expired'])->isNotEmpty();

            $bestScore = null;
            $bestAttemptAt = null;
            $statusLabel = 'belum mengerjakan';
            if ($bestAttempt !== null) {
                $bestScore = (float) $bestAttempt->score;
                $bestAttemptAt = $bestAttempt->submitted_at ?? $bestAttempt->started_at;
                $statusLabel = 'dinilai';
            } elseif ($hasSubmitted) {
                $statusLabel = 'menunggu penilaian';
            }

            return [
                'student_id' => $student->student_id,
                'nim' => $student->nim,
                'full_name' => $student->full_name,
                'enrollment_status' => $student->enrollment_status,
                'attempts_count' => $studentAttempts->count(),
                'best_score' => $bestScore,
                'best_attempt_at' => $bestAttemptAt,
                'status_label' => $statusLabel,
            ];
        }));

        return [
            'rows' => $rows,
            'quiz' => $quiz,
            'summary' => $this->quizSummary($quiz, $offering),
            'question_stats' => $this->questionStats($quiz),
        ];
    }

    /**
     * @param  array{q?: string|null, page?: int|string|null, per_page?: int|string|null}  $filters
     * @return array{rows: LengthAwarePaginator<int, array<string, mixed>>, quizzes: array<int, array<string, mixed>>, quiz_averages: array<string, float|null>}
     */
    public function forOffering(CourseOffering $offering, array $filters, User $actor): array
    {
        Gate::forUser($actor)->authorize('viewSubmissions', $offering);

        // Finalisasi malas: rekap lintas kuis juga tidak boleh bergantung pada penjadwal.
        $this->attempts->expireDueForOffering($offering);

        $quizRows = DB::table('quizzes')
            ->join('course_sections', 'course_sections.id', '=', 'quizzes.course_section_id')
            ->where('course_sections.course_offering_id', $offering->id)
            ->whereIn('quizzes.status', ['published', 'closed'])
            ->whereNull('course_sections.deleted_at')
            ->orderBy('quizzes.close_at')
            ->orderBy('quizzes.created_at')
            ->orderBy('quizzes.id')
            ->select([
                'quizzes.id',
                'quizzes.title',
                'quizzes.status',
                'quizzes.close_at',
                'course_sections.title as section_title',
            ])
            ->get();

        $quizzes = $quizRows->map(fn (object $row): array => [
            'id' => $row->id,
            'title' => $row->title,
            'status' => $row->status,
            'close_at' => $row->close_at,
            'section_title' => $row->section_title,
        ])->all();

        $query = $this->studentQueryForOffering($offering);
        $term = trim((string) ($filters['q'] ?? ''));
        if ($term !== '') {
            if (mb_strlen($term) < 2) {
                throw ValidationException::withMessages([
                    'q' => 'Masukkan minimal 2 karakter untuk mencari mahasiswa.',
                ]);
            }

            $like = '%'.mb_strtolower($term).'%';
            $query->where(fn (QueryBuilder $students) => $students
                ->whereRaw('lower(students.nim) like ?', [$like])
                ->orWhereRaw('lower(students.full_name) like ?', [$like]));
        }

        $rows = $query
            ->orderBy('students.nim')
            ->orderBy('students.full_name')
            ->paginate(
                min(100, max(1, (int) ($filters['per_page'] ?? 20))),
                ['*'],
                'page',
                max(1, (int) ($filters['page'] ?? 1)),
            )
            ->withQueryString();

        $quizIds = array_column($quizzes, 'id');
        $studentIds = $rows->getCollection()->pluck('student_id')->all();

        $bestScores = $this->bestScoresForOffering($quizIds, $studentIds);

        $rows->setCollection($rows->getCollection()->map(function (object $student) use ($quizzes, $bestScores): array {
            $studentScores = $bestScores->get($student->student_id, collect())->keyBy('quiz_id');
            $cells = [];
            $scoresList = [];

            foreach ($quizzes as $q) {
                $record = $studentScores->get($q['id']);
                if ($record === null) {
                    $cells[$q['id']] = ['score' => null, 'status' => 'belum mengerjakan'];
                } elseif ($record->max_graded_score !== null) {
                    $score = (float) $record->max_graded_score;
                    $cells[$q['id']] = ['score' => $score, 'status' => 'dinilai'];
                    $scoresList[] = $score;
                } else {
                    $cells[$q['id']] = ['score' => null, 'status' => 'menunggu penilaian'];
                }
            }

            return [
                'student_id' => $student->student_id,
                'nim' => $student->nim,
                'full_name' => $student->full_name,
                'enrollment_status' => $student->enrollment_status,
                'cells' => $cells,
                'average_score' => $scoresList === [] ? null : round(array_sum($scoresList) / count($scoresList), 2),
            ];
        }));

        $quizAverages = [];
        if ($quizIds !== []) {
            $avgRows = DB::table('quiz_attempts')
                ->whereIn('quiz_id', $quizIds)
                ->where('status', 'graded')
                ->select('quiz_id', 'student_id')
                ->selectRaw('MAX(score) as best_score')
                ->groupBy('quiz_id', 'student_id')
                ->get()
                ->groupBy('quiz_id');

            foreach ($quizIds as $qId) {
                $qScores = $avgRows->get($qId, collect())->pluck('best_score');
                $quizAverages[$qId] = $qScores->isEmpty() ? null : round((float) $qScores->avg(), 2);
            }
        }

        return [
            'rows' => $rows,
            'quizzes' => $quizzes,
            'quiz_averages' => $quizAverages,
        ];
    }

    /**
     * @param  array{status?: string|null, q?: string|null}  $filters
     * @return array{filename: string, content: string}
     */
    public function csvForQuiz(Quiz $quiz, User $actor, array $filters = []): array
    {
        $quiz->loadMissing('section.courseOffering.course');
        $offering = $this->offering($quiz);
        Gate::forUser($actor)->authorize('viewSubmissions', $offering);
        $participantCount = $this->studentQueryForQuiz($offering, $quiz)->count();
        if ($participantCount > 5000) {
            throw ValidationException::withMessages(['report' => 'Jumlah peserta terlalu banyak untuk ekspor CSV.']);
        }

        $stream = fopen('php://temp', 'r+');
        $header = ['NIM', 'Nama', 'Status Kepesertaan', 'Status Kuis', 'Jumlah Percobaan', 'Skor Terbaik', 'Waktu Percobaan Terbaik'];
        fputcsv($stream, array_map($this->safeCell(...), $header), ';', '"', '');

        $page = 1;
        do {
            $report = $this->forQuiz($quiz, [...$filters, 'per_page' => 100, 'page' => $page], $actor);
            foreach ($report['rows'] as $row) {
                $scoreDisplay = match ($row['status_label']) {
                    'dinilai' => number_format((float) $row['best_score'], 2, ',', '.'),
                    'menunggu penilaian' => 'Menunggu penilaian',
                    default => '-',
                };
                $statusQuiz = match ($row['status_label']) {
                    'dinilai' => 'Dinilai',
                    'menunggu penilaian' => 'Menunggu penilaian',
                    default => 'Belum mengerjakan',
                };
                $timeDisplay = $row['best_attempt_at']
                    ? CarbonImmutable::parse((string) $row['best_attempt_at'], 'UTC')->setTimezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB'
                    : '-';
                fputcsv($stream, array_map($this->safeCell(...), [
                    $row['nim'],
                    $row['full_name'],
                    $this->enrollmentLabel($row['enrollment_status']),
                    $statusQuiz,
                    $row['attempts_count'],
                    $scoreDisplay,
                    $timeDisplay,
                ]), ';', '"', '');
            }
            $page++;
        } while ($page <= $report['rows']->lastPage());

        rewind($stream);
        $content = "\xEF\xBB\xBF".(string) stream_get_contents($stream);
        fclose($stream);

        $slug = Str::slug(
            $offering->course->code.'-'.$offering->class_code.'-'.$quiz->title.'-'.now('Asia/Jakarta')->format('Ymd')
        );

        return [
            'filename' => 'rekap-kuis-'.($slug !== '' ? $slug : 'kuis').'.csv',
            'content' => $content,
        ];
    }

    /**
     * @param  array{q?: string|null}  $filters
     * @return array{filename: string, content: string}
     */
    public function csvForOffering(CourseOffering $offering, User $actor, array $filters = []): array
    {
        Gate::forUser($actor)->authorize('viewSubmissions', $offering);
        $participantCount = $this->studentQueryForOffering($offering)->count();
        if ($participantCount > 5000) {
            throw ValidationException::withMessages(['report' => 'Jumlah peserta melebihi batas ekspor CSV.']);
        }

        $stream = fopen('php://temp', 'r+');
        $page = 1;
        do {
            $report = $this->forOffering($offering, [...$filters, 'per_page' => 100, 'page' => $page], $actor);
            $quizzes = $report['quizzes'];

            if ($page === 1) {
                $header = ['NIM', 'Nama', 'Status enrollment', 'Rata-rata nilai'];
                foreach ($quizzes as $q) {
                    $header[] = $q['section_title'].' - '.$q['title'];
                }
                fputcsv($stream, array_map($this->safeCell(...), $header), ';', '"', '');
            }

            foreach ($report['rows'] as $row) {
                $cells = [
                    $row['nim'],
                    $row['full_name'],
                    $this->enrollmentLabel($row['enrollment_status']),
                    $row['average_score'] === null ? '-' : number_format((float) $row['average_score'], 2, ',', '.'),
                ];

                foreach ($quizzes as $q) {
                    $cell = $row['cells'][$q['id']];
                    $cells[] = match ($cell['status']) {
                        'dinilai' => number_format((float) $cell['score'], 2, ',', '.'),
                        'menunggu penilaian' => 'Menunggu penilaian',
                        default => '-',
                    };
                }

                fputcsv($stream, array_map($this->safeCell(...), $cells), ';', '"', '');
            }

            $page++;
        } while ($page <= $report['rows']->lastPage());

        rewind($stream);
        $content = "\xEF\xBB\xBF".(string) stream_get_contents($stream);
        fclose($stream);

        $offering->loadMissing(['course', 'semester']);
        $slug = Str::slug(
            $offering->course->code.'-'.$offering->class_code.'-'.$offering->semester->name.'-'.now('Asia/Jakarta')->format('Ymd')
        );

        return [
            'filename' => 'rekap-kuis-kelas-'.($slug !== '' ? $slug : 'kelas').'.csv',
            'content' => $content,
        ];
    }

    private function offering(Quiz $quiz): CourseOffering
    {
        $offering = $quiz->section?->courseOffering;
        abort_unless($offering !== null, 404);

        return $offering;
    }

    private function studentQueryForQuiz(CourseOffering $offering, Quiz $quiz): QueryBuilder
    {
        return DB::table('enrollments')
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->where('enrollments.course_offering_id', $offering->id)
            ->where(function (QueryBuilder $participants) use ($quiz) {
                $participants->whereIn('enrollments.status', ['active', 'completed'])
                    ->orWhere(function (QueryBuilder $dropped) use ($quiz) {
                        $dropped->where('enrollments.status', 'dropped')
                            ->whereExists(function (QueryBuilder $history) use ($quiz) {
                                $history->selectRaw('1')
                                    ->from('quiz_attempts')
                                    ->whereColumn('quiz_attempts.student_id', 'enrollments.student_id')
                                    ->where('quiz_attempts.quiz_id', $quiz->id);
                            });
                    });
            })
            ->select([
                'students.id as student_id',
                'students.nim',
                'students.full_name',
                'enrollments.status as enrollment_status',
            ]);
    }

    private function studentQueryForOffering(CourseOffering $offering): QueryBuilder
    {
        return DB::table('enrollments')
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->where('enrollments.course_offering_id', $offering->id)
            ->where(function (QueryBuilder $participants) use ($offering) {
                $participants->whereIn('enrollments.status', ['active', 'completed'])
                    ->orWhere(function (QueryBuilder $dropped) use ($offering) {
                        $dropped->where('enrollments.status', 'dropped')
                            ->whereExists(function (QueryBuilder $history) use ($offering) {
                                $history->selectRaw('1')
                                    ->from('quiz_attempts')
                                    ->join('quizzes', 'quizzes.id', '=', 'quiz_attempts.quiz_id')
                                    ->join('course_sections', 'course_sections.id', '=', 'quizzes.course_section_id')
                                    ->whereColumn('quiz_attempts.student_id', 'enrollments.student_id')
                                    ->where('course_sections.course_offering_id', $offering->id)
                                    ->whereIn('quizzes.status', ['published', 'closed']);
                            });
                    });
            })
            ->select([
                'students.id as student_id',
                'students.nim',
                'students.full_name',
                'enrollments.status as enrollment_status',
            ]);
    }

    /** @return Collection<int, object> */
    private function studentAttempts(Quiz $quiz, array $studentIds): Collection
    {
        if ($studentIds === []) {
            return collect();
        }

        return DB::table('quiz_attempts')
            ->where('quiz_id', $quiz->id)
            ->whereIn('student_id', $studentIds)
            ->select(['student_id', 'status', 'score', 'submitted_at', 'started_at'])
            ->get();
    }

    /** @return Collection<string, Collection<int, object>> */
    private function bestScoresForOffering(array $quizIds, array $studentIds): Collection
    {
        if ($quizIds === [] || $studentIds === []) {
            return collect();
        }

        return DB::table('quiz_attempts')
            ->whereIn('quiz_id', $quizIds)
            ->whereIn('student_id', $studentIds)
            ->select('student_id', 'quiz_id')
            ->selectRaw("MAX(CASE WHEN status = 'graded' THEN score END) as max_graded_score")
            ->groupBy('student_id', 'quiz_id')
            ->get()
            ->groupBy('student_id');
    }

    /** @return array<string, int|float|null> */
    private function quizSummary(Quiz $quiz, CourseOffering $offering): array
    {
        $totalEligible = $this->studentQueryForQuiz($offering, $quiz)->count();
        $attemptedStudents = DB::table('quiz_attempts')
            ->where('quiz_id', $quiz->id)
            ->distinct('student_id')
            ->count('student_id');

        $bestPerStudent = DB::table('quiz_attempts')
            ->where('quiz_id', $quiz->id)
            ->where('status', 'graded')
            ->select('student_id')
            ->selectRaw('MAX(score) as best_score')
            ->groupBy('student_id')
            ->get();

        $scores = $bestPerStudent->pluck('best_score')->map(fn ($s) => (float) $s);

        return [
            'participant_count' => $totalEligible,
            'attempted_count' => $attemptedStudents,
            'not_attempted_count' => max(0, $totalEligible - $attemptedStudents),
            'graded_student_count' => $scores->count(),
            'average_score' => $scores->isEmpty() ? null : round((float) $scores->avg(), 2),
            'max_score' => $scores->isEmpty() ? null : (float) $scores->max(),
            'min_score' => $scores->isEmpty() ? null : (float) $scores->min(),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private function questionStats(Quiz $quiz): array
    {
        $stats = [];
        $questionIds = $quiz->questions->pluck('id')->all();
        if ($questionIds === []) {
            return [];
        }

        $answerAggs = DB::table('quiz_answers')
            ->whereIn('quiz_question_id', $questionIds)
            ->select('quiz_question_id')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN is_correct THEN 1 ELSE 0 END) as correct_count')
            ->selectRaw('SUM(CASE WHEN graded_at IS NOT NULL THEN 1 ELSE 0 END) as graded_count')
            ->selectRaw('AVG(score) as avg_score')
            ->groupBy('quiz_question_id')
            ->get()
            ->keyBy('quiz_question_id');

        $optionCounts = DB::table('quiz_answers')
            ->whereIn('quiz_question_id', $questionIds)
            ->whereNotNull('quiz_option_id')
            ->select('quiz_question_id', 'quiz_option_id')
            ->selectRaw('COUNT(*) as pick_count')
            ->groupBy('quiz_question_id', 'quiz_option_id')
            ->get()
            ->groupBy('quiz_question_id');

        foreach ($quiz->questions as $question) {
            $agg = $answerAggs->get($question->id);
            $total = (int) ($agg->total ?? 0);

            if ($question->question_type === 'essay') {
                $graded = (int) ($agg->graded_count ?? 0);
                $stats[$question->id] = [
                    'type' => 'essay',
                    'question_text' => $question->question_text,
                    'total' => $total,
                    'graded_count' => $graded,
                    'ungraded_count' => max(0, $total - $graded),
                    'average_score' => ($agg && $agg->avg_score !== null) ? round((float) $agg->avg_score, 2) : null,
                ];
            } else {
                $correct = (int) ($agg->correct_count ?? 0);
                $picks = $optionCounts->get($question->id, collect())->pluck('pick_count', 'quiz_option_id')->all();
                $dist = [];
                foreach ($question->options as $opt) {
                    $dist[$opt->id] = [
                        'option_text' => $opt->option_text,
                        'is_correct' => (bool) $opt->is_correct,
                        'count' => (int) ($picks[$opt->id] ?? 0),
                    ];
                }
                $stats[$question->id] = [
                    'type' => 'objective',
                    'question_text' => $question->question_text,
                    'total' => $total,
                    'correct_percentage' => $total > 0 ? round(($correct / $total) * 100, 2) : 0.0,
                    'distribution' => $dist,
                ];
            }
        }

        return $stats;
    }

    private function enrollmentLabel(string $status): string
    {
        return match ($status) {
            'completed' => 'Selesai',
            'dropped' => 'Mengundurkan diri',
            default => 'Aktif',
        };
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
