<?php

namespace App\Models;

use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'title',
    'description',
    'event_type',
    'organizer',
    'location',
    'online_url',
    'start_at',
    'end_at',
    'registration_required',
    'registration_open_at',
    'registration_close_at',
    'capacity',
    'status',
    'poster_media_file_id',
    'created_by',
])]
class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    public const TYPES = ['seminar', 'workshop', 'webinar', 'guest_lecture', 'competition', 'other'];

    public const STATUSES = ['draft', 'published', 'ongoing', 'completed', 'cancelled'];

    protected function casts(): array
    {
        return [
            'start_at' => 'immutable_datetime',
            'end_at' => 'immutable_datetime',
            'registration_required' => 'boolean',
            'registration_open_at' => 'immutable_datetime',
            'registration_close_at' => 'immutable_datetime',
            'capacity' => 'integer',
        ];
    }

    public function eventTypeLabel(): string
    {
        return match ($this->event_type) {
            'seminar' => 'Seminar',
            'workshop' => 'Lokakarya',
            'webinar' => 'Webinar',
            'guest_lecture' => 'Kuliah Tamu',
            'competition' => 'Kompetisi',
            default => 'Kegiatan Lain',
        };
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function posterMedia(): BelongsTo
    {
        return $this->belongsTo(MediaFile::class, 'poster_media_file_id');
    }

    /**
     * Definisi tunggal "tampil di landing page". Dipakai LandingService dan route media publik
     * agar keduanya tidak bisa berbeda.
     *
     * @param  Builder<Event>  $query
     * @return Builder<Event>
     */
    public function scopePublicOnLanding(Builder $query): Builder
    {
        return $query->whereIn('status', ['published', 'ongoing']);
    }

    /** URL poster untuk landing page; null bila tidak ada atau bukan gambar yang diizinkan. */
    public function publicPosterUrl(): ?string
    {
        return $this->posterMedia?->publicImageUrl();
    }

    public function announcements(): HasMany
    {
        return $this->hasMany(Announcement::class, 'event_id');
    }
}
