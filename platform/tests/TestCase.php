<?php

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    /** Symfony's test requests say "Accept-Language: en-us" by default; a Japanese browser is the usual case. */
    protected $serverVariables = ['HTTP_ACCEPT_LANGUAGE' => 'ja'];

    protected function setUp(): void
    {
        parent::setUp();
        // Tests never reach the network: a request no test faked fails like an unreachable host.
        Http::preventStrayRequests();
        // The draft terms that migrations insert take effect at the moment the migrations ran.
        // Tests travel to fixed dates (e.g. 2026-12-10 12:00), so date them before any of those.
        if (in_array(RefreshDatabase::class, class_uses_recursive($this), true)) {
            DB::table('terms_versions')->update(['effective_at' => '2026-12-01 00:00:00']);
        }
    }
}
