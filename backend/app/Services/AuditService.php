<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class AuditService
{
    public function log(string $action, ?User $actor = null, ?object $subject = null, array $metadata = [], ?Request $request = null): AuditLog
    {
        $request ??= request();

        try {
            return AuditLog::create([
                'user_id' => $actor?->id,
                'action' => $action,
                'auditable_type' => $subject ? class_basename($subject) : null,
                'auditable_id' => $subject?->id ?? null,
                'ip_address' => $request?->ip(),
                'user_agent' => $request ? substr((string) $request->userAgent(), 0, 500) : null,
                'metadata' => $metadata ?: null,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // Audit logging must never break the primary request.
            Log::warning('Failed to write audit log', ['action' => $action, 'error' => $e->getMessage()]);

            return new AuditLog(['action' => $action]);
        }
    }
}
