<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

it('mereset kata sandi lewat command dan mencatat audit via cli', function () {
    $user = makeStudentUser('340411100001');
    $user->assignRole('mahasiswa');

    DB::table('sessions')->insert([
        'id' => 'prc-session',
        'user_id' => $user->id,
        'payload' => 'x',
        'last_activity' => time(),
    ]);
    $user->createToken('uji');

    $exit = Artisan::call('lms:reset-password', [
        'login' => $user->student->nim,
        '--force' => true,
    ]);
    $output = Artisan::output();

    expect($exit)->toBe(0)
        ->and($output)->toContain('Kata sandi sementara')
        ->and($output)->toContain('hanya ditampilkan sekali');

    preg_match('/Kata sandi sementara:\s*(\S+)/', $output, $matches);
    $temporary = $matches[1] ?? null;

    expect($temporary)->not->toBeNull();

    $user->refresh();

    expect(Hash::check($temporary, $user->password))->toBeTrue()
        ->and($user->must_change_password)->toBeTrue()
        ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0)
        ->and($user->tokens()->count())->toBe(0);

    $row = DB::table('audit_logs')
        ->where('action', 'user.password_reset_by_admin')
        ->latest('created_at')
        ->first();

    expect($row)->not->toBeNull()
        ->and($row->user_id)->toBeNull()
        ->and(json_decode($row->new_values, true)['via'])->toBe('cli');

    expect(json_encode((array) $row))->not->toContain($temporary);
});

it('command menolak login yang tidak ditemukan', function () {
    $exit = Artisan::call('lms:reset-password', [
        'login' => 'tidakada@kampus.test',
        '--force' => true,
    ]);

    expect($exit)->toBe(1)
        ->and(Artisan::output())->toContain('tidak ditemukan');
});

it('command menolak akun nonaktif', function () {
    $user = makeLecturerUser('0734000001', ['is_active' => false]);
    $user->assignRole('dosen');

    $exit = Artisan::call('lms:reset-password', [
        'login' => $user->lecturer->nidn,
        '--force' => true,
    ]);

    expect($exit)->toBe(1)
        ->and(Artisan::output())->toContain('nonaktif');
});

it('command mewajibkan --force ketika berjalan tanpa interaksi', function () {
    $user = makeStudentUser('340411100002');
    $user->assignRole('mahasiswa');

    $exit = Artisan::call('lms:reset-password', [
        'login' => $user->email,
        '--no-interaction' => true,
    ]);

    expect($exit)->toBe(1)
        ->and(Artisan::output())->toContain('--force');
});
