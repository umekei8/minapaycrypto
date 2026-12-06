<?php

namespace App\Http\Controllers;

use App\Support\Portal;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Placeholder dashboards until the payment core is built. */
class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $portal = Portal::fromRequest($request);

        return view('dashboard', ['portal' => $portal, 'user' => $request->user($portal->guard())]);
    }
}
