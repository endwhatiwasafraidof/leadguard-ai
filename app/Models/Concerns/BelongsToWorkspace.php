<?php

namespace App\Models\Concerns;

use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

trait BelongsToWorkspace
{
    public static function bootBelongsToWorkspace(): void
    {
        static::creating(function ($model): void {
            if (empty($model->workspace_id) && Auth::hasUser() && Auth::user()->workspace_id) {
                $model->workspace_id = Auth::user()->workspace_id;
            }
        });

        static::addGlobalScope('workspace', function (Builder $builder): void {
            if (Auth::hasUser() && Auth::user()->workspace_id) {
                $builder->where(
                    $builder->getModel()->getTable() . '.workspace_id',
                    Auth::user()->workspace_id
                );
            }
        });
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}