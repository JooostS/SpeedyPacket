<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['from_status_id', 'to_status_id', 'role_id', 'type'])]
class StatusTransition extends Model
{
    /**
     * @return BelongsTo<Status, $this>
     */
    public function fromStatus(): BelongsTo
    {
        return $this->belongsTo(Status::class, 'from_status_id');
    }

    /**
     * @return BelongsTo<Status, $this>
     */
    public function toStatus(): BelongsTo
    {
        return $this->belongsTo(Status::class, 'to_status_id');
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * @param  Builder<StatusTransition>  $query
     */
    public function scopeNormal(Builder $query): void
    {
        $query->where('type', 'normal');
    }

    /**
     * @param  Builder<StatusTransition>  $query
     */
    public function scopeCorrection(Builder $query): void
    {
        $query->where('type', 'correction');
    }
}
