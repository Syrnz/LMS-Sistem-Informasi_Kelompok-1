<?php

namespace App\Http\Resources;

use App\Models\OfferingSchedule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin OfferingSchedule */
class OfferingScheduleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'course_offering_id' => $this->course_offering_id,
            'day_of_week' => $this->day_of_week,
            'day_label' => $this->dayLabel(),
            'start_time' => substr((string) $this->start_time, 0, 5),
            'end_time' => substr((string) $this->end_time, 0, 5),
            'room' => $this->room,
            'meeting_link' => $this->meeting_link,
        ];
    }
}
