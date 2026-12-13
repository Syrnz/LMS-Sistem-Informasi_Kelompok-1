<?php

namespace App\Services\Reports;

use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Agregat per kelas untuk laporan lintas kelas. Setiap agregat adalah satu query GROUP BY
 * (tanpa query per kelas) yang di-merge di PHP. Definisi angka ada di MetricDefinitions
 * dan mengikuti AttendanceReportService, AssignmentReportService, DashboardService, dan FinalGradeService.
 *
 * Aturan kompatibilitas PostgreSQL/SQLite: tidak ada alias SELECT di ORDER BY/HAVING/WHERE,
 * agregat bersyarat memakai SUM(CASE WHEN ...), pembagian dilakukan di PHP.
 */
class OfferingMetrics
{
    /**
     * @param  QueryBuilder|array<int, string>  $offeringIds  Subquery id kelas atau daftar id
     * @return array<string, QueryBuilder>
     */
    public function queries(QueryBuilder|array $offeringIds): array
    {
        $ids = fn (): QueryBuilder|array => $offeringIds instanceof QueryBuilder ? clone $offeringIds : $offeringIds;
        $participants = MetricDefinitions::PARTICIPANT_STATUSES;
        $attended = MetricDefinitions::ATTENDED_STATUSES;
        $reportedAssignments = MetricDefinitions::REPORTED_ASSIGNMENT_STATUSES;
        $submitted = MetricDefinitions::SUBMITTED_SUBMISSION_STATUSES;

        return [
            'participants' => DB::table('enrollments')
                ->whereIn('enrollments.course_offering_id', $ids())
                ->whereIn('enrollments.status', $participants)
                ->select('enrollments.course_offering_id')
                ->selectRaw('COUNT(*) AS participant_count')
                ->groupBy('enrollments.course_offering_id'),

            'sessions' => DB::table('class_sessions')
                ->whereIn('class_sessions.course_offering_id', $ids())
                ->where('class_sessions.status', MetricDefinitions::COUNTED_SESSION_STATUS)
                ->select('class_sessions.course_offering_id')
                ->selectRaw('COUNT(*) AS session_count')
                ->groupBy('class_sessions.course_offering_id'),

            'attendance' => DB::table('attendances')
                ->join('class_sessions', 'class_sessions.id', '=', 'attendances.class_session_id')
                ->join('enrollments', function ($join) use ($participants) {
                    $join->on('enrollments.course_offering_id', '=', 'class_sessions.course_offering_id')
                        ->on('enrollments.student_id', '=', 'attendances.student_id')
                        ->whereIn('enrollments.status', $participants);
                })
                ->whereIn('class_sessions.course_offering_id', $ids())
                ->where('class_sessions.status', MetricDefinitions::COUNTED_SESSION_STATUS)
                ->whereIn('attendances.status', $attended)
                ->select('class_sessions.course_offering_id')
                ->selectRaw('COUNT(*) AS attended_count')
                ->groupBy('class_sessions.course_offering_id'),

            'assignments' => DB::table('assignment_submissions')
                ->join('assignments', 'assignments.id', '=', 'assignment_submissions.assignment_id')
                ->join('course_sections', 'course_sections.id', '=', 'assignments.course_section_id')
                ->whereNull('course_sections.deleted_at')
                ->whereIn('course_sections.course_offering_id', $ids())
                ->whereIn('assignments.status', $reportedAssignments)
                ->whereIn('assignment_submissions.status', $submitted)
                ->select('course_sections.course_offering_id')
                ->selectRaw('COUNT(*) AS submitted_count')
                ->selectRaw("SUM(CASE WHEN assignment_submissions.status = 'graded' THEN 1 ELSE 0 END) AS graded_count")
                ->groupBy('course_sections.course_offering_id'),

            'pending_submissions' => DB::table('assignment_submissions')
                ->join('assignments', 'assignments.id', '=', 'assignment_submissions.assignment_id')
                ->join('course_sections', 'course_sections.id', '=', 'assignments.course_section_id')
                ->whereNull('course_sections.deleted_at')
                ->whereIn('course_sections.course_offering_id', $ids())
                ->where('assignment_submissions.status', MetricDefinitions::PENDING_SUBMISSION_STATUS)
                ->select('course_sections.course_offering_id')
                ->selectRaw('COUNT(*) AS pending_count')
                ->groupBy('course_sections.course_offering_id'),

            'pending_essays' => DB::table('quiz_answers')
                ->join('quiz_questions', 'quiz_questions.id', '=', 'quiz_answers.quiz_question_id')
                ->join('quiz_attempts', 'quiz_attempts.id', '=', 'quiz_answers.quiz_attempt_id')
                ->join('quizzes', 'quizzes.id', '=', 'quiz_attempts.quiz_id')
                ->join('course_sections', 'course_sections.id', '=', 'quizzes.course_section_id')
                ->whereNull('course_sections.deleted_at')
                ->whereIn('course_sections.course_offering_id', $ids())
                ->where('quiz_questions.question_type', 'essay')
                ->where('quiz_attempts.status', MetricDefinitions::PENDING_ATTEMPT_STATUS)
                ->whereNull('quiz_answers.graded_at')
                ->select('course_sections.course_offering_id')
                ->selectRaw('COUNT(*) AS pending_count')
                ->groupBy('course_sections.course_offering_id'),

            'final_grades' => DB::table('final_grades')
                ->whereIn('final_grades.course_offering_id', $ids())
                ->where('final_grades.status', MetricDefinitions::PUBLISHED_FINAL_GRADE_STATUS)
                ->select('final_grades.course_offering_id')
                ->selectRaw('COUNT(*) AS published_count')
                ->selectRaw('SUM(final_grades.final_score) AS score_sum')
                ->selectRaw('MIN(final_grades.published_at) AS first_published_at')
                ->groupBy('final_grades.course_offering_id'),

            'letters' => DB::table('final_grades')
                ->whereIn('final_grades.course_offering_id', $ids())
                ->where('final_grades.status', MetricDefinitions::PUBLISHED_FINAL_GRADE_STATUS)
                ->whereNotNull('final_grades.letter_grade')
                ->select('final_grades.course_offering_id', 'final_grades.letter_grade')
                ->selectRaw('COUNT(*) AS letter_count')
                ->groupBy('final_grades.course_offering_id', 'final_grades.letter_grade'),
        ];
    }

