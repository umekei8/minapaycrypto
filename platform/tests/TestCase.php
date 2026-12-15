<?php

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    /** Symfony's test requests say "Accept-Language: en-us" by default; a Japanese browser is the usual case. */
    protected $serverVariables = ['HTTP_ACCEPT_LANGUAGE' => 'ja'];

    protected function setUp(): void
    {
        parent::setUp();
        // The draft terms that migrations insert take effect at the moment the migrations ran.
        // Tests travel to fixed dates (e.g. 2026-12-10 12:00), so date them before any of those.
        if (in_array(RefreshDatabase::class, class_uses_recursive($this), true)) {
            DB::table('terms_versions')->update(['effective_at' => '2026-12-01 00:00:00']);
        }
    }
}
