<?php

namespace App\Models;

use Database\Factories\PackageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

#[Fillable([
    'package_number', 'qr_token', 'sender_id', 'recipient_name', 'recipient_email', 'recipient_phone',
    'delivery_street', 'delivery_house_number', 'delivery_postcode', 'delivery_city', 'province_id',
    'delivery_date', 'weight_g', 'length_cm', 'width_cm', 'height_cm', 'price_class_id', 'price',
    'status_id', 'storage_location_id',
])]
class Package extends Model
{
    /** @use HasFactory<PackageFactory> */
    use HasFactory;

    /** @var list<string> */
    private const DELIVERED_STATUSES = ['delivered_to_customer', 'delivered_to_neighbours', 'read_by_billing', 'completed'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'delivery_date' => 'date',
            'price' => 'decimal:2',
            'geocoded_at' => 'datetime',
        ];
    }

    /**
     * Heeft het adres coördinaten? Alleen dan komt de stop op de kaart.
     */
    public function hasLocation(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /**
     * @return BelongsTo<Province, $this>
     */
    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }

    /**
     * @return BelongsTo<PriceClass, $this>
     */
    public function priceClass(): BelongsTo
    {
        return $this->belongsTo(PriceClass::class);
    }

    /**
     * De actuele status; de geschiedenis staat in statusLogs().
     *
     * @return BelongsTo<Status, $this>
     */
    public function status(): BelongsTo
    {
        return $this->belongsTo(Status::class);
    }

    /**
     * De plek in het DC waar het pakket staat; leeg zolang het pakket niet in het DC is.
     *
     * @return BelongsTo<StorageLocation, $this>
     */
    public function storageLocation(): BelongsTo
    {
        return $this->belongsTo(StorageLocation::class);
    }

    /**
     * @return HasMany<StatusLog, $this>
     */
    public function statusLogs(): HasMany
    {
        return $this->hasMany(StatusLog::class)->orderBy('id');
    }

    /**
     * @return HasMany<TrackingCode, $this>
     */
    public function trackingCodes(): HasMany
    {
        return $this->hasMany(TrackingCode::class);
    }

    /**
     * De code die nu geldt; de eerdere codes zijn vervallen (UC-14).
     *
     * @return HasOne<TrackingCode, $this>
     */
    public function activeTrackingCode(): HasOne
    {
        return $this->hasOne(TrackingCode::class)->whereNull('expired_at');
    }

    /**
     * De uitlezing door het facturatiesysteem; er is er hooguit één per pakket (BR-02).
     *
     * @return HasOne<BillingReadout, $this>
     */
    public function billingReadout(): HasOne
    {
        return $this->hasOne(BillingReadout::class);
    }

    /**
     * Het retourdossier; er is er hooguit één per pakket.
     *
     * @return HasOne<PackageReturn, $this>
     */
    public function packageReturn(): HasOne
    {
        return $this->hasOne(PackageReturn::class);
    }

    /**
     * Afgeleverd bij klant of buren, ook als facturatie al verder is.
     */
    public function isDelivered(): bool
    {
        return in_array($this->status->code, self::DELIVERED_STATUSES, true);
    }

    /**
     * De ontvanger mag wijzigen tot het pakket bij de bezorgkoerier is, en weer na "Niet thuis" (UC-13, UC-31).
     */
    public function canRecipientEdit(): bool
    {
        return $this->status->code === 'not_home_back_to_collection_point'
            || $this->status->sort_order < Status::withCode('handed_to_delivery_courier')->sort_order;
    }

    /**
     * Moment van de laatste aflevering uit de statusgeschiedenis, of null.
     */
    public function deliveredAt(): ?Carbon
    {
        if (! $this->isDelivered()) {
            return null;
        }

        return $this->statusLogs()
            ->whereHas('status', fn (Builder $status) => $status->whereIn('code', ['delivered_to_customer', 'delivered_to_neighbours']))
            ->reorder()
            ->latest('id')
            ->value('created_at');
    }

    /**
     * Uiterste retourdag: afleverdag plus 30 dagen (BR-03), of null.
     */
    public function returnDeadline(): ?Carbon
    {
        return $this->deliveredAt()?->copy()->startOfDay()->addDays(PackageReturn::TERM_DAYS);
    }

    /**
     * Pakketten van een ontvanger: hetzelfde e-mailadres als zijn account.
     *
     * @param  Builder<Package>  $query
     */
    public function scopeForRecipient(Builder $query, User $user): void
    {
        $query->whereRaw('LOWER(recipient_email) = ?', [Str::lower($user->email)]);
    }

    /**
     * Nog bij de verzender.
     *
     * @param  Builder<Package>  $query
     */
    public function scopePreparing(Builder $query): void
    {
        $query->whereRelation('status', 'phase', 'sender');
    }

    /**
     * Afgeleverd, ook als al gefactureerd.
     *
     * @param  Builder<Package>  $query
     */
    public function scopeDelivered(Builder $query): void
    {
        $query->whereHas('status', fn (Builder $status) => $status->whereIn('code', self::DELIVERED_STATUSES));
    }

    /**
     * In de retourstroom.
     *
     * @param  Builder<Package>  $query
     */
    public function scopeReturning(Builder $query): void
    {
        $query->whereRelation('status', 'phase', 'return');
    }

    /**
     * Niet afgeleverd en niet retour (dus ook nog bij de verzender).
     *
     * @param  Builder<Package>  $query
     */
    public function scopeUnderway(Builder $query): void
    {
        $query->whereDoesntHave('status', fn (Builder $status) => $status->where('phase', 'return')->orWhereIn('code', self::DELIVERED_STATUSES));
    }

    /**
     * Zoekt op pakketnummer, QR-token of retourbon-token (UC-23). Met parameters, dus geen SQL-injectie.
     */
    public static function findByCode(string $code): ?self
    {
        // Ook de token op een retourbon vindt het pakket, zodat het DC een retour kan scannen (UC-23)
        return static::query()
            ->where('package_number', $code)
            ->orWhere('qr_token', $code)
            ->orWhereIn('id', PackageReturn::query()->where('qr_token', $code)->select('package_id'))
            ->first();
    }

    /**
     * Hoort de gescande code bij dit pakket? Controle bij het afleveren.
     */
    public function matchesCode(string $code): bool
    {
        return $code === $this->package_number || hash_equals($this->qr_token, $code);
    }

    /**
     * Afleveradres op één regel, bijvoorbeeld "Dorpsstraat 4, 2801 AB Gouda".
     */
    public function deliveryAddress(): string
    {
        return "{$this->delivery_street} {$this->delivery_house_number}, {$this->formattedPostcode()} {$this->delivery_city}";
    }

    /**
     * Postcode met spatie, bijvoorbeeld "2801 AB".
     */
    public function formattedPostcode(): string
    {
        return substr($this->delivery_postcode, 0, 4).' '.substr($this->delivery_postcode, 4);
    }

    /**
     * Gewicht in kilo's met komma ("2,4"); de database bewaart gram.
     */
    public function weightInKg(): string
    {
        return rtrim(rtrim(number_format($this->weight_g / 1000, 3, ',', ''), '0'), ',');
    }
}
