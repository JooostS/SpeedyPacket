<?php

namespace App\Http\Controllers;

use App\Http\Requests\DashboardRequest;
use App\Models\Role;
use App\Services\DashboardService;
use App\Services\StartPageService;
use Illuminate\View\View;

/**
 * Het startscherm na het inloggen, per rol.
 */
class StartController extends Controller
{
    /**
     * Gegevens komen van StartPageService; beheerder en coördinator krijgen ook de cijfers (UC-42). Route: GET /start.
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
