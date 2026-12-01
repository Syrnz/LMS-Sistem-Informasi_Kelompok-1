<?php

namespace App\Services\Academic;

use App\Models\CourseOffering;
use App\Models\OfferingSchedule;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OfferingScheduleService
{
    private const FIELDS = ['day_of_week', 'start_time', 'end_time', 'room', 'meeting_link'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AcademicScopeService $scope,
    ) {}

    /** @return Collection<int, OfferingSchedule> */
    public function list(CourseOffering $offering, User $actor): Collection
    {
        $this->scope->assertOfferingAccess($actor, $offering);

        return $offering->schedules()->orderBy('day_of_week')->orderBy('start_time')->get();
    }

    public function create(CourseOffering $offering, array $data, User $actor): OfferingSchedule
    {
        return DB::transaction(function () use ($offering, $data, $actor) {
            $offering = CourseOffering::query()->lockForUpdate()->findOrFail($offering->id);
            $this->scope->assertOfferingAccess($actor, $offering);
            $this->validateSchedule($offering, $data);
            $this->guardOverlap($offering, $data);

            $schedule = $offering->schedules()->create(Arr::only($data, self::FIELDS));
            $this->audit->log('offering_schedule.created', 'academic', $schedule, null, $this->snapshot($schedule), $actor->id);

            return $schedule;
        });
    }

    public function update(CourseOffering $offering, OfferingSchedule $schedule, array $data, User $actor): OfferingSchedule
    {
        return DB::transaction(function () use ($offering, $schedule, $data, $actor) {
            $offering = CourseOffering::query()->lockForUpdate()->findOrFail($offering->id);
            $this->scope->assertOfferingAccess($actor, $offering);
            $schedule = $offering->schedules()->lockForUpdate()->findOrFail($schedule->id);
            $merged = array_replace($this->snapshot($schedule), Arr::only($data, self::FIELDS));
            $this->validateSchedule($offering, $merged);
            $this->guardOverlap($offering, $merged, $schedule->id);
            $old = $this->snapshot($schedule);

            $schedule->fill(Arr::only($data, self::FIELDS))->save();
            $this->audit->log('offering_schedule.updated', 'academic', $schedule, $old, $this->snapshot($schedule->refresh()), $actor->id);

            return $schedule;
        });
    }

    public function delete(CourseOffering $offering, OfferingSchedule $schedule, User $actor): void
    {
        DB::transaction(function () use ($offering, $schedule, $actor) {
            $offering = CourseOffering::query()->lockForUpdate()->findOrFail($offering->id);
            $this->scope->assertOfferingAccess($actor, $offering);
            $schedule = $offering->schedules()->lockForUpdate()->findOrFail($schedule->id);
            $old = $this->snapshot($schedule);

            $schedule->delete();
            $this->audit->log('offering_schedule.deleted', 'academic', $schedule, $old, null, $actor->id);
        });
    }

    private function validateSchedule(CourseOffering $offering, array $data): void
    {
        if ((int) $data['day_of_week'] < 1 || (int) $data['day_of_week'] > 7) {
            throw ValidationException::withMessages(['day_of_week' => 'Hari harus bernilai 1 sampai 7.']);
        }

        if ($data['end_time'] <= $data['start_time']) {
            throw ValidationException::withMessages(['end_time' => 'Waktu selesai harus setelah waktu mulai.']);
        }

        if ($offering->delivery_mode === 'offline' && blank($data['room'])) {
            throw ValidationException::withMessages(['room' => 'Ruang wajib diisi untuk kelas luring.']);
        }

        if ($offering->delivery_mode === 'online' && blank($data['meeting_link'])) {
            throw ValidationException::withMessages(['meeting_link' => 'Tautan pertemuan wajib diisi untuk kelas daring.']);
        }

        if ($offering->delivery_mode === 'hybrid' && blank($data['room']) && blank($data['meeting_link'])) {
            throw ValidationException::withMessages(['room' => 'Isi ruang atau tautan pertemuan untuk kelas hybrid.']);
        }
    }

    private function guardOverlap(CourseOffering $offering, array $data, ?string $exceptId = null): void
    {
        $overlap = $offering->schedules()
            ->where('day_of_week', $data['day_of_week'])
            ->where('start_time', '<', $data['end_time'])
            ->where('end_time', '>', $data['start_time'])
            ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))
            ->exists();

        if ($overlap) {
            throw ValidationException::withMessages([
                'start_time' => 'Jadwal bertumpang tindih dengan jadwal lain pada hari yang sama.',
            ]);
        }
    }

    private function snapshot(OfferingSchedule $schedule): array
    {
        return Arr::only($schedule->getAttributes(), self::FIELDS);
    }
}
