<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'course_section_id',
    'title',
    'description',
    'max_score',
    'open_at',
    'due_at',
    'close_at',
    'allow_late_submission',
    'max_attempts',
    'submission_type',
    'status',
    'created_by',
])]
class Assignment extends Model
{
    use HasUuids;

    public const STATUSES = ['draft', 'published', 'closed'];

    public const SUBMISSION_TYPES = ['file', 'text', 'both'];

    protected function casts(): array
    {
        return [
            'max_score' => 'decimal:2',
            'open_at' => 'immutable_datetime',
            'due_at' => 'immutable_datetime',
            'close_at' => 'immutable_datetime',
            'allow_late_submission' => 'boolean',
            'max_attempts' => 'integer',
        ];
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(CourseSection::class, 'course_section_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(AssignmentSubmission::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(AssignmentAttachment::class);
    }

    public function mediaFiles(): BelongsToMany
    {
        return $this->belongsToMany(MediaFile::class, 'assignment_attachments')
            ->withPivot(['id', 'created_at']);
    }
}
