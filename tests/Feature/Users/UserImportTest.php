<?php

use App\Models\Lecturer;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

const STUDENT_HEADER = 'nim;nama;email;kode_prodi;tahun_masuk;telepon';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['sanctum.stateful' => ['localhost:8000'], 'lms.allowed_email_domains' => ['trunojoyo.ac.id']]);
    $this->withoutVite();
    studyProgram(); // SI
});

function csvUpload(string $content, string $name = 'impor.csv'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $content);
}

function importApi(User $actor, string $type, string $csv, string $name = 'impor.csv')
{
    return test()->actingAs($actor, 'web')->withHeaders(statefulHeaders())
        ->post('/api/v1/users/import', ['type' => $type, 'file' => csvUpload($csv, $name)], ['Accept' => 'application/json']);
}

function importWeb(User $actor, string $type, string $csv)
{
    return test()->actingAs($actor)->post('/admin/pengguna/impor', ['type' => $type, 'file' => csvUpload($csv)]);
}

// ------------------------------------------------------------------ API

it('mengimpor mahasiswa dan mengembalikan kata sandi sementara', function () {
    $csv = STUDENT_HEADER."\n"
        ."220411100101;Andi Pratama;andi@student.trunojoyo.ac.id;SI;2022;08123\n"
        ."220411100102;Budi Santoso;budi@student.trunojoyo.ac.id;si;2022;\n";

    $response = importApi(makeSuperAdmin(), 'mahasiswa', $csv)
        ->assertOk()
        ->assertJsonPath('data.created_count', 2)
        ->assertJsonPath('data.failed_count', 0)
        ->assertJsonCount(2, 'meta.credentials');

    $andi = User::where('email', 'andi@student.trunojoyo.ac.id')->firstOrFail();
    $password = collect($response->json('meta.credentials'))->firstWhere('email', 'andi@student.trunojoyo.ac.id')['password'];

    expect($andi->must_change_password)->toBeTrue()
        ->and($andi->hasRole('mahasiswa'))->toBeTrue()
        ->and($andi->student->nim)->toBe('220411100101')
        ->and($andi->student->phone)->toBe('08123')
        ->and(Hash::check($password, $andi->password))->toBeTrue()
        ->and(Student::where('nim', '220411100102')->first()->studyProgram->code)->toBe('SI') // kode prodi tak peka huruf besar/kecil
        ->and(DB::table('audit_logs')->where('action', 'user.imported')->exists())->toBeTrue();
});

it('membaca CSV berpemisah koma dengan BOM dan tanpa kolom opsional', function () {
    $csv = "\xEF\xBB\xBFnim,nama,email,kode_prodi,tahun_masuk\n220411100111,Citra,citra@student.trunojoyo.ac.id,SI,2022\n";

    importApi(makeSuperAdmin(), 'mahasiswa', $csv)->assertOk()->assertJsonPath('data.created_count', 1);

    expect(Student::where('nim', '220411100111')->exists())->toBeTrue();
});

it('membaca CSV lama Excel berenkoding Windows-1252', function () {
    $csv = mb_convert_encoding(STUDENT_HEADER."\n220411100121;Muñoz;munoz@student.trunojoyo.ac.id;SI;2022;\n", 'Windows-1252', 'UTF-8');

    importApi(makeSuperAdmin(), 'mahasiswa', $csv)->assertOk()->assertJsonPath('data.created_count', 1);

    expect(User::where('email', 'munoz@student.trunojoyo.ac.id')->first()->name)->toBe('Muñoz');
});

it('mengimpor dosen', function () {
    $csv = "nidn;nama;email;kode_prodi;jabatan_akademik;telepon\n0712345699;Dr. Dewi;dewi@trunojoyo.ac.id;SI;Lektor;\n";

    importApi(makeSuperAdmin(), 'dosen', $csv)->assertOk()->assertJsonPath('data.created_count', 1);

    $dewi = User::where('email', 'dewi@trunojoyo.ac.id')->firstOrFail();
    $lecturer = Lecturer::where('user_id', $dewi->id)->firstOrFail();

    expect($dewi->hasRole('dosen'))->toBeTrue()
        ->and($lecturer->nidn)->toBe('0712345699')
        ->and($lecturer->academic_rank)->toBe('Lektor');
});

