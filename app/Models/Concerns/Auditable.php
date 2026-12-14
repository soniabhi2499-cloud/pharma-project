<?php

namespace App\Models\Concerns;

use App\Support\Audit;

/**
 * Records created / updated / deleted events to audit_logs with before and after values.
 * A model may define `protected array $auditExclude = [...]` to keep extra fields out.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function ($model) {
            Audit::record('created', $model, null, $model->auditFilter($model->getAttributes()));
        });

        static::updated(function ($model) {
            $new = $model->auditFilter($model->getChanges());
            if ($new === []) {
                return;
            }

            $old = [];
            foreach (array_keys($new) as $key) {
                $old[$key] = $model->getRawOriginal($key);
            }

            Audit::record('updated', $model, $old, $new);
        });

        static::deleted(function ($model) {
            Audit::record('deleted', $model, $model->auditFilter($model->getAttributes()), null);
        });
    }

    /** @param array<string, mixed> $attributes */
    public function auditFilter(array $attributes): array
    {
        $excluded = array_merge(
            ['password', 'remember_token', 'created_at', 'updated_at'],
            property_exists($this, 'auditExclude') ? $this->auditExclude : [],
        );

        return array_diff_key($attributes, array_flip($excluded));
    }
}
