<?php
namespace App\Traits;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Auth;

trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(fn ($m) => self::writeAudit($m, 'created', [], $m->getAttributes()));
        static::updated(fn ($m) => self::writeAudit($m, 'updated', $m->getOriginal(), $m->getChanges()));
        static::deleted(fn ($m) => self::writeAudit($m, 'deleted', $m->getOriginal(), []));
    }

    protected static function writeAudit($model, string $action, array $old, array $new): void
    {
        // Don't audit the audit log itself
        if ($model instanceof AuditLog) return;

        AuditLog::create([
            'user_id'    => Auth::id(),
            'action'     => $action,
            'model_type' => $model::class,
            'model_id'   => $model->getKey(),
            'old_values' => $old ?: null,
            'new_values' => $new ?: null,
            'ip_address' => request()?->ip(),
            'user_agent' => substr((string) request()?->userAgent(), 0, 255),
        ]);
    }
}
