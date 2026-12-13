<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'course_offering_id',
    'name',
    'category',
    'weight',
    'max_score',
    'assignment_id',
    'quiz_id',
])]
class AssessmentItem extends Model
{
    use HasUuids;

    public const CATEGORIES = ['assignment', 'quiz', 'midterm', 'final', 'participation', 'project', 'other'];

    protected function casts(): array
    {
        return [
            'weight' => 'float',
            'max_score' => 'float',
        ];
    }

    public function courseOffering(): BelongsTo
    {
        return $this->belongsTo(CourseOffering::class);
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class);
    }

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }
}
