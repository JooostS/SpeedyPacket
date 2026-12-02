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
     * Staat het afleveradres op de kaart? Zonder dat is het adres onbekend of nog niet opgezocht.
     * Gebruikt door: CourierMapController, om te bepalen welke stops op de kaart komen.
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
     * Is het pakket afgeleverd, bij de klant of bij de buren (ook als facturatie het al heeft uitgelezen)?
     * Gebruikt door: deliveredAt() en daarmee de retourtermijn.
     */
    public function isDelivered(): bool
    {
        return in_array($this->status->code, self::DELIVERED_STATUSES, true);
    }

    /**
     * De ontvanger wijzigt datum en adres tot het pakket bij de bezorgkoerier is (UC-13 1a).
     * Na "Niet thuis" mag hij een nieuwe datum kiezen (UC-31 stap 5).
     *
     * Zo werkt het: vergelijkt de volgorde (sort_order) van de huidige status met "Bij bezorgkoerier".
     * Gebruikt door: PackageService::updateDelivery en de knop "Wijzigen" in de views van de ontvanger.
     */
    public function canRecipientEdit(): bool
    {
        return $this->status->code === 'not_home_back_to_collection_point'
            || $this->status->sort_order < Status::withCode('handed_to_delivery_courier')->sort_order;
    }

    /**
     * Het moment van de laatste aflevering; null als het pakket niet is afgeleverd.
     * Zo werkt het: zoekt in de statusgeschiedenis de laatste regel met een afleverstatus.
     * Gebruikt door: returnDeadline() en de retourbon (PackageReturnController::show).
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
     * De laatste dag waarop het pakket retour mag (BR-03); null als het pakket niet is afgeleverd.
     * Zo werkt het: de afleverdag plus 30 dagen (PackageReturn::TERM_DAYS).
     * Gebruikt door: PackageReturnService::create, PackageReturnController::create en StartPageService (ontvanger).
     */
    public function returnDeadline(): ?Carbon
    {
        return $this->deliveredAt()?->copy()->startOfDay()->addDays(PackageReturn::TERM_DAYS);
    }

    /**
     * De pakketten van een ontvanger: die waarvan het e-mailadres van de ontvanger gelijk is aan dat van zijn account.
     * Gebruik: Package::forRecipient($user).
     * Gebruikt door: RecipientPackageController, PackagePolicy en StartPageService.
     *
     * @param  Builder<Package>  $query
     */
    public function scopeForRecipient(Builder $query, User $user): void
    {
        $query->whereRaw('LOWER(recipient_email) = ?', [Str::lower($user->email)]);
    }

    /**
     * Pakketten die nog bij de verzender zijn.
     * Gebruikt door: StartPageService (startpagina verzender).
     *
     * @param  Builder<Package>  $query
     */
    public function scopePreparing(Builder $query): void
    {
        $query->whereRelation('status', 'phase', 'sender');
    }

    /**
     * Pakketten die zijn afgeleverd, ook als ze al zijn uitgelezen of afgerond door facturatie.
     * Gebruikt door: StartPageService (verzender en ontvanger).
     *
     * @param  Builder<Package>  $query
     */
    public function scopeDelivered(Builder $query): void
    {
        $query->whereHas('status', fn (Builder $status) => $status->whereIn('code', self::DELIVERED_STATUSES));
    }

    /**
     * Pakketten in de retourstroom.
     * Gebruikt door: StartPageService (verzender en ontvanger).
     *
     * @param  Builder<Package>  $query
     */
    public function scopeReturning(Builder $query): void
    {
        $query->whereRelation('status', 'phase', 'return');
    }

    /**
     * Pakketten die nog onderweg zijn naar de ontvanger: niet afgeleverd en niet retour. Dit zijn ook de pakketten
     * die nog bij de verzender staan.
     * Gebruikt door: StartPageService (verzender en ontvanger).
     *
     * @param  Builder<Package>  $query
     */
    public function scopeUnderway(Builder $query): void
    {
        $query->whereDoesntHave('status', fn (Builder $status) => $status->where('phase', 'return')->orWhereIn('code', self::DELIVERED_STATUSES));
    }

    /**
     * Zoek een pakket op pakketnummer ("SP-000123") of QR-token. Altijd met parameters, nooit in de query geplakt.
     * Gebruikt door: ScanController (scannen en handmatig invoeren).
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
     * Hoort deze gescande code (pakketnummer of QR-token) bij dit pakket? De koerier controleert hiermee het adres.
     * Gebruikt door: DeliveryRoundService::complete, bij het afleveren.
     */
    public function matchesCode(string $code): bool
    {
        return $code === $this->package_number || hash_equals($this->qr_token, $code);
    }

    /**
     * Het afleveradres op één regel, bijvoorbeeld "Dorpsstraat 4, 2801 AB Gouda".
     * Gebruikt door: de views van de koerier, de DC-schermen en de e-mail met de trackcode.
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
     * Gewicht in kilo's met een decimale komma, bijvoorbeeld "2,4".
     * De database bewaart gram; dit is alleen voor het tonen. Gebruikt door: de views met pakketgegevens.
     */
    public function weightInKg(): string
    {
        return rtrim(rtrim(number_format($this->weight_g / 1000, 3, ',', ''), '0'), ',');
    }
}
