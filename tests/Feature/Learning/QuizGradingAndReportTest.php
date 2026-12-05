<?php

use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\CourseSection;
use App\Models\Enrollment;
use App\Models\OfferingLecturer;
use App\Services\Learning\QuizAttemptService;
use App\Services\Learning\QuizGradingService;
use App\Services\Learning\QuizQuestionService;
use App\Services\Learning\QuizReportService;
use App\Services\Learning\QuizService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['sanctum.stateful' => ['localhost:8000']]);
    $this->withoutVite();
    Storage::fake('supabase');
});

it('grades essay answers and updates attempt status, score and audit logs', function () {
    $year = academicYearFixture(['name' => '2025/2026 Grading']);
    $semester = semesterFixture($year);
    $course = Course::create([
        'study_program_id' => studyProgram()->id,
        'code' => 'GRD101',
        'name' => 'Matakuliah Penilaian',
        'credits' => 3,
    ]);
    $offering = CourseOffering::create([
        'course_id' => $course->id,
        'semester_id' => $semester->id,
        'class_code' => 'A',
        'capacity' => 30,
        'delivery_mode' => 'offline',
        'status' => 'active',
    ]);
    $lecturer = makeLecturerUser('07999901');
    $lecturer->assignRole('dosen');
    OfferingLecturer::create([
        'course_offering_id' => $offering->id,
        'lecturer_id' => $lecturer->lecturer->id,
        'teaching_role' => 'coordinator',
    ]);

    $section = CourseSection::create([
        'course_offering_id' => $offering->id,
        'title' => 'Bagian Esai',
        'position' => 1,
        'is_published' => true,
    ]);

    $quiz = app(QuizService::class)->create($offering, [
        'course_section_id' => $section->id,
        'title' => 'Kuis Esai',
        'duration_minutes' => 30,
        'max_attempts' => 1,
        'result_visibility' => 'after_submit',
    ], $lecturer);

    $question = app(QuizQuestionService::class)->create($offering, $quiz, [
        'question_text' => 'Jelaskan konsep Laravel!',
        'question_type' => 'essay',
        'points' => 10,
        'options' => [],
    ], $lecturer);

    $quiz->update(['status' => 'published']);

    $student = makeStudentUser('231411109999');
    $student->assignRole('mahasiswa');
    Enrollment::create([
        'course_offering_id' => $offering->id,
        'student_id' => $student->student->id,
        'status' => 'active',
    ]);

    $attempt = app(QuizAttemptService::class)->startOrResume($quiz, $student);
    app(QuizAttemptService::class)->saveAnswer(
        $attempt,
        $question,
        ['answer_text' => 'Laravel adalah framework PHP yang elegan.'],
        $student
    );
    $submittedAttempt = app(QuizAttemptService::class)->submit($attempt, $student);

    expect($submittedAttempt->status)->toBe('submitted')
        ->and($submittedAttempt->score)->toBeNull();

    $answer = $submittedAttempt->answers->first();
    $gradedAnswer = app(QuizGradingService::class)->gradeAnswer(
        $answer,
        8.50,
        'Penjelasan cukup baik.',
        $lecturer
    );

    expect($gradedAnswer->score)->toEqual(8.50)
        ->and($gradedAnswer->feedback)->toBe('Penjelasan cukup baik.')
        ->and($gradedAnswer->attempt->fresh()->status)->toBe('graded')
        ->and($gradedAnswer->attempt->fresh()->score)->toEqual(8.50)
        ->and(DB::table('audit_logs')->where('action', 'quiz_answer.graded')->exists())->toBeTrue();
});

