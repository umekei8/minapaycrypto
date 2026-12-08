<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\TermsVersion;
use App\Support\Portal;
use Illuminate\View\View;

/** Public page of the terms in force (加盟店規約・代理店規約・決済サービス利用規約). */
class TermsPageController extends Controller
{
    public function show(string $kind): View
    {
        return view('public.terms', [
            'portal' => $kind === 'agent' ? Portal::Agent : Portal::Merchant,
            'label' => TermsVersion::KINDS[$kind], 'terms' => TermsVersion::current($kind), 'public' => $kind === 'user',
        ]);
    }
}
