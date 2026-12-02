<?php

use App\Models\PostcodeRange;
use App\Models\PriceClass;
use App\Models\Province;
use App\Models\Role;
use App\Models\Status;
use App\Models\StatusTransition;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();
});

it('seeds the six roles, twelve provinces and twenty-five statuses', function () {
    expect(Role::count())->toBe(6)
        ->and(Province::count())->toBe(12)
        ->and(Status::count())->toBe(25);
});

it('gives every postcode from 1000 to 9999 exactly one province', function () {
    $ranges = PostcodeRange::all();

    foreach (range(1000, 9999) as $postcode) {
        $matches = $ranges->filter(fn (PostcodeRange $range) => $range->contains($postcode))->count();

        expect($matches)->toBe(1, "postcode {$postcode} matched {$matches} ranges");
    }
});

it('picks the cheapest price class that fits weight and size', function (int $weight, int $dimension, ?string $expected) {
    expect(PriceClass::forPackage($weight, $dimension)?->name)->toBe($expected);
})->with([
    'exactly the brievenbus limit' => [2000, 38, 'Brievenbuspakje'],
    'one gram over the weight limit' => [2001, 38, 'Klein'],
    'light but long' => [500, 61, 'Medium'],
    'largest class' => [30000, 175, 'Extra groot'],
    'too heavy for any class' => [30001, 10, null],
    'too big for any class' => [100, 176, null],
]);

it('only lets the dc coordinator take a step back', function () {
    $coordinatorId = Role::where('name', Role::DC_COORDINATOR)->value('id');

    expect(StatusTransition::correction()->pluck('role_id')->unique()->all())->toBe([$coordinatorId]);
});

it('allows a dc employee to register a package at the dc, but a sender not', function () {
    $from = Status::withCode('delivered_to_dc');
    $to = Status::withCode('registered_at_dc');
    $transitions = StatusTransition::normal()->where('from_status_id', $from->id)->where('to_status_id', $to->id);

    expect($transitions->clone()->whereRelation('role', 'name', Role::DC_EMPLOYEE)->exists())->toBeTrue()
        ->and($transitions->clone()->whereRelation('role', 'name', Role::SENDER)->exists())->toBeFalse();
});

it('never allows going back to ordered, and has no corrections outside dc, collection point and delivery', function () {
    $ordered = Status::withCode('ordered');

    expect(StatusTransition::where('to_status_id', $ordered->id)->exists())->toBeFalse();

    $correctionPhases = StatusTransition::correction()->with('fromStatus')->get()
        ->pluck('fromStatus.phase')->unique()->sort()->values()->all();

    expect($correctionPhases)->toBe(['collection_point', 'delivery', 'distribution_center']);
});
