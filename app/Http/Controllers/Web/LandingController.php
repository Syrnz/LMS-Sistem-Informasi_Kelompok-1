<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class LandingController extends Controller
{
    public function index(): View
    {
        $events = collect();
        if (Schema::hasTable('events')) {
            $query = DB::table('events')
                ->whereIn('status', ['published', 'ongoing'])
                ->orderBy('start_at');

            if (Schema::hasColumn('events', 'deleted_at')) {
                $query->whereNull('deleted_at');
            }

            $events = $query->limit(6)->get();
        }

        $announcements = collect();
        if (Schema::hasTable('announcements')) {
            $query = DB::table('announcements')
                ->where('scope', 'program')
                ->where('status', 'published')
                ->orderByDesc('is_pinned')
                ->orderByDesc('published_at');

            if (Schema::hasColumn('announcements', 'deleted_at')) {
                $query->whereNull('deleted_at');
            }

            $announcements = $query->limit(4)->get();
        }

        return view('landing.index', [
            'title' => 'LMS Prodi Sistem Informasi',
            'events' => $events,
            'announcements' => $announcements,
        ]);
    }
}
