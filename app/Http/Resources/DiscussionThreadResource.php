<?php

namespace App\Http\Resources;

use App\Models\DiscussionThread;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DiscussionThread */
class DiscussionThreadResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $lastReplyAt = $this->last_reply_at ?? null;
        $lastActivity = $lastReplyAt !== null && $lastReplyAt !== '' ? $lastReplyAt : $this->created_at;

        return [
            'id' => $this->id,
            'course_offering_id' => $this->course_offering_id,
            'title' => $this->title,
            'content' => $this->content,
            'status' => $this->status,
            'author' => $this->whenLoaded('author', fn () => [
                'id' => $this->author?->id,
                'name' => $this->author?->name,
            ]),
            'replies_count' => (int) ($this->replies_count ?? 0),
            'last_activity_at' => $lastActivity,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
