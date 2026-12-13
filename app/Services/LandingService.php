<?php

namespace App\Services;

use App\Models\Announcement;
use App\Models\Event;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Schema;

class LandingService
{
    /** @return array{events: Collection<int, Event>, announcements: Collection<int, Announcement>} */
    public function content(): array
    {
        $now = now('UTC');
        $events = new Collection;
        $announcements = new Collection;

        if (Schema::hasTable('events')) {
            $eventQuery = Event::query()->publicOnLanding();

            if (! Schema::hasColumn('events', 'deleted_at')) {
                $eventQuery->withoutGlobalScope(SoftDeletingScope::class);
            }

            $events = $eventQuery
                ->with('posterMedia')
                ->orderByRaw('CASE WHEN start_at >= ? THEN 0 ELSE 1 END', [$now])
                ->orderByRaw('CASE WHEN start_at >= ? THEN start_at END ASC', [$now])
                ->orderByRaw('CASE WHEN start_at < ? THEN start_at END DESC', [$now])
                ->limit(6)
                ->get();
        }

        if (Schema::hasTable('announcements')) {
            $announcementQuery = Announcement::query()
                ->publicOnLanding()
                ->with('coverMedia')
                ->orderByDesc('is_pinned')
                ->orderByDesc('published_at')
                ->limit(6);

            if (Schema::hasTable('announcement_categories')) {
                $announcementQuery->with('category');
            }

            $announcements = $announcementQuery->get();
        }

        return compact('events', 'announcements');
    }
}
