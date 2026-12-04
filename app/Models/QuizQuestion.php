<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

<<<<<<< HEAD
#[Fillable([
    'quiz_id',
    'question_text',
    'question_type',
    'points',
    'position',
    'media_file_id',
])]
=======
#[Fillable(['quiz_id', 'question_text', 'question_type', 'points', 'position', 'media_file_id'])]
>>>>>>> develop
class QuizQuestion extends Model
{
    use HasUuids;

<<<<<<< HEAD
    public const TYPES = ['multiple_choice', 'true_false', 'essay'];

=======
>>>>>>> develop
    protected function casts(): array
    {
        return [
            'points' => 'decimal:2',
            'position' => 'integer',
        ];
    }

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

<<<<<<< HEAD
    public function options(): HasMany
    {
        return $this->hasMany(QuizOption::class)->orderBy('position')->orderBy('id');
    }

=======
>>>>>>> develop
    public function mediaFile(): BelongsTo
    {
        return $this->belongsTo(MediaFile::class);
    }
<<<<<<< HEAD
=======

    public function options(): HasMany
    {
        return $this->hasMany(QuizOption::class)->orderBy('position')->orderBy('id');
    }
>>>>>>> develop
}
