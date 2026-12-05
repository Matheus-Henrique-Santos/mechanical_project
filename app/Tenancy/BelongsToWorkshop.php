<?php

namespace App\Tenancy;

use App\Models\Workshop;
use App\Tenancy\Exceptions\TenancyViolation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Marks a model as owned by a tenant (single database, `workshop_id` column).
 *
 * - every query is scoped to the current tenant (see WorkshopScope);
 * - `workshop_id` is filled from the current tenant on create and must match it if set by hand;
 * - `workshop_id` can never change after creation.
 *
 * Keep `workshop_id` out of `$fillable`: it is never taken from user input.
 *
 * @mixin Model
 */
trait BelongsToWorkshop
{
    public static function bootBelongsToWorkshop(): void
    {
        static::addGlobalScope(new WorkshopScope);

        static::creating(function (Model $model): void {
            $current = app(CurrentWorkshop::class)->id();
            $given = $model->getAttributes()['workshop_id'] ?? null;

            if ($given === null) {
                if ($current === null) {
                    throw TenancyViolation::missingTenant($model::class);
                }

                $model->setAttribute('workshop_id', $current);

                return;
            }

            if ($current !== null && (int) $given !== $current) {
                throw TenancyViolation::crossTenantWrite($model::class, (int) $given, $current);
            }
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('workshop_id')) {
                throw TenancyViolation::tenantChange($model::class);
            }
        });
    }

    /**
     * @return BelongsTo<Workshop, $this>
     */
    public function workshop(): BelongsTo
    {
        return $this->belongsTo(Workshop::class);
    }

    /**
     * Query across all tenants. Only for platform-level code (reports, maintenance commands).
     *
     * @return Builder<static>
     */
    public static function withoutWorkshopScope(): Builder
    {
        return static::query()->withoutGlobalScope(WorkshopScope::class);
    }
}
