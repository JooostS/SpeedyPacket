<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'package_id', 'reported_by_id', 'qr_token', 'reason', 'remarks', 'cost_bearer', 'amount', 'return_deadline',
])]
class PackageReturn extends Model
{
    /** Een pakket mag binnen dit aantal dagen na aflevering retour (BR-03). */
    public const TERM_DAYS = 30;

    /** @var array<string, string> reden => tekst voor de ontvanger */
    public const REASONS = [
        'not_wanted' => 'Wil pakket niet houden',
        'damaged' => 'Beschadigd',
        'other' => 'Anders',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['return_deadline' => 'date', 'amount' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<Package, $this>
     */
    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function reasonLabel(): string
    {
        return self::REASONS[$this->reason];
    }

    /**
     * De kosten voor op het scherm en op de retourbon (UC-16 stap 3).
     */
    public function costLabel(): string
    {
        return $this->cost_bearer === 'customer'
            ? 'voor rekening van de klant (€ '.number_format((float) $this->amount, 2, ',', '.').')'
            : 'te bepalen';
    }
}
