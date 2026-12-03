<?php

namespace App\Http\Resources;

use App\Models\ClassSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ClassSession */
class ClassSessionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isStudent = $request->user()?->hasRole('mahasiswa') ?? false;
        $canManage = ! $isStudent && ($request->attributes->has('can_manage_session_attendance_code')
            ? $request->attributes->get('can_manage_session_attendance_code')
            : ($request->user()?->can('manageSessions', $this->courseOffering) ?? false));

        return [
            'id' => $this->id,
            'course_offering_id' => $this->course_offering_id,
            'meeting_number' => $this->meeting_number,
            'title' => $this->title,
            'description' => $this->description,
            'start_at' => $this->start_at?->toISOString(),
            'end_at' => $this->end_at?->toISOString(),
            'attendance_open_at' => $this->attendance_open_at?->toISOString(),
            'attendance_close_at' => $this->attendance_close_at?->toISOString(),
            'room' => $this->room,
            'meeting_link' => $this->meeting_link,
            'status' => $this->status,
            'attendance_mode' => $this->attendance_mode,
            'attendance_code' => $this->when($canManage, $this->attendance_code),
        ];
    }
}
