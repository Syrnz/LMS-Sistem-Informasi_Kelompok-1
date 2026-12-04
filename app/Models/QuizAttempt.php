<?php

namespace App\Models;

<<<<<<< HEAD
use Carbon\CarbonImmutable;
=======
>>>>>>> develop
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'quiz_id',
    'student_id',
    'attempt_number',
    'started_at',
    'submitted_at',
    'score',
    'status',
    'question_order',
    'option_orders',
])]
class QuizAttempt extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
<<<<<<< HEAD
            'attempt_number' => 'integer',
            'started_at' => 'datetime',
            'submitted_at' => 'datetime',
            'score' => 'decimal:2',
=======
            'started_at' => 'immutable_datetime',
            'submitted_at' => 'immutable_datetime',
            'score' => 'decimal:2',
            'attempt_number' => 'integer',
>>>>>>> develop
            'question_order' => 'array',
            'option_orders' => 'array',
        ];
    }

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(QuizAnswer::class, 'quiz_attempt_id');
    }
<<<<<<< HEAD

    /** Batas waktu pengerjaan: min(started_at + durasi, close_at). */
    public function deadline(): CarbonImmutable
    {
        $quiz = $this->quiz;
        $deadline = CarbonImmutable::instance($this->started_at)->utc()->addMinutes((int) $quiz->duration_minutes);

        if ($quiz->close_at !== null && $quiz->close_at->utc()->lessThan($deadline)) {
            return $quiz->close_at->utc();
        }

        return $deadline;
    }

    /** Apakah hasil (skor, kunci jawaban, umpan balik) boleh ditampilkan saat ini. */
    public function resultsVisible(?CarbonImmutable $now = null): bool
    {
        if (! in_array($this->status, ['submitted', 'graded', 'expired'], true)) {
            return false;
        }

        $visibility = $this->quiz->result_visibility ?: 'after_close';

        if ($visibility === 'never') {
            return false;
        }

        if ($visibility === 'after_submit') {
            return true;
        }

        $now ??= CarbonImmutable::now('UTC');

        return $this->quiz->status === 'closed'
            || ($this->quiz->close_at !== null && $now->greaterThanOrEqualTo($this->quiz->close_at->utc()));
    }

    public function scoreVisible(?CarbonImmutable $now = null): bool
    {
        return $this->resultsVisible($now) && $this->score !== null;
    }

    public function canReview(?CarbonImmutable $now = null): bool
    {
        return $this->resultsVisible($now);
    }
=======
>>>>>>> develop
}
