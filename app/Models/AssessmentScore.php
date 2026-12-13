<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'assessment_item_id',
    'student_id',
    'score',
    'feedback',
    'graded_by',
    'graded_at',
])]
class AssessmentScore extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'score' => 'float',
            'graded_at' => 'immutable_datetime',
        ];
    }

    public function assessmentItem(): BelongsTo
    {
        return $this->belongsTo(AssessmentItem::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
