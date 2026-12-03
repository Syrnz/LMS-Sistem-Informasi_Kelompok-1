<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'assignment_id',
    'student_id',
    'status',
    'submitted_at',
    'score',
    'feedback',
    'graded_by',
    'graded_at',
])]
class AssignmentSubmission extends Model
{
    use HasUuids;

    public const STATUSES = ['not_submitted', 'submitted', 'graded'];

    protected function casts(): array
    {
        return [
            'submitted_at' => 'immutable_datetime',
            'score' => 'decimal:2',
            'graded_at' => 'immutable_datetime',
        ];
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function grader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'graded_by');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(SubmissionAttempt::class)->orderByDesc('attempt_number');
    }
}
