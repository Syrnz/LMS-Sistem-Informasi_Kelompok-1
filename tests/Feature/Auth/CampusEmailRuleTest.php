<?php

use App\Rules\CampusEmail;
use Illuminate\Support\Facades\Validator;

function passesCampusEmail(string $email): bool
{
    return Validator::make(['email' => $email], ['email' => [new CampusEmail]])->passes();
}

it('lolos semua email bila domain belum dikonfigurasi', function () {
    config(['lms.allowed_email_domains' => []]);

    expect(passesCampusEmail('siapa@gmail.com'))->toBeTrue();
});

it('hanya mengizinkan domain kampus dan subdomainnya', function () {
    config(['lms.allowed_email_domains' => ['kampus.ac.id']]);

    expect(passesCampusEmail('dosen@kampus.ac.id'))->toBeTrue()
        ->and(passesCampusEmail('mhs@student.kampus.ac.id'))->toBeTrue()
        ->and(passesCampusEmail('mhs@gmail.com'))->toBeFalse()
        ->and(passesCampusEmail('mhs@palsukampus.ac.id'))->toBeFalse()
        ->and(passesCampusEmail('mhs@kampus.ac.id.evil.com'))->toBeFalse();
});
