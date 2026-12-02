<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['package_id', 'code', 'sent_at', 'expired_at'])]
class TrackingCode extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'expired_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Package, $this>
     */
    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    /**
     * Een code is geldig tot er een nieuwe voor hetzelfde pakket komt.
     */
    public function isValid(): bool
    {
        return $this->expired_at === null;
    }
}
