<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'course_offering_id',
    'meeting_number',
    'title',
    'description',
    'start_at',
    'end_at',
    'attendance_open_at',
    'attendance_close_at',
    'room',
    'meeting_link',
    'status',
    'attendance_mode',
    'attendance_code',
    'created_by',
])]
class ClassSession extends Model
{
    use HasUuids;

    public const STATUSES = ['scheduled', 'open', 'completed', 'cancelled'];

    public const ATTENDANCE_MODES = ['manual', 'self_checkin'];

    protected function casts(): array
    {
        return [
            'meeting_number' => 'integer',
            'start_at' => 'datetime',
            'end_at' => 'datetime',
            'attendance_open_at' => 'datetime',
            'attendance_close_at' => 'datetime',
        ];
    }

    public function courseOffering(): BelongsTo
    {
        return $this->belongsTo(CourseOffering::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }
}
