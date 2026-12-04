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
            $eventQuery = Event::query();

            if (! Schema::hasColumn('events', 'deleted_at')) {
                $eventQuery->withoutGlobalScope(SoftDeletingScope::class);
            }

            $events = $eventQuery
                ->whereIn('status', ['published', 'ongoing'])
                ->orderByRaw('CASE WHEN start_at >= ? THEN 0 ELSE 1 END', [$now])
                ->orderByRaw('CASE WHEN start_at >= ? THEN start_at END ASC', [$now])
                ->orderByRaw('CASE WHEN start_at < ? THEN start_at END DESC', [$now])
                ->limit(6)
                ->get();
        }

        if (Schema::hasTable('announcements')) {
            $announcementQuery = Announcement::query()
                ->where('scope', 'program')
                ->where('status', 'published')
                ->where(function ($query) use ($now) {
                    $query->whereNull('published_at')->orWhere('published_at', '<=', $now);
                })
                ->where(function ($query) use ($now) {
                    $query->whereNull('expires_at')->orWhere('expires_at', '>', $now);
                })
                ->orderByDesc('is_pinned')
                ->orderByDesc('published_at')
                ->limit(6);

            if (Schema::hasTable('announcement_categories')) {
                $announcementQuery->with('category');
            }

            if (Schema::hasTable('events')) {
                $announcementQuery->where(fn ($query) => $query
                    ->whereNull('event_id')
                    ->orWhereHas('event'));
            }

            $announcements = $announcementQuery->get();
        }

        return compact('events', 'announcements');
    }
}
