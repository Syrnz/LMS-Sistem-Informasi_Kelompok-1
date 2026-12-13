<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Academic\AttendanceHubService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Hub /presensi (hanya baca). Aksi menulis tetap di halaman presensi pertemuan per kelas. */
class AttendanceHubController extends Controller
{
    public function __construct(private readonly AttendanceHubService $hub) {}

    public function index(Request $request): View
    {
        $data = $this->hub->forUser($request->user());

        return view('attendance-hub.index', [
            'title' => 'Presensi',
            'mode' => $data['mode'],
            'classes' => $data['classes'],
        ]);
    }
}
