<?php

use App\Models\User;
use App\Services\Auth\AuthService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config([
        'sanctum.stateful' => ['localhost:8000'],
        'lms.allowed_email_domains' => ['trunojoyo.ac.id'],
    ]);
    $this->withoutVite();
});

function praWebUrl(User $target): string
{
    return "/admin/pengguna/{$target->id}/reset-password";
}

function praApiUrl(User $target): string
{
    return "/api/v1/users/{$target->id}/reset-password";
}

function praAs(User $user)
{
    return test()->flushSession()->actingAs($user, 'web')->withHeaders(statefulHeaders());
}

function praSuperTarget(): User
{
    $user = User::factory()->create([
        'name' => 'Super Admin Target',
        'email' => 'super.target.pra@trunojoyo.ac.id',
        'password' => TEST_PASSWORD,
    ]);
    $user->assignRole('super_admin');

    return $user;
}

it('menerapkan matriks akses reset sandi di web', function () {
    $si = studyProgram();
    $ti = otherProgram();
    $superAdmin = makeSuperAdmin();
    $siAdmin = makeAdminProdi($si, 'admin.si.pra@trunojoyo.ac.id');

    $siStudent = makeStudentUser('330411100001');
    $siStudent->assignRole('mahasiswa');
    $siLecturer = makeLecturerUser('0733000001');
    $siLecturer->assignRole('dosen');

    $tiStudent = makeStudentUser('330411100002');
    $tiStudent->assignRole('mahasiswa');
    $tiStudent->student->update(['study_program_id' => $ti->id]);

    $otherAdmin = makeAdminProdi($ti, 'admin.ti.pra@trunojoyo.ac.id');
    $kaprodi = makeLecturerUser('0733000002');
    $kaprodi->assignRole(['dosen', 'kaprodi']);
    $superTarget = praSuperTarget();

    $this->actingAs($superAdmin)->post(praWebUrl($siStudent))->assertRedirect();
    Auth::forgetGuards();
    $this->actingAs($superAdmin)->post(praWebUrl($superTarget))->assertRedirect();
    Auth::forgetGuards();
    $this->actingAs($superAdmin)->post(praWebUrl($otherAdmin))->assertRedirect();
    Auth::forgetGuards();
    $this->actingAs($superAdmin)->post(praWebUrl($kaprodi))->assertRedirect();
    Auth::forgetGuards();
    $this->actingAs($superAdmin)->post(praWebUrl($superAdmin))->assertForbidden();

    Auth::forgetGuards();
    $this->actingAs($siAdmin)->post(praWebUrl($siStudent))->assertRedirect();
    Auth::forgetGuards();
    $this->actingAs($siAdmin)->post(praWebUrl($siLecturer))->assertRedirect();
    Auth::forgetGuards();
    $this->actingAs($siAdmin)->post(praWebUrl($tiStudent))->assertForbidden();
    Auth::forgetGuards();
    $this->actingAs($siAdmin)->post(praWebUrl($otherAdmin))->assertForbidden();
    Auth::forgetGuards();
    $this->actingAs($siAdmin)->post(praWebUrl($kaprodi))->assertForbidden();
    Auth::forgetGuards();
    $this->actingAs($siAdmin)->post(praWebUrl($superTarget))->assertForbidden();
    Auth::forgetGuards();
    $this->actingAs($siAdmin)->post(praWebUrl($siAdmin))->assertForbidden();

    foreach ([$siLecturer, $kaprodi, $siStudent] as $actor) {
        Auth::forgetGuards();
        $this->actingAs($actor)->post(praWebUrl($superTarget))->assertForbidden();
    }
});

it('menerapkan matriks akses reset sandi di API', function () {
    $si = studyProgram();
    $ti = otherProgram();
    $superAdmin = makeSuperAdmin();
    $siAdmin = makeAdminProdi($si, 'admin.si.pra@trunojoyo.ac.id');

    $siStudent = makeStudentUser('330411100003');
    $siStudent->assignRole('mahasiswa');
    $siLecturer = makeLecturerUser('0733000003');
    $siLecturer->assignRole('dosen');

    $tiStudent = makeStudentUser('330411100004');
    $tiStudent->assignRole('mahasiswa');
    $tiStudent->student->update(['study_program_id' => $ti->id]);

    $otherAdmin = makeAdminProdi($ti, 'admin.ti.pra@trunojoyo.ac.id');
    $kaprodi = makeLecturerUser('0733000004');
    $kaprodi->assignRole(['dosen', 'kaprodi']);
    $superTarget = praSuperTarget();

    praAs($superAdmin)->postJson(praApiUrl($siStudent))->assertOk();
    Auth::forgetGuards();
    praAs($superAdmin)->postJson(praApiUrl($superTarget))->assertOk();
    Auth::forgetGuards();
    praAs($superAdmin)->postJson(praApiUrl($otherAdmin))->assertOk();
    Auth::forgetGuards();
    praAs($superAdmin)->postJson(praApiUrl($kaprodi))->assertOk();
    Auth::forgetGuards();
    praAs($superAdmin)->postJson(praApiUrl($superAdmin))->assertForbidden();

    Auth::forgetGuards();
    praAs($siAdmin)->postJson(praApiUrl($siStudent))->assertOk();
    Auth::forgetGuards();
    praAs($siAdmin)->postJson(praApiUrl($siLecturer))->assertOk();
    Auth::forgetGuards();
    praAs($siAdmin)->postJson(praApiUrl($tiStudent))->assertForbidden();
    Auth::forgetGuards();
    praAs($siAdmin)->postJson(praApiUrl($otherAdmin))->assertForbidden();
    Auth::forgetGuards();
    praAs($siAdmin)->postJson(praApiUrl($kaprodi))->assertForbidden();
    Auth::forgetGuards();
    praAs($siAdmin)->postJson(praApiUrl($superTarget))->assertForbidden();
    Auth::forgetGuards();
    praAs($siAdmin)->postJson(praApiUrl($siAdmin))->assertForbidden();

    foreach ([$siLecturer, $kaprodi, $siStudent] as $actor) {
        Auth::forgetGuards();
        praAs($actor)->postJson(praApiUrl($superTarget))->assertForbidden();
    }
});

