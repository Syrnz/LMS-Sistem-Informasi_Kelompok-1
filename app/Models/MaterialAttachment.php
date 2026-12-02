<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['learning_material_id', 'media_file_id'])]
class MaterialAttachment extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    public $timestamps = false;

    public function mediaFile(): BelongsTo
    {
        return $this->belongsTo(MediaFile::class);
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(LearningMaterial::class);
    }
}