it('melaporkan baris gagal tanpa menggagalkan baris yang valid', function () {
    User::factory()->create(['email' => 'ada@student.trunojoyo.ac.id']);

    $csv = STUDENT_HEADER."\n"
        ."220411100301;Valid;valid@student.trunojoyo.ac.id;SI;2022;\n"        // baris 2: lolos
        ."220411100302;Domain Salah;x@gmail.com;SI;2022;\n"                    // 3
        ."220411100301;NIM Ganda;lain@student.trunojoyo.ac.id;SI;2022;\n"      // 4: NIM sama dengan baris 2
        ."220411100304;Prodi Salah;p@student.trunojoyo.ac.id;ZZ;2022;\n"       // 5
        ."220411100305;Email Ada;ada@student.trunojoyo.ac.id;SI;2022;\n"       // 6
        ."2204E+11;NIM Rusak;r@student.trunojoyo.ac.id;SI;2022;\n"             // 7
        ."220411100308;Tahun Salah;t@student.trunojoyo.ac.id;SI;1800;\n";      // 8

    $response = importApi(makeSuperAdmin(), 'mahasiswa', $csv)
        ->assertOk()
        ->assertJsonPath('data.total', 7)
        ->assertJsonPath('data.created_count', 1)
        ->assertJsonPath('data.failed_count', 6);

    $failed = collect($response->json('data.failed'))->keyBy('line');
    $reason = fn (int $line) => implode(' ', $failed[$line]['errors']);

    expect($failed->keys()->all())->toBe([3, 4, 5, 6, 7, 8])
        ->and($reason(3))->toContain('email kampus')
        ->and($reason(4))->toContain('NIM muncul lebih dari sekali')
        ->and($reason(5))->toContain('Kode prodi "ZZ"')
        ->and($reason(6))->toContain('Email sudah dipakai')
        ->and($reason(7))->toContain('NIM harus berupa angka')
        ->and($reason(8))->toContain('Tahun masuk')
        ->and(Student::count())->toBe(1);
});

it('Admin Prodi hanya dapat mengimpor ke prodi cakupannya', function () {
    $other = otherProgram(); // TI
    $admin = makeAdminProdi(studyProgram());

    $csv = STUDENT_HEADER."\n"
        ."220411100401;Dalam Cakupan;a@student.trunojoyo.ac.id;SI;2022;\n"
        ."220411100402;Luar Cakupan;b@student.trunojoyo.ac.id;{$other->code};2022;\n";

    $response = importApi($admin, 'mahasiswa', $csv)
        ->assertOk()
        ->assertJsonPath('data.created_count', 1)
        ->assertJsonPath('data.failed_count', 1);

    expect($response->json('data.failed.0.errors.0'))->toContain('di luar cakupan')
        ->and(Student::where('nim', '220411100402')->exists())->toBeFalse();
});

it('menolak file dengan kolom wajib yang hilang', function () {
    importApi(makeSuperAdmin(), 'mahasiswa', "nim;nama\n220411100501;Tanpa Email\n")
        ->assertStatus(422)
        ->assertJsonValidationErrors('file');

    expect(Student::count())->toBe(0);
});

it('menolak file kosong atau hanya berisi header', function () {
    importApi(makeSuperAdmin(), 'mahasiswa', STUDENT_HEADER."\n")->assertStatus(422)->assertJsonValidationErrors('file');
});

it('menolak file yang melebihi batas baris', function () {
    config(['lms.import.max_rows' => 2]);

    $csv = STUDENT_HEADER."\n"
        ."220411100601;A;a1@student.trunojoyo.ac.id;SI;2022;\n"
        ."220411100602;B;b1@student.trunojoyo.ac.id;SI;2022;\n"
        ."220411100603;C;c1@student.trunojoyo.ac.id;SI;2022;\n";

    importApi(makeSuperAdmin(), 'mahasiswa', $csv)->assertStatus(422)->assertJsonValidationErrors('file');

    expect(Student::count())->toBe(0); // tidak ada yang dibuat sebagian
});

