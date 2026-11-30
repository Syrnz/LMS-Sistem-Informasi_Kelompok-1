<?php

namespace App\Services\Users;

use App\Models\StudyProgram;
use App\Models\User;
use App\Rules\CampusEmail;
use App\Services\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Impor akun mahasiswa/dosen dari CSV.
 *
 * Tiap baris divalidasi dengan aturan yang sama seperti formulir manual lalu dibuat lewat
 * UserService::create() (satu transaksi per baris). Baris yang gagal tidak menggagalkan
 * baris lain; semuanya dilaporkan beserta alasannya.
 *
 * @phpstan-type Created array{line: int, name: string, email: string, identifier: string, password: string}
 * @phpstan-type Failed array{line: int, values: array<string, string>, errors: array<int, string>}
 */
class UserImportService
{
    public const TYPES = ['mahasiswa', 'dosen'];

    /** Header CSV => [field internal, wajib]. Urutan = urutan kolom pada template. */
    private const COLUMNS = [
        'mahasiswa' => [
            'nim' => ['nim', true],
            'nama' => ['name', true],
            'email' => ['email', true],
            'kode_prodi' => ['program_code', true],
            'tahun_masuk' => ['entry_year', true],
            'telepon' => ['phone', false],
        ],
        'dosen' => [
            'nidn' => ['nidn', true],
            'nama' => ['name', true],
            'email' => ['email', true],
            'kode_prodi' => ['program_code', true],
            'jabatan_akademik' => ['academic_rank', false],
            'telepon' => ['phone', false],
        ],
    ];

    /** Nama header lain yang diterima (setelah dinormalisasi) => nama baku. */
    private const ALIASES = [
        'nama_lengkap' => 'nama',
        'prodi' => 'kode_prodi',
        'angkatan' => 'tahun_masuk',
        'no_hp' => 'telepon',
        'no_telepon' => 'telepon',
        'jabatan' => 'jabatan_akademik',
    ];

    public function __construct(
        private readonly UserService $users,
        private readonly AuditLogger $audit,
    ) {}

    /** @return array<int, string> */
    public function headers(string $type): array
    {
        return array_keys(self::COLUMNS[$type]);
    }

    /**
     * @return array{type: string, total: int, created: array<int, array>, failed: array<int, array>}
     *
     * @throws ValidationException bila file tidak dapat dipakai (kolom wajib hilang, kosong, terlalu banyak baris)
     */
    public function import(string $type, UploadedFile $file, User $actor): array
    {
        $rows = $this->parse($file, $type);
        $programs = $this->programsFor($actor);

        $seen = ['email' => [], 'identifier' => []];
        $created = [];
        $failed = [];

        foreach ($rows as $row) {
            $data = $row['data'];
            $errors = $this->validateRow($type, $data, $programs, $seen);

            if ($errors === []) {
                try {
                    [$user, $password] = $this->users->create($this->payload($type, $data, $programs), $actor);

                    $seen['email'][$data['email']] = true;
                    $seen['identifier'][$data[$this->idField($type)]] = true;

                    $created[] = [
                        'line' => $row['line'],
                        'name' => $user->name,
                        'email' => $user->email,
                        'identifier' => $data[$this->idField($type)],
                        'password' => $password,
                    ];

                    continue;
                } catch (Throwable $e) {
                    report($e);
                    $errors = ['Gagal menyimpan baris ini. Periksa datanya atau tambahkan manual.'];
                }
            }

            $failed[] = ['line' => $row['line'], 'values' => $this->displayValues($type, $data), 'errors' => $errors];
        }

        $this->audit->log('user.imported', 'users', null, null, [
            'type' => $type,
            'total' => count($rows),
            'created' => count($created),
            'failed' => count($failed),
        ], $actor->id);

        return ['type' => $type, 'total' => count($rows), 'created' => $created, 'failed' => $failed];
    }

    /** Template: hanya baris header, agar tidak ada data contoh yang ikut terunggah. */
    public function templateCsv(string $type): string
    {
        return $this->toCsv($this->headers($type), []);
    }

    /** Daftar kata sandi sementara untuk akun yang berhasil dibuat. */
    public function credentialsCsv(string $type, array $created): string
    {
        return $this->toCsv(
            [$this->idField($type), 'nama', 'email', 'sandi_sementara'],
            array_map(fn (array $c) => [$c['identifier'], $c['name'], $c['email'], $c['password']], $created),
        );
    }

    /** Baris yang gagal, dengan kolom yang sama seperti template + alasan, siap diperbaiki dan diunggah ulang. */
    public function failuresCsv(string $type, array $failed): string
    {
        $headers = $this->headers($type);

        return $this->toCsv(
            [...$headers, 'baris', 'alasan'],
            array_map(fn (array $f) => [
                ...array_map(fn (string $h) => $f['values'][$h] ?? '', $headers),
                $f['line'],
                implode(' | ', $f['errors']),
            ], $failed),
        );
    }

