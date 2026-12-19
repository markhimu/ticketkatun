<?php

namespace App\Models\Concerns;

use App\Support\OrgContext;
use Illuminate\Database\Eloquent\Builder;

/**
 * Global organization scope (§5). When an organizer request is in progress every query on
 * these models is limited to that organization, so a guessed id from another org is a 404.
 * Models with an organization_id column are filtered directly; event-owned models via events.
 */
trait ScopedToOrganization
{
    public static function bootScopedToOrganization(): void
    {
        static::addGlobalScope('organization', function (Builder $builder) {
            $orgId = app(OrgContext::class)->id();
            if ($orgId === null) {
                return;
            }
            $model = $builder->getModel();
            $table = $model->getTable();
            if (property_exists($model, 'organizationViaEvent') && $model->organizationViaEvent) {
                $builder->whereIn($table.'.event_id', function ($q) use ($orgId) {
                    $q->select('id')->from('events')->where('organization_id', $orgId);
                });
            } else {
                $builder->where($table.'.organization_id', $orgId);
            }
        });
    }
}
