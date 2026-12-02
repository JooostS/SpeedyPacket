<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Eén regel in de statusgeschiedenis van een pakket: wanneer, door wie en hoe (BR-08).
 */
#[Fillable(['package_id', 'status_id', 'user_id', 'method', 'reason'])]
class StatusLog extends Model
{
    /**
     * De methode zoals de gebruiker hem ziet.
     */
    public function methodLabel(): string
    {
        return match ($this->method) {
            'scan' => 'scan',
            'manual' => 'handmatig',
            default => 'systeem',
        };
    }

    /**
     * @return BelongsTo<Package, $this>
     */
    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    /**
     * @return BelongsTo<Status, $this>
     */
    public function status(): BelongsTo
    {
        return $this->belongsTo(Status::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
