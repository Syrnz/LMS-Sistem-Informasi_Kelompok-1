<?php

namespace App\Services\Storage;

use App\Models\MediaFile;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class MediaStorage
{
    private const AUDIT_FIELDS = ['bucket', 'purpose', 'path', 'mime_type', 'size_bytes', 'checksum'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function store(UploadedFile $file, string $purpose, User $uploader): MediaFile
    {
        $settings = config("lms.purposes.{$purpose}");

        if (! is_array($settings)) {
            throw ValidationException::withMessages(['purpose' => 'Tujuan berkas tidak valid.']);
        }

        if (! $file->isValid()) {
            throw ValidationException::withMessages(['file' => 'Berkas gagal diunggah.']);
        }

        $size = $file->getSize();

        if ($size === false || $size > ((int) $settings['max_size_kb'] * 1024)) {
            throw ValidationException::withMessages(['file' => 'Ukuran berkas melebihi batas yang diizinkan.']);
        }

        $mime = $file->getMimeType();

        if (! is_string($mime) || ! in_array($mime, $settings['allowed_mimes'], true)) {
            throw ValidationException::withMessages(['file' => 'Tipe berkas tidak diizinkan.']);
        }

        $checksum = hash_file('sha256', $file->getRealPath());

        if (! is_string($checksum)) {
            throw new RuntimeException('Checksum berkas tidak dapat dihitung.');
        }

        $extension = $file->guessExtension();
        $safeExtension = is_string($extension) && preg_match('/\A[a-z0-9]{1,10}\z/i', $extension)
            ? strtolower($extension)
            : 'bin';
        $bucket = $settings['bucket'];
        $path = now()->format('Y/m').'/'.Str::uuid().'.'.$safeExtension;
        $disk = $this->diskForBucket($bucket);

        try {
            $storedPath = $disk->putFileAs(dirname($path), $file, basename($path), ['visibility' => 'private']);

            if (! is_string($storedPath)) {
                throw new RuntimeException('Berkas gagal disimpan ke Supabase Storage.');
            }

            return DB::transaction(function () use ($file, $purpose, $uploader, $bucket, $path, $mime, $size, $checksum) {
                $media = MediaFile::create([
                    'uploaded_by' => $uploader->id,
                    'bucket' => $bucket,
                    'purpose' => $purpose,
                    'path' => $path,
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'mime_type' => $mime,
                    'size_bytes' => $size,
                    'checksum' => $checksum,
                ]);
                $this->audit->log('media.uploaded', 'storage', $media, null, $this->snapshot($media), $uploader->id);

                return $media;
            });
        } catch (Throwable $exception) {
            try {
                if ($disk->exists($path) && ! $disk->delete($path)) {
                    throw new RuntimeException('Berkas gagal dibersihkan setelah unggah tidak berhasil.');
                }
            } catch (Throwable $cleanupException) {
                report($cleanupException);
            }

            throw $exception;
        }
    }

    public function temporaryUrl(MediaFile $media, ?int $minutes = null): string
    {
        return $this->diskForBucket($media->bucket)->temporaryUrl(
            $media->path,
            now()->addMinutes($minutes ?? (int) config('lms.signed_url_ttl_minutes', 5)),
        );
    }

    public function delete(MediaFile $media, ?User $actor = null): void
    {
        DB::transaction(function () use ($media, $actor) {
            $media = MediaFile::query()->lockForUpdate()->findOrFail($media->id);

            if ($this->isAttached($media)) {
                throw ValidationException::withMessages([
                    'media_file' => 'Berkas masih terlampir dan tidak dapat dihapus.',
                ]);
            }

            $disk = $this->diskForBucket($media->bucket);
            if ($disk->exists($media->path) && ! $disk->delete($media->path)) {
                throw new RuntimeException('Berkas gagal dihapus dari Supabase Storage.');
            }

            $old = $this->snapshot($media);
            $media->delete();
            $this->audit->log('media.deleted', 'storage', $media, $old, null, $actor?->id);
        });
    }

    public function isAttached(MediaFile $media): bool
    {
        $id = $media->id;

        return DB::table('material_attachments')->where('media_file_id', $id)->exists()
            || DB::table('assignment_attachments')->where('media_file_id', $id)->exists()
            || DB::table('submission_attachments')->where('media_file_id', $id)->exists()
            || DB::table('announcement_attachments')->where('media_file_id', $id)->exists()
            || DB::table('announcements')->where('cover_media_file_id', $id)->exists()
            || DB::table('events')->where('poster_media_file_id', $id)->exists()
            || DB::table('quiz_questions')->where('media_file_id', $id)->exists();
    }

    private function diskForBucket(string $bucket): FilesystemAdapter
    {
        $defaultDisk = config('filesystems.disks.supabase');

        if (app()->runningUnitTests() || $bucket === $defaultDisk['bucket']) {
            return Storage::disk('supabase');
        }

        return Storage::build(array_replace($defaultDisk, ['bucket' => $bucket]));
    }

    private function snapshot(MediaFile $media): array
    {
        return Arr::only($media->getAttributes(), self::AUDIT_FIELDS);
    }
}
