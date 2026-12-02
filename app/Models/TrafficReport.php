<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'province_id', 'source', 'external_id', 'type', 'road', 'description', 'latitude', 'longitude', 'valid_from', 'valid_until',
])]
class TrafficReport extends Model
{
    /** @var array<string, string> type => tekst voor de koerier */
    public const TYPES = [
        'accident' => 'Ongeval',
        'jam' => 'File',
        'closure' => 'Afsluiting',
        'obstruction' => 'Obstakel',
        'roadworks' => 'Wegwerkzaamheden',
        'other' => 'Overig',
    ];

    /** Een melding die langer dan dit aantal dagen geleden begon is geen actuele hinder meer. */
    public const MAX_AGE_DAYS = 7;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['valid_from' => 'datetime', 'valid_until' => 'datetime'];
    }

    /**
     * @return BelongsTo<Province, $this>
     */
    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }

    /**
     * De Nederlandse naam van het soort melding, bijvoorbeeld "File". Gebruikt door: view courier/traffic.
     */
    public function typeLabel(): string
    {
        return self::TYPES[$this->type];
    }

    /**
     * De kleur van het badge: roze voor wat de route nu blokkeert of gevaarlijk is, goud voor de rest.
     * Gebruikt door: view courier/traffic.
     */
    public function tone(): string
    {
        return in_array($this->type, ['accident', 'closure'], true) ? 'blush' : 'gold';
    }

    /**
     * Alleen de meldingen in deze provincie. Gebruik: TrafficReport::forProvince($province).
     * Gebruikt door: TrafficController en StartPageService (startpagina koerier).
     *
     * @param  Builder<TrafficReport>  $query
     */
    public function scopeForProvince(Builder $query, Province $province): void
    {
        $query->where('province_id', $province->id);
    }

    /**
     * Meldingen die nu gelden: begonnen, niet ouder dan MAX_AGE_DAYS en niet verlopen.
     * Gebruikt door: currentFor() en StartPageService, altijd samen met forProvince().
     *
     * @param  Builder<TrafficReport>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query
            ->where(fn (Builder $from) => $from->whereNull('valid_from')->orWhereBetween('valid_from', [now()->subDays(self::MAX_AGE_DAYS), now()]))
            ->where(fn (Builder $until) => $until->whereNull('valid_until')->orWhere('valid_until', '>', now()));
    }

    /**
     * De actuele meldingen in een provincie, het ergste eerst (de volgorde van TYPES), binnen een soort de nieuwste bovenaan.
     * Gebruikt door: TrafficController en de bezorglijst (DeliveryRoundController::index).
     *
     * @return Collection<int, TrafficReport>
     */
    public static function currentFor(Province $province): Collection
    {
        return static::query()->forProvince($province)->active()->latest('valid_from')->get()
            ->sortBy(fn (TrafficReport $report) => array_search($report->type, array_keys(self::TYPES)))
            ->values();
    }
}
