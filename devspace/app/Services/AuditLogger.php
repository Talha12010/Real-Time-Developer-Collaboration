<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuditLogger
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function log(
        string $action,
        ?Model $auditable = null,
        ?User $user = null,
        ?int $organizationId = null,
        ?int $projectId = null,
        array $meta = [],
        ?Request $request = null,
    ): AuditLog {
        $request ??= request();

        return AuditLog::create([
            'user_id' => $user?->id ?? Auth::id(),
            'organization_id' => $organizationId,
            'project_id' => $projectId,
            'action' => $action,
            'auditable_type' => $auditable?->getMorphClass(),
            'auditable_id' => $auditable?->getKey(),
            'ip_address' => $request?->ip(),
            'user_agent' => substr((string) $request?->userAgent(), 0, 255),
            'meta' => $meta,
            'created_at' => now(),
        ]);
    }
}
