<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['class_session_id', 'student_id', 'status', 'check_in_at', 'notes', 'recorded_by'])]
class Attendance extends Model
{
    use HasUuids;

    public const STATUSES = ['present', 'late', 'absent', 'excused'];

    protected function casts(): array
    {
        return ['check_in_at' => 'datetime'];
    }

    public function classSession(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
