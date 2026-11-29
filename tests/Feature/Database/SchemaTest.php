<?php

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

const DOMAIN_TABLES = [
    'users', 'students', 'lecturers', 'user_study_programs', 'roles', 'permissions',
    'model_has_roles', 'model_has_permissions', 'role_has_permissions',
    'study_programs', 'academic_years', 'semesters', 'courses', 'course_offerings',
    'offering_lecturers', 'enrollments', 'offering_schedules',
    'course_sections', 'media_files', 'learning_materials', 'material_attachments',
    'assignments', 'assignment_submissions', 'submission_attempts', 'submission_attachments',
    'quizzes', 'quiz_questions', 'quiz_options', 'quiz_attempts', 'quiz_answers',
    'class_sessions', 'attendances', 'assessment_items', 'assessment_scores', 'final_grades',
    'announcement_categories', 'announcements', 'announcement_attachments', 'events', 'event_registrations',
    'discussion_threads', 'discussion_replies', 'notifications', 'audit_logs',
    'sync_runs', 'external_identity_maps',
];

it('membuat 46 tabel domain', function () {
    expect(DOMAIN_TABLES)->toHaveCount(46);

    foreach (DOMAIN_TABLES as $table) {
        expect(Schema::hasTable($table))->toBeTrue();
    }
});

it('membuat user dengan UUID dan soft delete', function () {
    $user = User::factory()->create();

    expect($user->id)->toBeString()->toHaveLength(36);

    $user->delete();

    expect(User::withTrashed()->find($user->id))->not->toBeNull()
        ->and(User::find($user->id))->toBeNull();
});

it('mengizinkan email yang sama setelah akun lama dihapus (soft delete)', function () {
    $old = User::factory()->create(['email' => 'sama@test.test']);
    $old->delete();

    User::factory()->create(['email' => 'sama@test.test']);

    expect(User::where('email', 'sama@test.test')->count())->toBe(1);
});

it('menjalankan seeder role dan permission', function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    expect(Role::pluck('name')->all())
        ->toContain('super_admin', 'admin_prodi', 'kaprodi', 'dosen', 'mahasiswa');
});

it('mendukung role pada user ber-UUID', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $user = User::factory()->create();

    $user->assignRole('dosen');

    expect($user->fresh()->hasRole('dosen'))->toBeTrue();
});
