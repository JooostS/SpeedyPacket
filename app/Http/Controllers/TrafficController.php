<?php

namespace App\Http\Controllers;

use App\Models\TrafficReport;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Verkeersinfo voor de koerier: de meldingen in zijn eigen provincie (S-17).
 */
class TrafficController extends Controller
{
    /**
     * De actieve verkeersmeldingen in de provincie van de koerier, de ernstigste eerst.
     * Zo werkt het: TrafficReport::currentFor kiest en sorteert de meldingen; de data komt van het commando
     * traffic:import (TrafficImportService).
     * Gebruikt door: route GET /koerier/verkeer (traffic), view courier/traffic.
     */
    public function index(Request $request): View
    {
        $province = $request->user()->province;

        return view('courier.traffic', [
            'province' => $province,
            'reports' => $province ? TrafficReport::currentFor($province) : collect(),
            'updatedAt' => TrafficReport::max('updated_at'),
        ]);
    }
}
