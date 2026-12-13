<?php

namespace App\Models;

use Database\Factories\AnnouncementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'category_id',
    'course_offering_id',
    'event_id',
    'cover_media_file_id',
    'title',
    'content',
    'scope',
    'status',
    'is_pinned',
    'published_at',
    'expires_at',
    'created_by',
    'updated_by',
])]
class Announcement extends Model
{
    /** @use HasFactory<AnnouncementFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    public const SCOPES = ['program', 'course'];

    public const STATUSES = ['draft', 'published', 'archived'];

    protected function casts(): array
    {
        return [
            'is_pinned' => 'boolean',
            'published_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(AnnouncementCategory::class, 'category_id');
    }

    public function courseOffering(): BelongsTo
    {
        return $this->belongsTo(CourseOffering::class, 'course_offering_id');
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'event_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function coverMedia(): BelongsTo
    {
        return $this->belongsTo(MediaFile::class, 'cover_media_file_id');
    }

    /**
     * Definisi tunggal "tampil di landing page". Dipakai LandingService dan route media publik
     * agar keduanya tidak bisa berbeda.
     *
     * @param  Builder<Announcement>  $query
     * @return Builder<Announcement>
     */
    public function scopePublicOnLanding(Builder $query): Builder
    {
        $now = now('UTC');

        return $query
            ->where('scope', 'program')
            ->where('status', 'published')
            ->where(fn (Builder $published) => $published
                ->whereNull('published_at')
                ->orWhere('published_at', '<=', $now))
            ->where(fn (Builder $expires) => $expires
                ->whereNull('expires_at')
                ->orWhere('expires_at', '>', $now))
            ->where(fn (Builder $event) => $event
                ->whereNull('event_id')
                ->orWhereHas('event'));
    }

    /** URL gambar sampul untuk landing page; null bila tidak ada atau bukan gambar yang diizinkan. */
    public function publicCoverUrl(): ?string
    {
        return $this->coverMedia?->publicImageUrl();
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(AnnouncementAttachment::class);
    }
}
