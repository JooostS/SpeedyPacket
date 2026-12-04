<?php

namespace Database\Seeders;

use App\Models\ApiClient;
use App\Models\Package;
use App\Models\Role;
use App\Models\Status;
use App\Models\StatusLog;
use App\Models\StatusTransition;
use App\Models\User;
use App\Services\BillingService;
use App\Services\PackageReturnService;
use App\Services\PackageService;
use App\Services\StatusService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

/**
 * Ca. 65 pakketten in alle statussen (TO 6.3), aangemaakt via dezelfde services als de applicatie zelf.
 * Zo kloppen de statuslogs, opslagplekken, prijzen en trackcodes vanzelf.
 *
 * Demo-afwijkingen (PvE eis 17), te vinden bij de ontvanger Lotte Meijer (lotmei@speedypacket.nl):
 * - niet thuis: 2 pakketten staan op "Niet thuis, terug naar verzamelpunt", 3 zijn bij de buren afgeleverd
 * - gewijzigd adres: een pakket bij "Verzender heeft het klaarstaan" heeft een nieuw adres en een vervallen trackcode
 * - retour op tijd: 4 retouren in elke fase van het retourproces; retour te laat: een pakket van 40 dagen geleden
 * - dubbele facturatie: de uitgelezen pakketten geven 409 als je ze met het getoonde token opnieuw uitleest
 * - correctie door de coördinator: een pakket dat is teruggezet naar "Aangemeld bij DC" met reden
 * - dubbele scan en ongeldige postcode: scan een pakket twee keer, of meld er een aan met postcode 0000AA
 */
class PackageSeeder extends Seeder
{
    /**
     * Echte adressen (postcode en huisnummer kloppen, gecontroleerd bij PDOK), zodat ze op de kaart van de koerier
     * op de goede plek staan. Utrecht en Zuid-Holland hebben er meer, want daar rijden de demokoeriers.
     *
     * @var array<string, list<array{string, string, string}>> provinciecode => lijst van [straat, postcode, plaats]
     */
    private const ADDRESSES = [
        'NH' => [['Damrak 12', '1012LG', 'Amsterdam']],
        'FL' => [['Stationsplein 1', '1315KS', 'Almere']],
        'ZH' => [
            ['Coolsingel 40', '3011AD', 'Rotterdam'],
            ['Blaak 10', '3011TA', 'Rotterdam'],
            ['Hoogstraat 100', '3011PT', 'Rotterdam'],
            ['Binnenhof 1', '2513AA', 'Den Haag'],
        ],
        'UT' => [
            ['Oudegracht 112', '3511AW', 'Utrecht'],
            ['Neude 11', '3512AE', 'Utrecht'],
            ['Janskerkhof 3', '3512BK', 'Utrecht'],
            ['Vredenburg 40', '3511BD', 'Utrecht'],
            ['Mariaplaats 3', '3511LH', 'Utrecht'],
            ['Lucasbolwerk 10', '3512EH', 'Utrecht'],
        ],
        'GE' => [['Velperplein 1', '6811AG', 'Arnhem']],
        'ZE' => [['Lange Delft 25', '4331AK', 'Middelburg']],
        'NB' => [['Markt 17', '5611EB', 'Eindhoven']],
        'LI' => [['Vrijthof 5', '6211LC', 'Maastricht']],
        'OV' => [['Langestraat 2', '7511HC', 'Enschede']],
        'DR' => [['Marktplein 1', '7811AM', 'Emmen']],
        'FR' => [['Nieuwestad 90', '8911CW', 'Leeuwarden']],
        'GR' => [['Grote Markt 1', '9712HN', 'Groningen']],
    ];

    /** @var array<string, int> hoeveel adressen er per provincie al zijn gebruikt, zodat ze afwisselen */
    private array $addressesUsed = [];

    /** @var list<array{float, int, int, int}> gewicht in kg en afmetingen in cm; elke maat past in de prijstabel */
    private const SIZES = [[0.8, 25, 18, 5], [2.4, 30, 20, 15], [4.2, 45, 30, 25], [8.5, 60, 40, 30], [15, 80, 50, 40]];

    /** @var list<string> */
    private const NAMES = [
        'Jeroen Visser', 'Sophie Mulder', 'Daan Bos', 'Fleur Dekker', 'Ruben Peters', 'Noor Hendriks',
        'Thijs Kok', 'Lisa van Leeuwen', 'Sem Smits', 'Eva Willems',
    ];

