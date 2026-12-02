<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'name', 'phase', 'sort_order'])]
class Status extends Model
{
    /**
     * Zoek een status op zijn vaste code, bijvoorbeeld 'delivered_to_customer'.
     */
    public static function withCode(string $code): self
    {
        return static::query()->where('code', $code)->firstOrFail();
    }

    /**
     * De kleur van het statusbadge: oranje bij de verzender, goud onderweg, mosterd voltooid, roze als er iets mis is.
     */
    public function tone(): string
    {
        return match (true) {
            $this->code === 'not_home_back_to_collection_point', $this->phase === 'return' => 'blush',
            str_starts_with($this->code, 'delivered_to_') && $this->phase === 'delivery',
            $this->phase === 'billing' => 'mustard',
            $this->phase === 'sender' => 'orange',
            default => 'gold',
        };
    }
}
