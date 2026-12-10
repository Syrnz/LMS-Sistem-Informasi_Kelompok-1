<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['letter', 'min_score', 'grade_point'])]
class GradeScaleEntry extends Model
{
    use HasUuids;

    /** Urutan huruf dari tertinggi ke terendah. */
    public const LETTERS = ['A', 'AB', 'B', 'BC', 'C', 'D', 'E'];

    protected function casts(): array
    {
        return [
            'min_score' => 'float',
            'grade_point' => 'float',
        ];
    }
}
