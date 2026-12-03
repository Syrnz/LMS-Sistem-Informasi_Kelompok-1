<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Academic\RecordAttendanceRequest;
use App\Http\Resources\AttendanceRosterResource;
use App\Models\ClassSession;
use App\Services\Academic\AttendanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AttendanceController extends ApiController
{
    public function __construct(private readonly AttendanceService $attendance) {}

    public function index(ClassSession $class_session, Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        if (filled($filters['q'] ?? null) && mb_strlen(trim($filters['q'])) < 2) {
            throw ValidationException::withMessages([
                'q' => 'Masukkan minimal 2 karakter untuk mencari peserta.',
            ]);
        }

        $roster = $this->attendance->rosterFor($class_session, $filters, $request->user());

        return $this->data(AttendanceRosterResource::collection($roster)->resolve(), meta: [
            'current_page' => $roster->currentPage(),
            'per_page' => $roster->perPage(),
            'total' => $roster->total(),
            'last_page' => $roster->lastPage(),
            'summary' => $this->attendance->summaryForSession($class_session, $request->user()),
        ]);
    }

    public function update(RecordAttendanceRequest $request, ClassSession $class_session): JsonResponse
    {
        $recorded = $this->attendance->record(
            $class_session,
            $request->validated('entries'),
            $request->user(),
        );

        return $this->data(['recorded_count' => $recorded], meta: [
            'summary' => $this->attendance->summaryForSession($class_session, $request->user()),
        ]);
    }

    public function markAllPresent(Request $request, ClassSession $class_session): JsonResponse
    {
        $recorded = $this->attendance->markAllPresent($class_session, $request->user());

        return $this->data(['recorded_count' => $recorded], meta: [
            'summary' => $this->attendance->summaryForSession($class_session, $request->user()),
        ]);
    }
}
