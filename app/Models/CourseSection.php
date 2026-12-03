<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['course_offering_id', 'title', 'description', 'position', 'is_published'])]
class CourseSection extends Model
{
    use HasUuids, SoftDeletes;

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'is_published' => 'boolean',
        ];
    }

    public function courseOffering(): BelongsTo
    {
        return $this->belongsTo(CourseOffering::class);
    }

    public function materials(): HasMany
    {
        return $this->hasMany(LearningMaterial::class, 'course_section_id')
            ->orderBy('created_at')
            ->orderBy('id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class, 'course_section_id')
            ->orderBy('created_at')
            ->orderBy('id');
    }

    public function quizzes(): HasMany
    {
        return $this->hasMany(Quiz::class, 'course_section_id')
            ->orderBy('created_at')
            ->orderBy('id');
    }
}