    // ---------------------------------------------------------------- parsing

    /**
     * @return array<int, array{line: int, data: array<string, string>}>
     *
     * @throws ValidationException
     */
    private function parse(UploadedFile $file, string $type): array
    {
        $content = (string) file_get_contents($file->getRealPath());
        $content = (string) preg_replace('/^\xEF\xBB\xBF/', '', $content);

        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252'); // CSV lama dari Excel
        }

        $delimiter = $this->detectDelimiter($content);

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $content);
        rewind($stream);

        $columns = self::COLUMNS[$type];
        $positions = null; // field internal => indeks kolom
        $rows = [];
        $line = 0;

        while (($cells = fgetcsv($stream, 0, $delimiter, '"', '')) !== false) {
            $line++;

            if ($cells === [null]) {
                continue; // baris kosong
            }

            $cells = array_map(fn ($c) => trim((string) $c), $cells);

            if ($positions === null) {
                $positions = $this->mapHeaders($cells, $columns);

                continue;
            }

            if (implode('', $cells) === '') {
                continue;
            }

            $data = [];
            foreach ($positions as $field => $index) {
                $data[$field] = $index === null ? '' : ($cells[$index] ?? '');
            }
            $rows[] = ['line' => $line, 'data' => $data];
        }

        fclose($stream);

        if ($positions === null || $rows === []) {
            throw ValidationException::withMessages(['file' => 'File tidak berisi data. Pastikan ada baris header dan minimal satu baris data.']);
        }

        $max = (int) config('lms.import.max_rows', 200);
        if (count($rows) > $max) {
            throw ValidationException::withMessages(['file' => 'File berisi '.count($rows)." baris; maksimal {$max} baris per unggahan. Pecah menjadi beberapa file."]);
        }

        return $rows;
    }

    /**
     * @param  array<int, string>  $headerCells
     * @param  array<string, array{0: string, 1: bool}>  $columns
     * @return array<string, int|null> field internal => indeks kolom
     *
     * @throws ValidationException
     */
    private function mapHeaders(array $headerCells, array $columns): array
    {
        $indexByHeader = [];
        foreach ($headerCells as $index => $cell) {
            $name = strtolower(trim((string) preg_replace('/[\s\-]+/', '_', $cell)));
            $name = self::ALIASES[$name] ?? $name;
            $indexByHeader[$name] ??= $index;
        }

        $positions = [];
        $missing = [];
        foreach ($columns as $header => [$field, $required]) {
            $positions[$field] = $indexByHeader[$header] ?? null;

            if ($required && $positions[$field] === null) {
                $missing[] = $header;
            }
        }

        if ($missing !== []) {
            throw ValidationException::withMessages([
                'file' => 'Kolom wajib tidak ditemukan: '.implode(', ', $missing).'. Unduh template agar nama kolomnya tepat.',
            ]);
        }

        return $positions;
    }

    /** Excel berlokal Indonesia menyimpan CSV dengan titik koma; lokal lain memakai koma. */
    private function detectDelimiter(string $content): string
    {
        $firstLine = strtok($content, "\r\n") ?: '';

        $counts = [];
        foreach ([';', ',', "\t"] as $candidate) {
            $counts[$candidate] = substr_count($firstLine, $candidate);
        }
        arsort($counts);

        return array_key_first($counts);
    }

    // ------------------------------------------------------------- validation

    /**
     * @param  Collection<string, StudyProgram>  $programs
     * @param  array{email: array<string, bool>, identifier: array<string, bool>}  $seen
     * @return array<int, string>
     */
    private function validateRow(string $type, array &$data, Collection $programs, array $seen): array
    {
        $data['email'] = mb_strtolower($data['email']);
        $idField = $this->idField($type);

        $rules = [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email:rfc', 'max:255', new CampusEmail, Rule::unique('users', 'email')->whereNull('deleted_at')],
            $idField => ['required', 'string', 'max:30', 'regex:/^[0-9]+$/', Rule::unique($type === 'mahasiswa' ? 'students' : 'lecturers', $idField)],
            'program_code' => ['required', 'string', function (string $attribute, mixed $value, \Closure $fail) use ($programs) {
                if (! $programs->has(mb_strtolower(trim($value)))) {
                    $fail("Kode prodi \"{$value}\" tidak dikenal atau di luar cakupan Anda.");
                }
            }],
            'phone' => ['nullable', 'string', 'max:25'],
            ...($type === 'mahasiswa'
                ? ['entry_year' => ['required', 'integer', 'between:1990,2100']]
                : ['academic_rank' => ['nullable', 'string', 'max:100']]),
        ];

        $label = strtoupper($idField);

        $validator = Validator::make($data, $rules, [
            'required' => ':attribute wajib diisi.',
            'max' => ':attribute terlalu panjang (maksimal :max karakter).',
            'email.email' => 'Format email tidak valid.',
            'integer' => ':attribute harus berupa angka.',
            'between' => ':attribute harus antara :min dan :max.',
            'email.unique' => 'Email sudah dipakai akun lain.',
            "{$idField}.unique" => "{$label} sudah terdaftar.",
            "{$idField}.regex" => "{$label} harus berupa angka saja. Di Excel, format kolom sebagai Teks agar angka 0 di depan tidak hilang.",
        ], [
            'name' => 'Nama',
            'email' => 'Email',
            $idField => $label,
            'program_code' => 'Kode prodi',
            'phone' => 'Telepon',
            'entry_year' => 'Tahun masuk',
            'academic_rank' => 'Jabatan akademik',
        ]);

        // Baris yang sudah dibuat dari file ini ada di database, sehingga aturan unique ikut gagal.
        // Pesannya diganti agar jelas bahwa duplikatnya ada di dalam file, bukan di data lama.
        $errors = [];
        foreach ($validator->errors()->messages() as $field => $messages) {
            if ($field === 'email' && isset($seen['email'][$data['email']])) {
                $errors[] = 'Email muncul lebih dari sekali di file ini.';
            } elseif ($field === $idField && isset($seen['identifier'][$data[$idField]])) {
                $errors[] = "{$label} muncul lebih dari sekali di file ini.";
            } else {
                array_push($errors, ...$messages);
            }
        }

        return $errors;
    }

    // --------------------------------------------------------------- creation

    /**
     * @param  Collection<string, StudyProgram>  $programs
     * @return array<string, mixed> masukan untuk UserService::create()
     */
    private function payload(string $type, array $data, Collection $programs): array
    {
        $payload = [
            'name' => $data['name'],
            'email' => $data['email'],
            'roles' => [$type],
            'profile_type' => $type === 'mahasiswa' ? 'student' : 'lecturer',
            'study_program_id' => $programs->get(mb_strtolower(trim($data['program_code'])))->id,
            'phone' => $data['phone'] !== '' ? $data['phone'] : null,
        ];

        if ($type === 'mahasiswa') {
            return $payload + ['nim' => $data['nim'], 'entry_year' => (int) $data['entry_year']];
        }

        return $payload + [
            'nidn' => $data['nidn'],
            'academic_rank' => $data['academic_rank'] !== '' ? $data['academic_rank'] : null,
        ];
    }

    /** Prodi aktif yang boleh dipakai $actor, diindeks kode (huruf kecil). */
    private function programsFor(User $actor): Collection
    {
        return StudyProgram::query()
            ->where('is_active', true)
            ->when(! $actor->hasRole('super_admin'), fn ($q) => $q->whereIn('id', $actor->managedStudyProgramIds()))
            ->get()
            ->keyBy(fn (StudyProgram $p) => mb_strtolower($p->code));
    }

    private function idField(string $type): string
    {
        return $type === 'mahasiswa' ? 'nim' : 'nidn';
    }

    /** @return array<string, string> header CSV => nilai asli baris, untuk laporan baris gagal */
    private function displayValues(string $type, array $data): array
    {
        $values = [];
        foreach (self::COLUMNS[$type] as $header => [$field]) {
            $values[$header] = (string) ($data[$field] ?? '');
        }

        return $values;
    }

    // -------------------------------------------------------------------- CSV

    /**
     * CSV berpemisah titik koma + BOM UTF-8: terbuka benar di Excel berlokal Indonesia.
     *
     * @param  array<int, string>  $header
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function toCsv(array $header, array $rows): string
    {
        $stream = fopen('php://temp', 'r+');

        fputcsv($stream, $header, ';', '"', '');
        foreach ($rows as $row) {
            fputcsv($stream, array_map($this->safeCell(...), $row), ';', '"', '');
        }

        rewind($stream);
        $csv = (string) stream_get_contents($stream);
        fclose($stream);

        return "\xEF\xBB\xBF".$csv;
    }

    /** Cegah CSV/formula injection: sel yang diawali = @ (atau +/- non-angka) dijadikan teks. */
    private function safeCell(mixed $value): string
    {
        $value = (string) $value;

        if ($value === '') {
            return $value;
        }

        $first = $value[0];
        $risky = in_array($first, ['=', '@', "\t", "\r"], true)
            || (in_array($first, ['+', '-'], true) && ! preg_match('/^[+-]\d/', $value));

        return $risky ? "'".$value : $value;
    }
}