it('menolak ekstensi file selain csv', function () {
    importApi(makeSuperAdmin(), 'mahasiswa', 'bukan csv', 'dokumen.pdf')
        ->assertStatus(422)->assertJsonValidationErrors('file');
});

it('menolak pengguna tanpa permission manage users', function () {
    $mhs = makeStudentUser('220411100090');
    $mhs->assignRole('mahasiswa');

    importApi($mhs, 'mahasiswa', STUDENT_HEADER."\n")->assertForbidden();
});

// ------------------------------------------------------------------ Web

it('menampilkan halaman impor dan template CSV', function () {
    $admin = makeSuperAdmin();

    $this->actingAs($admin)->get('/admin/pengguna/impor')->assertOk()->assertSee('Unggah file CSV');

    $template = $this->actingAs($admin)->get('/admin/pengguna/impor/template/dosen')->assertOk();
    expect($template->getContent())->toContain('nidn;nama;email;kode_prodi;jabatan_akademik;telepon');
    expect($template->headers->get('Content-Disposition'))->toContain('template-impor-dosen.csv');

    $this->actingAs($admin)->get('/admin/pengguna/impor/template/lainnya')->assertNotFound();
});

it('melarang halaman impor bagi pengguna tanpa permission', function () {
    $mhs = makeStudentUser('220411100091');
    $mhs->assignRole('mahasiswa');

    $this->actingAs($mhs)->get('/admin/pengguna/impor')->assertForbidden();
});

it('menampilkan hasil impor dan daftar kata sandi hanya dapat diunduh sekali', function () {
    $admin = makeSuperAdmin();
    $csv = STUDENT_HEADER."\n220411100701;Eka;eka@student.trunojoyo.ac.id;SI;2022;\n";

    importWeb($admin, 'mahasiswa', $csv)->assertRedirect(route('admin.users.import.result'));

    $this->actingAs($admin)->get(route('admin.users.import.result'))
        ->assertOk()->assertSee('Akun dibuat')->assertSee('Unduh kata sandi');

    $download = $this->actingAs($admin)->get(route('admin.users.import.credentials'))->assertOk();
    expect($download->getContent())
        ->toContain('nim;nama;email;sandi_sementara')
        ->toContain('220411100701;Eka;eka@student.trunojoyo.ac.id;');

    // kedua kalinya: sudah dihapus
    $this->actingAs($admin)->get(route('admin.users.import.credentials'))->assertNotFound();
    $this->actingAs($admin)->get(route('admin.users.import.result'))->assertOk()->assertSee('sudah diunduh');
});

it('mengunduh baris gagal dengan kolom alasan dan mencegah formula injection', function () {
    $admin = makeSuperAdmin();
    $csv = STUDENT_HEADER."\n220411100801;=1+1;fiktif@student.trunojoyo.ac.id;ZZ;2022;\n";

    importWeb($admin, 'mahasiswa', $csv)->assertRedirect();

    $this->actingAs($admin)->get(route('admin.users.import.result'))->assertOk()->assertSee('Kode prodi');

    $download = $this->actingAs($admin)->get(route('admin.users.import.failures'))->assertOk();
    expect($download->getContent())
        ->toContain('nim;nama;email;kode_prodi;tahun_masuk;telepon;baris;alasan')
        ->toContain("'=1+1")      // diawali apostrof, bukan formula
        ->toContain('Kode prodi');
});

it('mengembalikan kesalahan file ke formulir bila kolom salah', function () {
    $this->actingAs(makeSuperAdmin())
        ->from('/admin/pengguna/impor')
        ->post('/admin/pengguna/impor', ['type' => 'mahasiswa', 'file' => csvUpload("a;b\n1;2\n")])
        ->assertRedirect('/admin/pengguna/impor')
        ->assertSessionHasErrors('file');
});
