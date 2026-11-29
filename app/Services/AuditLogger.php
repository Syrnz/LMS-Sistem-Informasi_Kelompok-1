<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/** Catatan aktivitas ke audit_logs (append-only). Kegagalan mencatat tidak boleh menggagalkan proses utama. */
class AuditLogger
{
    public function log(
        string $action,
        string $module,
        ?Model $entity = null,
        ?array $old = null,
        ?array $new = null,
        ?string $userId = null,
    ): void {
        try {
            $request = request();

            DB::table('audit_logs')->insert([
                'id' => (string) Str::uuid(),
                'user_id' => $userId ?? Auth::id(),
                'action' => $action,
                'module' => $module,
                'entity_type' => $entity ? $entity::class : null,
                'entity_id' => $entity?->getKey(),
                'old_values' => $old === null ? null : json_encode($old),
                'new_values' => $new === null ? null : json_encode($new),
                'ip_address' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 500, ''),
                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
