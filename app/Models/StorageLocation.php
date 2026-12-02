<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['province_id', 'label', 'location_type'])]
class StorageLocation extends Model
{
    /**
     * @return BelongsTo<Province, $this>
     */
    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }

    /**
     * Het pakket dat nu op deze plek staat; leeg als de plek vrij is.
     *
     * @return HasOne<Package, $this>
     */
    public function package(): HasOne
    {
        return $this->hasOne(Package::class);
    }
}
