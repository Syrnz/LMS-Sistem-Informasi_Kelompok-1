<?php

namespace App\Http\Resources;

use App\Models\LearningMaterial;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin LearningMaterial */
class LearningMaterialResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'course_section_id' => $this->course_section_id,
            'title' => $this->title,
            'content' => $this->content,
            'material_type' => $this->material_type,
            'status' => $this->status,
            'published_at' => $this->published_at?->toISOString(),
            'creator' => $this->whenLoaded('creator', fn () => [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ]),
            'attachments' => $this->whenLoaded('attachments', fn () => MediaFileResource::collection(
                $this->attachments->pluck('mediaFile')->filter()->values(),
            )),
        ];
    }
}
