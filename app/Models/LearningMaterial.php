<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'course_section_id',
    'title',
    'content',
    'material_type',
    'status',
    'published_at',
    'created_by',
])]
class LearningMaterial extends Model
{
    use HasUuids, SoftDeletes;

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
        ];
    }

    public function youtubeEmbedUrl(): ?string
    {
        if ($this->material_type !== 'video_link' || ! is_string($this->content)) {
            return null;
        }

        $url = parse_url(trim($this->content));
        if (! is_array($url) || strtolower($url['scheme'] ?? '') !== 'https') {
            return null;
        }

        $host = strtolower($url['host'] ?? '');
        $path = $url['path'] ?? '';
        $videoId = null;

        if (in_array($host, ['youtube.com', 'www.youtube.com'], true)) {
            if (preg_match('#^/watch/?$#', $path)) {
                parse_str($url['query'] ?? '', $query);
                $videoId = $query['v'] ?? null;
            } elseif (preg_match('#^/(?:shorts|embed)/([^/]+)/?$#', $path, $matches)) {
                $videoId = $matches[1];
            }
        } elseif ($host === 'youtu.be' && preg_match('#^/([^/]+)/?$#', $path, $matches)) {
            $videoId = $matches[1];
        }

        return is_string($videoId) && preg_match('/\A[a-zA-Z0-9_-]{11}\z/', $videoId)
            ? "https://www.youtube-nocookie.com/embed/{$videoId}"
            : null;
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(CourseSection::class, 'course_section_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(MaterialAttachment::class, 'learning_material_id');
    }

    public function mediaFiles(): BelongsToMany
    {
        return $this->belongsToMany(MediaFile::class, 'material_attachments', 'learning_material_id', 'media_file_id')
            ->withPivot(['id', 'created_at']);
    }
}
