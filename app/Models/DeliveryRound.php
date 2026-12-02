<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'courier_id', 'round_date', 'started_at', 'finished_at', 'last_latitude', 'last_longitude', 'location_at',
])]
class DeliveryRound extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'round_date' => 'date',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'location_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function courier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'courier_id');
    }

    /**
     * De stops in de volgorde van de koerier; afgeronde stops staan onderaan (UC-26 1a).
     *
     * @return HasMany<DeliveryStop, $this>
     */
    public function stops(): HasMany
    {
        return $this->hasMany(DeliveryStop::class)->orderByRaw('completed_at is not null')->orderBy('sequence');
    }

    /**
     * Loopt de ronde nog? Dat is zo zolang hij niet is afgerond.
     * Gebruikt door: DeliveryRoundService (nieuwe stops toevoegen, locatie bewaren) en de view courier/index.
     */
    public function isActive(): bool
    {
        return $this->finished_at === null;
    }

    /**
     * De eerstvolgende stop die nog bezorgd moet worden.
     * Gebruikt door: DeliveryController::complete, om na een aflevering door te gaan naar de volgende stop.
     */
    public function nextOpenStop(): ?DeliveryStop
    {
        return $this->stops()->whereNull('completed_at')->first();
    }
}
