<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'uploaded_by',
    'bucket',
    'purpose',
    'path',
    'original_name',
    'mime_type',
    'size_bytes',
    'checksum',
])]
class MediaFile extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function materialAttachments(): HasMany
    {
        return $this->hasMany(MaterialAttachment::class);
    }

    public function assignmentAttachments(): HasMany
    {
        return $this->hasMany(AssignmentAttachment::class);
    }

    public function submissionAttachments(): HasMany
    {
        return $this->hasMany(SubmissionAttachment::class);
    }
}