    /**
     * Hoeveel pakketten er op welke status komen, plus eventueel de provincies waarin ze bezorgd worden.
     * De pakketten in bezorging zijn voor vandaag en voor de koeriers in Utrecht en Zuid-Holland.
     *
     * @var list<array{string, int, 2?: list<string>}>
     */
    private const PLAN = [
        ['registered_at_sender', 4],
        ['sender_packing', 2],
        ['sender_sorting', 2],
        ['sender_ready', 3],
        ['picked_up_at_sender', 3],
        ['delivered_to_dc', 2],
        ['registered_at_dc', 3],
        ['sorting_at_dc', 3],
        ['ready_at_dc', 3],
        ['handed_to_courier', 2],
        ['delivered_to_collection_point', 2],
        ['registered_at_province', 2],
        ['sorting_at_province', 2],
        ['ready_for_courier', 3],
        ['handed_to_delivery_courier', 6, ['UT', 'UT', 'UT', 'UT', 'ZH', 'ZH']],
        ['not_home_back_to_collection_point', 2, ['UT', 'ZH']],
        ['delivered_to_customer', 6],
        ['delivered_to_neighbours', 3],
        ['read_by_billing', 3],
        ['completed', 3],
    ];

    /** @var array<string, Collection<int, User>> */
    private array $users;

    private ApiClient $billingClient;

    private int $counter = 0;

    public function __construct(
        private PackageService $packages,
        private StatusService $statuses,
        private PackageReturnService $returns,
        private BillingService $billing,
    ) {}

    public function run(): void
    {
        // De trackcode-mails horen bij echte aanmeldingen; bij testdata moeten ze niet in de wachtrij belanden
        Queue::fake();

        $this->users = User::with('role')->get()->groupBy(fn (User $user) => $user->role->name)->all();

        $token = Str::random(40);
        $this->billingClient = ApiClient::create(['name' => 'Facturatie', 'token_hash' => hash('sha256', $token), 'is_active' => true]);

        foreach (self::PLAN as $row) {
            foreach (range(0, $row[1] - 1) as $i) {
                $this->createAt($row[0], ($row[2] ?? [])[$i] ?? null);
            }
        }

        $this->seedSpecialCases();

        $this->command?->info('Facturatie-API-token (alleen nu zichtbaar): '.$token);
        $this->command?->info(Package::count().' pakketten aangemaakt.');
    }

    /**
     * Drie testpakketten per dag van vandaag tot en met $until, zodat elke rol op elke dag iets te doen heeft:
     * een net aangemeld pakket (verzender), een pakket dat het DC moet scannen en een pakket dat de koerier nog
     * moet bezorgen (rayon Utrecht of Zuid-Holland). De ontvangers wisselen tussen Lotte, Emma en de testgebruiker.
     * Gebruikt door: WeekPackageSeeder (php artisan db:seed --class=WeekPackageSeeder).
     */
    public function seedDays(Carbon $until): void
    {
        Queue::fake();

        $this->users = User::with('role')->get()->groupBy(fn (User $user) => $user->role->name)->all();

        $recipients = ['lotmei@speedypacket.nl', 'emmboe@speedypacket.nl', 'schreudersjoost08@gmail.com'];
        $count = 0;

        for ($day = today(); $day->lte($until); $day = $day->copy()->addDay()) {
            foreach ([['registered_at_sender', 'UT'], ['picked_up_at_sender', 'ZH'], ['handed_to_delivery_courier', $day->day % 2 ? 'UT' : 'ZH']] as $slot => [$status, $province]) {
                $this->createAt($status, $province, $recipients[($day->day + $slot) % count($recipients)], null, $day->toDateString());
                $count++;
            }
        }

        $this->command?->info($count.' testpakketten aangemaakt tot en met '.$until->toDateString().'.');
    }

