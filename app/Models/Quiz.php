<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'course_section_id',
    'title',
    'description',
    'open_at',
    'close_at',
    'duration_minutes',
    'max_attempts',
    'shuffle_questions',
    'shuffle_options',
    'result_visibility',
    'status',
    'created_by',
])]
class Quiz extends Model
{
    use HasUuids;

    public const STATUSES = ['draft', 'published', 'closed'];

    protected function casts(): array
    {
        return [
            'open_at' => 'immutable_datetime',
            'close_at' => 'immutable_datetime',
            'duration_minutes' => 'integer',
            'max_attempts' => 'integer',
            'shuffle_questions' => 'boolean',
            'shuffle_options' => 'boolean',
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

    public function questions(): HasMany
    {
        return $this->hasMany(QuizQuestion::class)->orderBy('position')->orderBy('id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class);
    }
}
