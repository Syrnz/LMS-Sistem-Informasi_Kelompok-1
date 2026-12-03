<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Academic\OpenAttendanceRequest;
use App\Http\Requests\Academic\RecordAttendanceRequest;
use App\Http\Requests\Academic\UpdateAttendanceModeRequest;
use App\Http\Resources\AttendanceRosterResource;
use App\Http\Resources\ClassSessionResource;
use App\Models\ClassSession;
use App\Services\Academic\AttendanceService;
use App\Services\Academic\ClassSessionService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AttendanceController extends ApiController
{
    public function __construct(
        private readonly AttendanceService $attendance,
        private readonly ClassSessionService $sessions,
    ) {}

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

    public function open(OpenAttendanceRequest $request, ClassSession $class_session): JsonResponse
    {
        $data = $request->validated();
        $closeAt = isset($data['close_at'])
            ? CarbonImmutable::parse($data['close_at'])
            : (isset($data['duration_minutes'])
                ? CarbonImmutable::now()->addMinutes((int) $data['duration_minutes'])
                : null);
        $session = $this->sessions->openAttendance($class_session, $closeAt, $request->user());
        $request->attributes->set('can_manage_session_attendance_code', true);

        return $this->data((new ClassSessionResource($session))->resolve($request));
    }

    public function close(Request $request, ClassSession $class_session): JsonResponse
    {
        $session = $this->sessions->closeAttendance($class_session, $request->user());
        $request->attributes->set('can_manage_session_attendance_code', true);

        return $this->data((new ClassSessionResource($session))->resolve($request));
    }

    public function regenerateCode(Request $request, ClassSession $class_session): JsonResponse
    {
        $session = $this->sessions->regenerateCode($class_session, $request->user());
        $request->attributes->set('can_manage_session_attendance_code', true);

        return $this->data((new ClassSessionResource($session))->resolve($request));
    }

    public function updateMode(
        UpdateAttendanceModeRequest $request,
        ClassSession $class_session,
    ): JsonResponse {
        $session = $this->sessions->switchMode(
            $class_session,
            $request->validated('mode'),
            $request->user(),
        );
        $request->attributes->set('can_manage_session_attendance_code', true);

        return $this->data((new ClassSessionResource($session))->resolve($request));
    }

    public function checkinCount(Request $request, ClassSession $class_session): JsonResponse
    {
        return $this->data($this->attendance->checkinCount($class_session, $request->user()));
    }
}
