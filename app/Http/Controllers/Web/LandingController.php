<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\LandingService;
use Illuminate\View\View;

class LandingController extends Controller
{
    public function __construct(private readonly LandingService $landing) {}

    public function index(): View
    {
        return view('landing.index', $this->landing->content() + [
            'title' => 'LMS Prodi Sistem Informasi',
        ]);
    }
}