    /**
     * De afwijkingen uit PvE eis 17 die niet uit het schema volgen.
     */
    private function seedSpecialCases(): void
    {
        $lotte = $this->userByEmail('lotmei@speedypacket.nl');

        // Retour op tijd, in elke fase van het retourproces; de reden 'niet gewild' is voor rekening van de klant
        foreach ([
            ['return_registered', 'damaged'],
            ['return_received_at_dc', 'not_wanted'],
            ['return_sent_to_sender', 'other'],
            ['return_delivered_to_sender', 'damaged'],
        ] as [$target, $reason]) {
            $package = $this->createAt('delivered_to_customer', null, $lotte->email, 5);
            $this->returns->create($package, $lotte, $reason, $reason === 'damaged' ? 'De doos was open toen hij aankwam.' : null);
            $package->refresh();

            foreach ($this->stepsBetween('return_registered', $target) as $status) {
                $this->step($package, $status);
            }

            $this->spreadLog($package);
        }

        // Retour te laat (40 dagen geleden afgeleverd) en bijna te laat (28 dagen, nog 2 dagen)
        $this->createAt('delivered_to_customer', null, $lotte->email, 40);
        $this->createAt('delivered_to_customer', null, $lotte->email, 28);

        // Gewijzigd adres: de ontvanger kiest een adres in een andere provincie, de oude trackcode vervalt
        $moved = $this->createAt('sender_ready', 'UT', $lotte->email);
        [$street, $postcode, $city] = self::ADDRESSES['GR'][0];
        $this->packages->updateDelivery($moved, [
            'delivery_date' => today()->addDays(4)->toDateString(),
            'street' => $street,
            'postcode' => $postcode,
            'city' => $city,
        ], $lotte);

        // Correctie door de coördinator: een te ver doorgezet pakket gaat een stap terug, met reden
        $corrected = $this->createAt('sorting_at_dc');
        $this->statuses->set(
            $corrected,
            'registered_at_dc',
            $this->users[Role::DC_COORDINATOR]->first(),
            'manual',
            'Verkeerd gescand, het pakket was nog niet gesorteerd.',
        );
        $this->spreadLog($corrected);
    }

    /**
     * Meldt een pakket aan en zet het via de gewone overgangen op de gewenste status.
     *
     * @param  string|null  $provinceCode  de provincie van het afleveradres; leeg is afwisselend
     * @param  int|null  $deliveredDaysAgo  geef alleen mee voor een afgeleverd pakket dat dan zo lang geleden is bezorgd
     * @param  string|null  $deliveryDate  vaste bezorgdatum (Y-m-d); leeg volgt uit de status
     */
    private function createAt(string $target, ?string $provinceCode = null, ?string $recipientEmail = null, ?int $deliveredDaysAgo = null, ?string $deliveryDate = null): Package
    {
        $i = $this->counter++;
        $province = $provinceCode ?? array_keys(self::ADDRESSES)[$i % count(self::ADDRESSES)];
        $addresses = self::ADDRESSES[$province];
        $this->addressesUsed[$province] = ($this->addressesUsed[$province] ?? -1) + 1;
        [$street, $postcode, $city] = $addresses[$this->addressesUsed[$province] % count($addresses)];
        [$weight, $length, $width, $height] = self::SIZES[$i % count(self::SIZES)];
        [$name, $email] = $this->recipient($i, $recipientEmail);

        $senders = $this->users[Role::SENDER];

        $package = $this->packages->registerMany($senders[$i % $senders->count()], [[
            'recipient_name' => $name,
            'recipient_email' => $email,
            'street' => $street,
            'postcode' => $postcode,
            'city' => $city,
            'delivery_date' => $deliveryDate ?? $this->deliveryDate($target, $i)->toDateString(),
            'weight_kg' => $weight,
            'length_cm' => $length,
            'width_cm' => $width,
            'height_cm' => $height,
        ]])->first();

        foreach ($this->stepsBetween('registered_at_sender', $this->routeEnd($target)) as $status) {
            $this->step($package, $status);
        }

        foreach ($this->stepsAfterRoute($target) as $status) {
            $this->step($package, $status);
        }

        if ($package->isDelivered()) {
            $this->backdate($package, now()->subDays($deliveredDaysAgo ?? (1 + $i % 10)));
        }

        $this->spreadLog($package);

        return $package->refresh();
    }

    /**
     * De statussen na "Aangemeld bij verzender" tot en met $to, in de volgorde van het diagram.
     *
     * @return Collection<int, Status>
     */
    private function stepsBetween(string $from, string $to)
    {
        return Status::query()
            ->whereBetween('sort_order', [Status::withCode($from)->sort_order + 1, Status::withCode($to)->sort_order])
            ->orderBy('sort_order')
            ->get();
    }

    /**
     * Tot hoever het pakket over de hoofdroute loopt; alles daarna is een zijtak (aflevering, niet thuis, facturatie).
     */
    private function routeEnd(string $target): string
    {
        $handed = Status::withCode('handed_to_delivery_courier');

        return Status::withCode($target)->sort_order > $handed->sort_order || $target === 'not_home_back_to_collection_point'
            ? $handed->code
            : $target;
    }

    /**
     * @return list<string>
     */
    private function stepsAfterRoute(string $target): array
    {
        return match ($target) {
            'delivered_to_customer', 'delivered_to_neighbours', 'not_home_back_to_collection_point' => [$target],
            'read_by_billing' => ['delivered_to_customer', 'read_by_billing'],
            'completed' => ['delivered_to_customer', 'read_by_billing', 'completed'],
            default => [],
        };
    }

