<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['province_id', 'postcode_from', 'postcode_to'])]
class PostcodeRange extends Model
{
    /**
     * @return BelongsTo<Province, $this>
     */
    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }

    /**
     * Valt het numerieke deel van de postcode (1000-9999) in deze reeks?
     */
    public function contains(int $postcode): bool
    {
        return $postcode >= $this->postcode_from && $postcode <= $this->postcode_to;
    }
}
