<?php

namespace App\Http\Controllers;

use App\Http\Requests\DashboardRequest;
use App\Models\Role;
use App\Services\DashboardService;
use App\Services\StartPageService;
use Illuminate\View\View;

/**
 * Het scherm na het inloggen: per rol een overzicht van de eigen pakketten, taken en snelkoppelingen.
 * De beheerder en de DC-coördinator zien daaronder ook de prestaties van een gekozen periode (UC-42).
 */
class StartController extends Controller
{
    /**
     * Toont de startpagina die bij de rol hoort.
     *
     * Zo werkt het: StartPageService geeft de view en de gegevens voor de rol. Voor de beheerder en de coördinator
     * komen de cijfers van DashboardService daarbij.
     * Gebruikt door: route GET /start (start), waar elke gebruiker na de 2FA terechtkomt.
     */
    public function __invoke(DashboardRequest $request, StartPageService $start, DashboardService $dashboard): View
    {
        $user = $request->user();
        [$view, $data] = $start->for($user);

        if ($user->hasRole(Role::ADMIN, Role::DC_COORDINATOR)) {
            $from = $request->boundedFrom();
            $to = $request->to();

            $data += ['from' => $from, 'to' => $to, 'figures' => $dashboard->figures($from, $to)];
        }

        return view("start.{$view}", [...$data, 'user' => $user]);
    }
}
