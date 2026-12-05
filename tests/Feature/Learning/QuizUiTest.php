<?php

use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\CourseSection;
use App\Models\Enrollment;
use App\Models\OfferingLecturer;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    Storage::fake('supabase');
});

/**
 * @return array{offering: CourseOffering, user: User, quiz: Quiz}
 */
function quizUiFixture(
    string $userKind = 'coordinator',
    string $offeringStatus = 'active',
    string $quizStatus = 'draft',
): array {
    $year = academicYearFixture(['name' => '2025/2026 Kuis UI']);
    $semester = semesterFixture($year);
    $course = Course::create([
        'study_program_id' => studyProgram()->id,
        'code' => 'QUI001',
        'name' => 'Kelas Kuis UI',
        'credits' => 3,
    ]);
    $offering = CourseOffering::create([
        'course_id' => $course->id,
        'semester_id' => $semester->id,
        'class_code' => 'A',
        'capacity' => 30,
        'delivery_mode' => 'offline',
        'status' => $offeringStatus,
    ]);
    if (in_array($userKind, ['coordinator', 'lecturer', 'assistant'], true)) {
        $user = makeLecturerUser('07998801');
        $user->assignRole('dosen');
        OfferingLecturer::create([
            'course_offering_id' => $offering->id,
            'lecturer_id' => $user->lecturer->id,
            'teaching_role' => $userKind,
        ]);
    } elseif ($userKind === 'admin_prodi') {
        $user = makeAdminProdi(studyProgram(), 'quiz-ui-admin@trunojoyo.ac.id');
    } elseif ($userKind === 'super_admin') {
        $user = makeSuperAdmin();
    } else {
        $user = makeStudentUser('231411109911');
        $user->assignRole('mahasiswa');
        Enrollment::create([
            'course_offering_id' => $offering->id,
            'student_id' => $user->student->id,
            'status' => 'active',
        ]);
    }

    $section = CourseSection::create([
        'course_offering_id' => $offering->id,
        'title' => 'Bagian Kuis UI',
        'position' => 1,
        'is_published' => true,
    ]);
    $quiz = Quiz::create([
        'course_section_id' => $section->id,
        'title' => 'Kuis Draf UI',
        'duration_minutes' => 30,
        'max_attempts' => 2,
        'result_visibility' => 'after_close',
        'status' => $quizStatus,
        'created_by' => $user->id,
    ]);

    return ['offering' => $offering, 'user' => $user, 'quiz' => $quiz];
}

it('renders quiz management forms for users allowed by policy', function (string $userKind) {
    ['offering' => $offering, 'user' => $user, 'quiz' => $quiz] = quizUiFixture($userKind);

    $classResponse = $this->actingAs($user)->get(route('my-classes.quizzes.index', $offering));

    $classResponse->assertOk()
        ->assertSee('Tambah kuis')
        ->assertSee('action="'.route('my-classes.quizzes.store', $offering).'"', false)
        ->assertSee('name="_token"', false);

    $detailResponse = $this->actingAs($user)->get(route('my-classes.quizzes.show', [$offering, $quiz]));

    $detailResponse->assertOk()
        ->assertSee('Tambah soal')
        ->assertSee('action="'.route('my-classes.quizzes.questions.store', [$offering, $quiz]).'"', false)
        ->assertSee('Terbitkan kuis')
        ->assertSee('action="'.route('my-classes.quizzes.publish', [$offering, $quiz]).'"', false);
})->with([
    'coordinator' => 'coordinator',
    'lecturer' => 'lecturer',
    'program administrator' => 'admin_prodi',
    'super administrator' => 'super_admin',
]);

it('hides quiz management controls when policy denies management', function (
    string $userKind,
    string $offeringStatus,
    string $quizStatus,
) {
    ['offering' => $offering, 'user' => $user, 'quiz' => $quiz] = quizUiFixture(
        $userKind,
        $offeringStatus,
        $quizStatus,
    );

    $classResponse = $this->actingAs($user)->get(route('my-classes.quizzes.index', $offering));

    $classResponse->assertOk()
        ->assertDontSee('Tambah kuis')
        ->assertDontSee('action="'.route('my-classes.quizzes.store', $offering).'"', false);

    $detailResponse = $this->actingAs($user)->get(route('my-classes.quizzes.show', [$offering, $quiz]));

    $detailResponse->assertOk()
        ->assertDontSee('Tambah soal')
        ->assertDontSee('action="'.route('my-classes.quizzes.questions.store', [$offering, $quiz]).'"', false)
        ->assertDontSee('Terbitkan kuis')
        ->assertDontSee('action="'.route('my-classes.quizzes.publish', [$offering, $quiz]).'"', false);
})->with([
    'assistant' => ['assistant', 'active', 'published'],
    'student' => ['student', 'active', 'published'],
    'completed class' => ['coordinator', 'completed', 'published'],
    'cancelled class' => ['coordinator', 'cancelled', 'published'],
]);

it('shows the locked state and hides question creation after an attempt exists', function () {
    ['offering' => $offering, 'user' => $user, 'quiz' => $quiz] = quizUiFixture();
    $student = makeStudentUser('231411109912');
    QuizAttempt::create([
        'quiz_id' => $quiz->id,
        'student_id' => $student->student->id,
        'attempt_number' => 1,
        'started_at' => now(),
        'status' => 'in_progress',
    ]);

    $response = $this->actingAs($user)->get(route('my-classes.quizzes.show', [$offering, $quiz]));

    $response->assertOk()
        ->assertSee('Soal dan pilihan jawaban dikunci setelah percobaan pertama.')
        ->assertDontSee('Tambah soal')
        ->assertDontSee('action="'.route('my-classes.quizzes.questions.store', [$offering, $quiz]).'"', false);
});