it('supports bulk grading and report CSV generation safely', function () {
    $year = academicYearFixture(['name' => '2025/2026 Bulk']);
    $semester = semesterFixture($year);
    $course = Course::create([
        'study_program_id' => studyProgram()->id,
        'code' => 'BLK101',
        'name' => 'Matakuliah Bulk',
        'credits' => 3,
    ]);
    $offering = CourseOffering::create([
        'course_id' => $course->id,
        'semester_id' => $semester->id,
        'class_code' => 'A',
        'capacity' => 30,
        'delivery_mode' => 'offline',
        'status' => 'active',
    ]);
    $lecturer = makeLecturerUser('07999902');
    $lecturer->assignRole('dosen');
    OfferingLecturer::create([
        'course_offering_id' => $offering->id,
        'lecturer_id' => $lecturer->lecturer->id,
        'teaching_role' => 'coordinator',
    ]);

    $section = CourseSection::create([
        'course_offering_id' => $offering->id,
        'title' => 'Bagian Laporan',
        'position' => 1,
        'is_published' => true,
    ]);

    $quiz = app(QuizService::class)->create($offering, [
        'course_section_id' => $section->id,
        'title' => 'Kuis Laporan',
        'duration_minutes' => 30,
        'max_attempts' => 1,
        'result_visibility' => 'after_close',
    ], $lecturer);

    $question = app(QuizQuestionService::class)->create($offering, $quiz, [
        'question_text' => 'Tuliskan pendapatmu.',
        'question_type' => 'essay',
        'points' => 5,
        'options' => [],
    ], $lecturer);

    $quiz->update(['status' => 'published']);

    $student = makeStudentUser('231411108888');
    $student->assignRole('mahasiswa');
    Enrollment::create([
        'course_offering_id' => $offering->id,
        'student_id' => $student->student->id,
        'status' => 'active',
    ]);

    $attempt = app(QuizAttemptService::class)->startOrResume($quiz, $student);
    app(QuizAttemptService::class)->saveAnswer(
        $attempt,
        $question,
        ['answer_text' => '=HYPERLINK("http://malicious.test")'],
        $student
    );
    $submitted = app(QuizAttemptService::class)->submit($attempt, $student);

    $graded = app(QuizGradingService::class)->gradeMany($submitted, [
        ['quiz_answer_id' => $submitted->answers->first()->id, 'score' => 4.5, 'feedback' => 'Bagus'],
    ], $lecturer);

    expect($graded->status)->toBe('graded')
        ->and($graded->score)->toEqual(4.5);

    $report = app(QuizReportService::class)->forQuiz($quiz, [], $lecturer);
    expect($report['rows'])->not->toBeEmpty();

    $this->travelTo(CarbonImmutable::parse('2026-12-04 12:00:00', 'Asia/Jakarta'));
    $csv = app(QuizReportService::class)->csvForQuiz($quiz, $lecturer);
    expect($csv['content'])->toContain("\xEF\xBB\xBF")
        ->and($csv['content'])->toContain('NIM')
        ->and($csv['filename'])->toBe('rekap-kuis-blk101-a-kuis-laporan-20261204.csv');
});