    /**
     * Jalankan semua agregat lalu gabungkan per kelas.
     *
     * @param  QueryBuilder|array<int, string>  $offeringIds
     * @return array<string, array<string, mixed>> dikunci id kelas; kelas tanpa data tidak ada di hasil
     */
    public function forOfferings(QueryBuilder|array $offeringIds): array
    {
        $queries = $this->queries($offeringIds);
        $merged = [];

        $ensure = function (string $id) use (&$merged): void {
            $merged[$id] ??= $this->empty();
        };

        foreach ($queries['participants']->get() as $row) {
            $ensure($row->course_offering_id);
            $merged[$row->course_offering_id]['participants'] = (int) $row->participant_count;
        }

        foreach ($queries['sessions']->get() as $row) {
            $ensure($row->course_offering_id);
            $merged[$row->course_offering_id]['completed_sessions'] = (int) $row->session_count;
        }

        foreach ($queries['attendance']->get() as $row) {
            $ensure($row->course_offering_id);
            $merged[$row->course_offering_id]['attended'] = (int) $row->attended_count;
        }

        foreach ($queries['assignments']->get() as $row) {
            $ensure($row->course_offering_id);
            $merged[$row->course_offering_id]['assignments_submitted'] = (int) $row->submitted_count;
            $merged[$row->course_offering_id]['assignments_graded'] = (int) $row->graded_count;
        }

        foreach ($queries['pending_submissions']->get() as $row) {
            $ensure($row->course_offering_id);
            $merged[$row->course_offering_id]['pending_assignments'] = (int) $row->pending_count;
        }

        foreach ($queries['pending_essays']->get() as $row) {
            $ensure($row->course_offering_id);
            $merged[$row->course_offering_id]['pending_essays'] = (int) $row->pending_count;
        }

        foreach ($queries['final_grades']->get() as $row) {
            $ensure($row->course_offering_id);
            $merged[$row->course_offering_id]['published_count'] = (int) $row->published_count;
            $merged[$row->course_offering_id]['final_score_sum'] = (float) $row->score_sum;
            $merged[$row->course_offering_id]['first_published_at'] = $row->first_published_at;
        }

        foreach ($queries['letters']->get() as $row) {
            $ensure($row->course_offering_id);

            if (array_key_exists($row->letter_grade, $merged[$row->course_offering_id]['letters'])) {
                $merged[$row->course_offering_id]['letters'][$row->letter_grade] = (int) $row->letter_count;
            }
        }

        return $merged;
    }

    /** Nilai awal untuk kelas yang tidak muncul di agregat mana pun. */
    public function empty(): array
    {
        return [
            'participants' => 0,
            'completed_sessions' => 0,
            'attended' => 0,
            'assignments_submitted' => 0,
            'assignments_graded' => 0,
            'pending_assignments' => 0,
            'pending_essays' => 0,
            'published_count' => 0,
            'final_score_sum' => 0.0,
            'first_published_at' => null,
            'letters' => array_fill_keys(MetricDefinitions::letters(), 0),
        ];
    }
}
