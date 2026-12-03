<?php

namespace App\Http\Controllers;

use App\Models\TrafficReport;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Verkeersinfo voor de koerier.
 */
class TrafficController extends Controller
{
    /**
     * Actuele meldingen in zijn provincie, ernstigste eerst. Route: GET /koerier/verkeer.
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