it('allows grading on completed or cancelled classes', function (string $status) {
    $year = academicYearFixture(['name' => '2025/2026 Completed Grading '.$status]);
    $semester = semesterFixture($year);
    $course = Course::create([
        'study_program_id' => studyProgram()->id,
        'code' => 'CMP101',
        'name' => 'Matakuliah Selesai',
        'credits' => 3,
    ]);
    $offering = CourseOffering::create([
        'course_id' => $course->id,
        'semester_id' => $semester->id,
        'class_code' => 'A',
        'capacity' => 30,
        'delivery_mode' => 'offline',
        'status' => 'active',
    ]);
    $lecturer = makeLecturerUser('07999903');
    $lecturer->assignRole('dosen');
    OfferingLecturer::create([
        'course_offering_id' => $offering->id,
        'lecturer_id' => $lecturer->lecturer->id,
        'teaching_role' => 'coordinator',
    ]);

    $section = CourseSection::create([
        'course_offering_id' => $offering->id,
        'title' => 'Bagian Esai Selesai',
        'position' => 1,
        'is_published' => true,
    ]);

    $quiz = app(QuizService::class)->create($offering, [
        'course_section_id' => $section->id,
        'title' => 'Kuis Esai Selesai',
        'duration_minutes' => 30,
        'max_attempts' => 1,
        'result_visibility' => 'after_submit',
    ], $lecturer);

    $question = app(QuizQuestionService::class)->create($offering, $quiz, [
        'question_text' => 'Soal Esai Selesai',
        'question_type' => 'essay',
        'points' => 10,
        'options' => [],
    ], $lecturer);

    $quiz->update(['status' => 'published']);

    $student = makeStudentUser('231411107777');
    $student->assignRole('mahasiswa');
    Enrollment::create([
        'course_offering_id' => $offering->id,
        'student_id' => $student->student->id,
        'status' => 'active',
    ]);

    $attempt = app(QuizAttemptService::class)->startOrResume($quiz, $student);
    app(QuizAttemptService::class)->saveAnswer(
        $attempt,
        $question,
        ['answer_text' => 'Jawaban sebelum kelas ditutup'],
        $student
    );
    $submitted = app(QuizAttemptService::class)->submit($attempt, $student);

    // Ubah status kelas menjadi completed / cancelled
    $offering->update(['status' => $status]);

    $answer = $submitted->answers->first();
    $gradedAnswer = app(QuizGradingService::class)->gradeAnswer(
        $answer,
        9.00,
        'Nilai diberikan setelah kelas selesai.',
        $lecturer
    );

    expect($gradedAnswer->score)->toEqual(9.00)
        ->and($gradedAnswer->attempt->fresh()->status)->toBe('graded');
})->with(['completed', 'cancelled']);

it('enforces result visibility rules accurately', function () {
    $year = academicYearFixture(['name' => '2025/2026 Visibility']);
    $semester = semesterFixture($year);
    $course = Course::create([
        'study_program_id' => studyProgram()->id,
        'code' => 'VIS101',
        'name' => 'Matakuliah Visibilitas',
        'credits' => 3,
    ]);
    $offering = CourseOffering::create([
        'course_id' => $course->id,
        'semester_id' => $semester->id,
        'class_code' => 'A',
        'capacity' => 30,
        'delivery_mode' => 'offline',
        'status' => 'active',
    ]);
    $lecturer = makeLecturerUser('07999904');
    $lecturer->assignRole('dosen');
    OfferingLecturer::create([
        'course_offering_id' => $offering->id,
        'lecturer_id' => $lecturer->lecturer->id,
        'teaching_role' => 'coordinator',
    ]);

    $section = CourseSection::create([
        'course_offering_id' => $offering->id,
        'title' => 'Bagian Visibilitas',
        'position' => 1,
        'is_published' => true,
    ]);

    $quizNever = app(QuizService::class)->create($offering, [
        'course_section_id' => $section->id,
        'title' => 'Kuis Never',
        'duration_minutes' => 30,
        'max_attempts' => 1,
        'result_visibility' => 'never',
    ], $lecturer);

    $questionNever = app(QuizQuestionService::class)->create($offering, $quizNever, [
        'question_text' => 'Soal 1',
        'question_type' => 'multiple_choice',
        'points' => 10,
        'options' => [
            ['text' => 'A', 'is_correct' => true],
            ['text' => 'B', 'is_correct' => false],
        ],
    ], $lecturer);

    $quizNever->update(['status' => 'published']);

    $student = makeStudentUser('231411106666');
    $student->assignRole('mahasiswa');
    Enrollment::create([
        'course_offering_id' => $offering->id,
        'student_id' => $student->student->id,
        'status' => 'active',
    ]);

    $attemptNever = app(QuizAttemptService::class)->startOrResume($quizNever, $student);
    app(QuizAttemptService::class)->saveAnswer(
        $attemptNever,
        $questionNever,
        ['quiz_option_id' => $questionNever->options->first()->id],
        $student
    );
    $submittedNever = app(QuizAttemptService::class)->submit($attemptNever, $student);

    expect($submittedNever->resultsVisible())->toBeFalse()
        ->and($submittedNever->scoreVisible())->toBeFalse();
});
