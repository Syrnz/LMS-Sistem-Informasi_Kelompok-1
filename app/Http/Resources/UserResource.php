<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UserResource extends JsonResource
{
    /** Bentuk array siap pakai untuk ApiController::data(). */
    public static function profileOf(User $user): array
    {
        return (new self($user->loadMissing(['student.studyProgram', 'lecturer.studyProgram', 'studyPrograms'])))->resolve();
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'is_active' => $this->is_active,
            'must_change_password' => $this->must_change_password,
            'roles' => $this->getRoleNames()->values(),
            'permissions' => $this->getAllPermissions()->pluck('name')->values(),
            'profile' => $this->profile(),
            'managed_study_program_ids' => $this->relationLoaded('studyPrograms') ? $this->studyPrograms->pluck('id')->values() : null,
            'deleted_at' => $this->deleted_at?->toIso8601String(),
        ];
    }

    private function profile(): ?array
    {
        if ($this->relationLoaded('student') && $this->student) {
            return [
                'type' => 'student',
                'nim' => $this->student->nim,
                'full_name' => $this->student->full_name,
                'entry_year' => $this->student->entry_year,
                'phone' => $this->student->phone,
                'status' => $this->student->status,
                'study_program' => $this->program($this->student->studyProgram),
            ];
        }

        if ($this->relationLoaded('lecturer') && $this->lecturer) {
            return [
                'type' => 'lecturer',
                'nidn' => $this->lecturer->nidn,
                'full_name' => $this->lecturer->full_name,
                'academic_rank' => $this->lecturer->academic_rank,
                'phone' => $this->lecturer->phone,
                'status' => $this->lecturer->status,
                'study_program' => $this->program($this->lecturer->studyProgram),
            ];
        }

        return null;
    }

    private function program($program): ?array
    {
        return $program ? ['id' => $program->id, 'code' => $program->code, 'name' => $program->name] : null;
    }
}
