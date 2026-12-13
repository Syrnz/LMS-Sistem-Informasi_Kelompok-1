<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Learning\DiscussionHubService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Hub /diskusi: menautkan ke forum diskusi per kelas (Fase 9), tanpa forum baru. */
class DiscussionHubController extends Controller
{
    public function __construct(private readonly DiscussionHubService $hub) {}

    public function index(Request $request): View
    {
        $data = $this->hub->forUser($request->user());

        return view('discussions.hub', [
            'title' => 'Diskusi',
            'classes' => $data['classes'],
            'threads' => $data['threads'],
        ]);
    }
}