it('mereset sandi lewat admin: sandi lama gagal, sementara berlaku, sesi dan token diputus', function () {
    $admin = makeSuperAdmin();
    $mhs = makeStudentUser('330411100010');
    $mhs->assignRole('mahasiswa');

    DB::table('sessions')->insert([
        'id' => 'pra-session',
        'user_id' => $mhs->id,
        'payload' => 'x',
        'last_activity' => time(),
    ]);
    $mhs->createToken('uji');

    $response = $this->actingAs($admin)->post(praWebUrl($mhs))->assertRedirect(route('admin.users.index'));
    $temporary = $response->getSession()->get('temporary_password');

    expect($temporary)->toBeString();

    $mhs->refresh();

    expect(Hash::check(TEST_PASSWORD, $mhs->password))->toBeFalse()
        ->and(Hash::check($temporary, $mhs->password))->toBeTrue()
        ->and($mhs->must_change_password)->toBeTrue()
        ->and(DB::table('sessions')->where('user_id', $mhs->id)->count())->toBe(0)
        ->and($mhs->tokens()->count())->toBe(0);

    $auth = app(AuthService::class);

    expect(fn () => $auth->attempt($mhs->email, TEST_PASSWORD))->toThrow(ValidationException::class);
    expect($auth->attempt($mhs->email, $temporary)->is($mhs))->toBeTrue();

    Auth::forgetGuards();
    $this->actingAs($mhs->fresh())->get('/dashboard')->assertRedirect('/password/change');
});

it('menampilkan kata sandi sementara hanya sekali di web', function () {
    $admin = makeSuperAdmin();
    $mhs = makeStudentUser('330411100011');
    $mhs->assignRole('mahasiswa');

    $response = $this->actingAs($admin)->post(praWebUrl($mhs))->assertRedirect();
    $temporary = $response->getSession()->get('temporary_password');

    Auth::forgetGuards();
    $this->actingAs($admin)->get(route('admin.users.index'))->assertOk()->assertSee($temporary);

    Auth::forgetGuards();
    $this->actingAs($admin)->get(route('admin.users.index'))->assertOk()->assertDontSee($temporary);
});

it('mencatat audit reset admin tanpa menyimpan kata sandi', function () {
    $admin = makeSuperAdmin();
    $mhs = makeStudentUser('330411100012');
    $mhs->assignRole('mahasiswa');

    $response = $this->actingAs($admin)->post(praWebUrl($mhs))->assertRedirect();
    $temporary = $response->getSession()->get('temporary_password');

    $row = DB::table('audit_logs')
        ->where('action', 'user.password_reset_by_admin')
        ->latest('created_at')
        ->first();

    expect($row)->not->toBeNull()
        ->and($row->user_id)->toBe($admin->id)
        ->and($row->entity_id)->toBe($mhs->id);

    expect(json_encode((array) $row))->not->toContain($temporary);
});

it('menolak reset akun nonaktif dan akun terhapus', function () {
    $admin = makeSuperAdmin();

    $inactive = makeStudentUser('330411100013', ['is_active' => false]);
    $inactive->assignRole('mahasiswa');

    $this->actingAs($admin)
        ->from(route('admin.users.index'))
        ->post(praWebUrl($inactive))
        ->assertRedirect(route('admin.users.index'))
        ->assertSessionHasErrors('user');

    expect(Hash::check(TEST_PASSWORD, $inactive->fresh()->password))->toBeTrue();

    Auth::forgetGuards();
    praAs($admin)->postJson(praApiUrl($inactive))
        ->assertStatus(422)
        ->assertJsonValidationErrors('user');

    Auth::forgetGuards();
    $deleted = makeStudentUser('330411100014');
    $deleted->assignRole('mahasiswa');
    $deleted->delete();

    $this->actingAs($admin)->post(praWebUrl($deleted))->assertNotFound();
});

it('membatasi reset sandi per admin lewat web', function () {
    $admin = makeSuperAdmin();
    $mhs = makeStudentUser('330411100015');
    $mhs->assignRole('mahasiswa');

    for ($i = 0; $i < 10; $i++) {
        Auth::forgetGuards();
        $this->actingAs($admin)->post(praWebUrl($mhs))->assertRedirect();
    }

    Auth::forgetGuards();
    $this->actingAs($admin)->post(praWebUrl($mhs))->assertStatus(429);
});

it('membatasi reset sandi per admin lewat API', function () {
    $admin = makeSuperAdmin();
    $mhs = makeStudentUser('330411100016');
    $mhs->assignRole('mahasiswa');

    for ($i = 0; $i < 10; $i++) {
        Auth::forgetGuards();
        praAs($admin)->postJson(praApiUrl($mhs))->assertOk();
    }

    Auth::forgetGuards();
    praAs($admin)->postJson(praApiUrl($mhs))->assertStatus(429);
});
