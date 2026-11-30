<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Users\ImportUsersRequest;
use App\Models\User;
use App\Services\Users\UserImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Halaman impor CSV. Hasil impor disimpan di sesi pengguna yang mengunggah:
 * daftar kata sandi sementara terenkripsi dan hanya dapat diunduh satu kali.
 */
class UserImportController extends Controller
{
    private const SESSION_KEY = 'user_import';

    public function __construct(private readonly UserImportService $imports) {}

    public function create(Request $request): View
    {
        Gate::authorize('create', User::class);

        return view('admin.users.import', [
            'title' => 'Impor Pengguna',
            'type' => in_array($request->query('type'), UserImportService::TYPES, true) ? $request->query('type') : 'mahasiswa',
            'maxRows' => (int) config('lms.import.max_rows'),
            'maxKb' => (int) config('lms.import.max_kb'),
        ]);
    }

    public function store(ImportUsersRequest $request): RedirectResponse
    {
        set_time_limit(300); // hash bcrypt per akun cukup lambat

        $result = $this->imports->import($request->input('type'), $request->file('file'), $request->user());

        session()->put(self::SESSION_KEY, [
            'type' => $result['type'],
            'total' => $result['total'],
            'created_count' => count($result['created']),
            'failed' => $result['failed'],
            'credentials' => $result['created'] === []
                ? null
                : Crypt::encryptString($this->imports->credentialsCsv($result['type'], $result['created'])),
        ]);

        return redirect()->route('admin.users.import.result');
    }

    public function result(): View|RedirectResponse
    {
        Gate::authorize('create', User::class);

        $report = session(self::SESSION_KEY);

        if (! is_array($report)) {
            return redirect()->route('admin.users.import');
        }

        return view('admin.users.import-result', [
            'title' => 'Hasil Impor',
            'report' => $report,
        ]);
    }

    /** Daftar kata sandi sementara: sekali unduh, lalu dihapus dari sesi. */
    public function credentials(): Response
    {
        Gate::authorize('create', User::class);

        $report = session(self::SESSION_KEY);
        abort_unless(is_array($report) && ! empty($report['credentials']), 404);

        $csv = Crypt::decryptString($report['credentials']);
        session()->put(self::SESSION_KEY.'.credentials', null);

        return $this->csv($csv, "sandi-sementara-{$report['type']}-".now()->format('Ymd-His').'.csv');
    }

    public function failures(): Response
    {
        Gate::authorize('create', User::class);

        $report = session(self::SESSION_KEY);
        abort_unless(is_array($report) && ! empty($report['failed']), 404);

        return $this->csv(
            $this->imports->failuresCsv($report['type'], $report['failed']),
            "baris-gagal-{$report['type']}-".now()->format('Ymd-His').'.csv',
        );
    }

    public function template(string $type): Response
    {
        Gate::authorize('create', User::class);
        abort_unless(in_array($type, UserImportService::TYPES, true), 404);

        return $this->csv($this->imports->templateCsv($type), "template-impor-{$type}.csv");
    }

    private function csv(string $content, string $filename): Response
    {
        return response($content, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-store, max-age=0',
        ]);
    }
}
