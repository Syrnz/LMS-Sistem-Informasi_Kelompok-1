<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'course_offering_id',
    'student_id',
    'final_score',
    'letter_grade',
    'grade_point',
    'status',
    'published_at',
    'published_by',
])]
class FinalGrade extends Model
{
    use HasUuids;

    public const STATUSES = ['draft', 'published'];

    protected function casts(): array
    {
        return [
            'final_score' => 'float',
            'grade_point' => 'float',
            'published_at' => 'immutable_datetime',
        ];
    }

    public function courseOffering(): BelongsTo
    {
        return $this->belongsTo(CourseOffering::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function publishedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }
}
