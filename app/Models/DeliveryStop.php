<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['delivery_round_id', 'package_id', 'sequence', 'expected_arrival_at', 'completed_at'])]
class DeliveryStop extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expected_arrival_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<DeliveryRound, $this>
     */
    public function round(): BelongsTo
    {
        return $this->belongsTo(DeliveryRound::class, 'delivery_round_id');
    }

    /**
     * @return BelongsTo<Package, $this>
     */
    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function isCompleted(): bool
    {
        return $this->completed_at !== null;
    }
}
