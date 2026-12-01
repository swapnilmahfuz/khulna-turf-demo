<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/** Writes the append-only audit log (docs/04 §6). Call it inside the same transaction as the change it records. */
class Audit
{
    /**
     * @param  Model|array{0:string,1:int}|null  $subject  a model, or [type, id]
     */
    public function record(string $action, Model|array|null $subject = null, ?array $before = null, ?array $after = null, ?User $user = null): AuditLog
    {
        $user ??= Auth::user();
        [$type, $id] = match (true) {
            $subject instanceof Model => [class_basename($subject), $subject->getKey()],
            is_array($subject) => [$subject[0], $subject[1]],
            default => [null, null],
        };
        $request = (app()->runningInConsole() && ! app()->runningUnitTests()) ? null : request();

        return AuditLog::create([
            'user_id' => $user?->getAuthIdentifier(),
            'action' => $action,
            'subject_type' => $type,
            'subject_id' => $id,
            'before' => $before,
            'after' => $after,
            'ip' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 255) : null,
        ]);
    }
}
