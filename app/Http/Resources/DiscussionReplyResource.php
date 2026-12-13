<?php

namespace App\Http\Resources;

use App\Models\DiscussionReply;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DiscussionReply */
class DiscussionReplyResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $deleted = method_exists($this->resource, 'trashed') && $this->resource->trashed();

        return [
            'id' => $this->id,
            'discussion_thread_id' => $this->discussion_thread_id,
            'parent_reply_id' => $this->parent_reply_id,
            'content' => $deleted ? null : $this->content,
            'is_deleted' => $deleted,
            'author' => $this->whenLoaded('author', fn () => [
                'id' => $this->author?->id,
                'name' => $this->author?->name,
            ]),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
