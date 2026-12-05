<?php

use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\CourseSection;
use App\Models\Enrollment;
use App\Models\OfferingLecturer;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['sanctum.stateful' => ['localhost:8000']]);
    $this->withoutVite();
    Storage::fake('supabase');
});

it('renders all quiz web pages correctly for authorized roles and restricts unauthorized access', function () {
    $year = academicYearFixture(['name' => '2025/2026 Web Render']);
    $semester = semesterFixture($year);
    $course = Course::create([
        'study_program_id' => studyProgram()->id,
        'code' => 'WEB101',
        'name' => 'Matakuliah Web Render',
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

    $lecturer = makeLecturerUser('07998801');
    $lecturer->assignRole('dosen');
    OfferingLecturer::create([
        'course_offering_id' => $offering->id,
        'lecturer_id' => $lecturer->lecturer->id,
        'teaching_role' => 'coordinator',
    ]);

    $assistant = makeLecturerUser('07998802');
    $assistant->assignRole('dosen');
    OfferingLecturer::create([
        'course_offering_id' => $offering->id,
        'lecturer_id' => $assistant->lecturer->id,
        'teaching_role' => 'assistant',
    ]);

    $student = makeStudentUser('231411105555');
    $student->assignRole('mahasiswa');
    Enrollment::create([
        'course_offering_id' => $offering->id,
        'student_id' => $student->student->id,
        'status' => 'active',
    ]);

    $section = CourseSection::create([
        'course_offering_id' => $offering->id,
        'title' => 'Bagian Web Render',
        'position' => 1,
        'is_published' => true,
    ]);

    $quiz = Quiz::create([
        'course_section_id' => $section->id,
        'title' => 'Kuis Render Web',
        'duration_minutes' => 30,
        'max_attempts' => 2,
        'result_visibility' => 'after_submit',
        'status' => 'published',
        'created_by' => $lecturer->id,
    ]);

    $question = QuizQuestion::create([
        'quiz_id' => $quiz->id,
        'question_text' => 'Soal render',
        'question_type' => 'essay',
        'points' => 10,
        'position' => 1,
    ]);

    $attempt = QuizAttempt::create([
        'quiz_id' => $quiz->id,
        'student_id' => $student->student->id,
        'attempt_number' => 1,
        'started_at' => now(),
        'submitted_at' => now(),
        'status' => 'submitted',
    ]);

    // 1. /kuis index (dosen vs mahasiswa)
    $this->actingAs($lecturer)->get('/kuis')->assertOk()->assertSee('Pilih kelas');
    $this->actingAs($student)->get('/kuis')->assertOk()->assertSee('Kuis dari kelas yang saya ikuti');

    // 2. Class quiz index
    $this->actingAs($lecturer)->get("/kelas-saya/{$offering->id}/kuis")->assertOk()->assertSee('Kuis Render Web');
    $this->actingAs($student)->get("/kelas-saya/{$offering->id}/kuis")->assertOk()->assertSee('Kuis Render Web');

    // 3. Quiz show (detail kuis)
    $this->actingAs($lecturer)->get("/kelas-saya/{$offering->id}/kuis/{$quiz->id}")->assertOk()->assertSee('Pengaturan kuis');
    $this->actingAs($student)->get("/kelas-saya/{$offering->id}/kuis/{$quiz->id}")->assertOk()->assertSee('Mulai percobaan');

    // 4. Grading index, show, report per kuis, offering report
    $this->actingAs($lecturer)->get("/kelas-saya/{$offering->id}/kuis/{$quiz->id}/penilaian")->assertOk()->assertSee($student->student->full_name);
    $this->actingAs($lecturer)->get("/kelas-saya/{$offering->id}/kuis/{$quiz->id}/penilaian/{$attempt->id}")->assertOk()->assertSee('Nilai Esai');
    $this->actingAs($lecturer)->get("/kelas-saya/{$offering->id}/kuis/{$quiz->id}/penilaian/rekap?q=Mahasiswa")->assertOk()->assertSee('Rekap Nilai Mahasiswa');
    $this->actingAs($lecturer)->get("/kelas-saya/{$offering->id}/rekap-kuis")->assertOk()->assertSee('Rekap Kuis Kelas');

    // 5. Student result page
    $this->actingAs($student)->get("/kelas-saya/{$offering->id}/kuis/{$quiz->id}/hasil/{$attempt->id}")->assertOk()->assertSee('Tinjauan jawaban');

    // 6. Unauthorized checks (assistant, outsider)
    $outsider = makeStudentUser('231411105556');
    $outsider->assignRole('mahasiswa');

    $this->actingAs($assistant)->get("/kelas-saya/{$offering->id}/kuis/{$quiz->id}/penilaian")->assertOk();
    $this->actingAs($assistant)->get("/kelas-saya/{$offering->id}/kuis/{$quiz->id}/penilaian/{$attempt->id}")->assertOk();
    $this->actingAs($assistant)->get("/kelas-saya/{$offering->id}/kuis/{$quiz->id}/penilaian/rekap")->assertOk();
    $this->actingAs($outsider)->get("/kelas-saya/{$offering->id}/kuis/{$quiz->id}/penilaian")->assertForbidden();
});
