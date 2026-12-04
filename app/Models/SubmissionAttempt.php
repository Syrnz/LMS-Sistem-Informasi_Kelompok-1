<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['assignment_submission_id', 'attempt_number', 'submission_text', 'submitted_at', 'is_late', 'idempotency_key'])]
class SubmissionAttempt extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'attempt_number' => 'integer',
            'submitted_at' => 'immutable_datetime',
            'is_late' => 'boolean',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function assignmentSubmission(): BelongsTo
    {
        return $this->belongsTo(AssignmentSubmission::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(SubmissionAttachment::class);
    }
}