    /**
     * Zet het pakket één stap verder met de rol die het diagram daarvoor aanwijst; facturatie loopt via de BillingService.
     */
    private function step(Package $package, Status|string $to): void
    {
        $to = $to instanceof Status ? $to : Status::withCode($to);

        if ($to->code === 'read_by_billing') {
            $this->billing->markRead($package, $this->billingClient);
        } elseif ($to->code === 'completed') {
            $this->billing->markPaid($package);
        } else {
            $role = StatusTransition::query()
                ->where('from_status_id', $package->status_id)
                ->where('to_status_id', $to->id)
                ->normal()
                ->with('role')
                ->firstOrFail()
                ->role?->name;

            $this->statuses->set($package, $to, $role ? $this->actorFor($role, $package) : null, $role === Role::SENDER ? 'manual' : 'scan');
        }

        $package->refresh();
    }

    private function actorFor(string $role, Package $package): User
    {
        $users = $this->users[$role];

        return match ($role) {
            Role::COURIER => $users->firstWhere('province_id', $package->province_id) ?? $users->first(),
            Role::RECIPIENT => $this->userByEmail($package->recipient_email) ?? $users->first(),
            Role::SENDER => $package->sender,
            default => $users[$package->id % $users->count()],
        };
    }

    /**
     * Elke vierde ontvanger is Lotte en elke zevende Emma, zodat hun overzicht gevuld is; de rest heeft een verzonnen naam.
     *
     * @return array{string, string}
     */
    private function recipient(int $i, ?string $email): array
    {
        if ($email === null) {
            $email = match (true) {
                $i % 4 === 0 => 'lotmei@speedypacket.nl',
                $i % 7 === 3 => 'emmboe@speedypacket.nl',
                default => null,
            };
        }

        if ($email !== null && $user = $this->userByEmail($email)) {
            return [$user->name, $user->email];
        }

        $name = self::NAMES[$i % count(self::NAMES)];

        return [$name, Str::slug($name, '.').'@voorbeeld.nl'];
    }

    private function userByEmail(string $email): ?User
    {
        return collect($this->users)->flatten()->first(fn (User $user) => $user->email === strtolower($email));
    }

    /**
     * Pakketten onderweg worden morgen of later bezorgd, pakketten in bezorging vandaag en afgeleverde pakketten in het verleden.
     */
    private function deliveryDate(string $target, int $i): Carbon
    {
        $sortOrder = Status::withCode($target)->sort_order;
        $handed = Status::withCode('handed_to_delivery_courier')->sort_order;

        return match (true) {
            $sortOrder < $handed => today()->addDays(1 + $i % 3),
            $sortOrder === $handed || $target === 'not_home_back_to_collection_point' => today(),
            default => today()->subDays(1 + $i % 10),
        };
    }

    /**
     * Zorgt dat er tussen elke stap in de geschiedenis een paar minuten zit. Werkt van nieuw naar oud, zodat er niets
     * in de toekomst komt; stappen die al verder uit elkaar liggen blijven staan.
     */
    private function spreadLog(Package $package): void
    {
        $next = null;

        foreach ($package->statusLogs()->get()->reverse() as $log) {
            $moment = $log->created_at;
            $latest = $next?->copy()->subMinutes(random_int(3, 9));

            if ($latest && $moment->gt($latest)) {
                $moment = $latest;
                StatusLog::whereKey($log->id)->update(['created_at' => $moment, 'updated_at' => $moment]);
            }

            $next = $moment;
        }

        // het pakket is aangemeld bij de eerste statusregel
        if ($next) {
            Package::whereKey($package->id)->update(['created_at' => $next]);
        }
    }

    /**
     * Zet de statuslog van een afgeleverd pakket in het verleden, met de aflevering op $deliveredAt.
     * De retourtermijn (BR-03) rekent vanaf dit moment.
     */
    private function backdate(Package $package, Carbon $deliveredAt): void
    {
        $logs = $package->statusLogs()->get();
        $deliveryIndex = $logs->search(fn (StatusLog $log) => in_array($log->status->code, ['delivered_to_customer', 'delivered_to_neighbours', 'not_home_back_to_collection_point'], true));

        foreach ($logs as $index => $log) {
            $moment = $deliveredAt->copy()->addHours(($index - $deliveryIndex) * 4);

            StatusLog::whereKey($log->id)->update(['created_at' => $moment, 'updated_at' => $moment]);
        }

        // het pakket is aangemeld bij de eerste statusregel; het dashboard rekent hiermee de afleversnelheid uit
        Package::whereKey($package->id)->update(['created_at' => $deliveredAt->copy()->subHours($deliveryIndex * 4)]);
    }
}
