<?php

namespace App\Http\Controllers;

use App\Support\Portal;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Web manual of the current portal (config/manuals.php). */
class ManualController extends Controller
{
    public function __invoke(Request $request): View
    {
        $portal = Portal::fromRequest($request);

        return view('manual', ['portal' => $portal, 'm' => config('manuals.'.$portal->value)]);
    }
}
