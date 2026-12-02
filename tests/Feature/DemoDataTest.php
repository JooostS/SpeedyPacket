<?php

use App\Models\Package;
use App\Models\PackageReturn;
use App\Models\Status;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('seeds 10 accounts and about 60 packages that cover every status', function () {
    $this->seed(DatabaseSeeder::class);

    expect(User::count())->toBe(10)
        ->and(Package::count())->toBeGreaterThanOrEqual(60)
        // "Besteld" is de beginstatus en gaat direct door naar "Aangemeld bij verzender" (UC-04 stap 5)
        ->and(Status::whereNotIn('id', Package::select('status_id'))->pluck('code')->all())->toBe(['ordered']);
});

it('seeds the demo deviations from the requirements', function () {
    $this->seed(DatabaseSeeder::class);

    expect(PackageReturn::count())->toBe(4)
        ->and(Package::whereRelation('trackingCodes', fn ($code) => $code->whereNotNull('expired_at'))->count())->toBe(1)
        ->and(Package::whereHas('statusLogs', fn ($log) => $log->whereNotNull('reason'))->count())->toBe(1)
        ->and(Package::whereRelation('status', 'code', 'delivered_to_customer')->whereDoesntHave('packageReturn')
            ->get()->filter(fn (Package $package) => $package->returnDeadline()->isPast())->count())->toBe(1);
});
