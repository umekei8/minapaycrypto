<?php

use App\Http\Controllers\Public\ApiDocsController;
use App\Models\AppRelease;
use App\Models\Currency;
use App\Models\LoginChallenge;
use App\Models\MailLog;
use App\Models\Merchant;
use App\Models\Payment;
use App\Models\RateSnapshot;
use App\Models\TerminalActivationKey;
use App\Models\TrustedBrowser;
use App\Models\WebhookEvent;
use App\Services\Agents\JoinFeeDunning;
use App\Services\Billing\Dunning;
use App\Services\Billing\Nonpayment;
use App\Services\Billing\FeeBilling;
use App\Services\Billing\OrderDunning;
use App\Services\Locations\Geocoder;
use App\Services\Merchants\InitialFeeDunning;
use App\Services\Payments\Alerts;
use App\Services\Payments\PaymentMonitor;
use App\Services\Payments\RefundVerifier;
use App\Services\Payments\UnmatchedScanner;
use App\Services\Rates\RateService;
use App\Services\Terminals\AppReleases;
use App\Services\Webhooks\Deliverer;
use App\Support\Chains;
use App\Support\PaymentView;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Validation\ValidationException;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Heartbeat: proves the every-minute cron (schedule:run) is set up; read by mp:cron-check at deploy.
Schedule::call(fn () => Cache::forever('mp:scheduler-heartbeat', now()->timestamp))->everyMinute()->name('heartbeat');
Artisan::command('mp:cron-check', function () {
    $at = Cache::get('mp:scheduler-heartbeat');
    if (! $at) {
        $this->line('  scheduler: no run recorded yet (cron not set, or set less than a minute ago)');
    } else {
        $min = intdiv(now()->timestamp - (int) $at, 60);
        $this->line('  scheduler: last run '.$min.' min ago'.($min > 5 ? ' (STOPPED? check the Xserver cron)' : ' (ok)'));
    }
})->purpose('Show when the scheduler last ran');

// Housekeeping for the login flow: used/expired e-mail codes and expired trusted browsers.
Schedule::call(function () {
    LoginChallenge::where('expires_at', '<', now()->subDay())->delete();
    TrustedBrowser::where('expires_at', '<', now())->delete();
})->daily()->name('auth-housekeeping')->withoutOverlapping();

// Exchange rates from the public sources (config/rates.php); old snapshots are pruned daily.
Artisan::command('mp:rates', function (RateService $rates, Alerts $alerts) {
    $this->info($rates->refresh().' rates stored.');
    $rates->checkSpreads($alerts);
})->purpose('Fetch exchange rates now');
Schedule::call(fn (Geocoder $g) => $g->fillMissing())->everyTenMinutes()->name('geocode-merchants')->withoutOverlapping();
Schedule::command('mp:rates')->everyMinute()->name('rates')->withoutOverlapping();
Schedule::call(fn () => RateSnapshot::where('fetched_at', '<', now()->subDays(7))->delete())
    ->daily()->name('rates-housekeeping');

// Payments whose currency was never chosen have no address yet, so they simply expire.
// (Payments waiting for money are expired by the chain monitor, which checks the chain first.)
Schedule::call(function () {
    Payment::anyMode()->where('status', 'requires_currency')->where('expires_at', '<', now())->get()
        ->each(fn (Payment $p) => $p->moveTo('expired', 'cron'));
})->everyMinute()->name('payments-expire-unselected')->withoutOverlapping();

// Mail send history is kept KEEP_DAYS.
Schedule::call(fn () => MailLog::where('created_at', '<', now()->subDays(MailLog::KEEP_DAYS))->delete())
    ->dailyAt('04:10')->name('mail-logs-prune');

// Deploy check: which sources answered (no amounts printed).
Artisan::command('mp:rates-check', function (RateService $rates) {
    $rates->refresh();
    foreach (PaymentView::coins() as $c) {
        $r = $rates->current($c);
        $this->line(sprintf('  %-5s %s', $c, $r ? implode(', ', $r['sources']) : 'NO RATE'));
    }
})->purpose('Fetch rates once and list the sources that answered');

// Chain monitor (slow path). While a customer or terminal waits, the status endpoint checks
// the same payment every few seconds (fast path); this keeps going after they leave.
Schedule::call(function (PaymentMonitor $monitor) {
    Payment::anyMode()->whereIn('status', PaymentMonitor::MONITORED)->orderBy('last_checked_at')->limit(200)->get()
        ->each(fn (Payment $p) => $monitor->check($p, 'cron', config('chains.cron_interval')));
})->everyMinute()->name('payments-monitor')->withoutOverlapping();

// Webhooks: deliveries whose (re)try time has come. Events are kept 30 days (deliveries go with them).
Schedule::call(fn (Deliverer $deliverer) => $deliverer->runDue())->everyMinute()->name('webhooks-deliver')->withoutOverlapping();
Schedule::call(fn () => WebhookEvent::where('created_at', '<', now()->subDays(WebhookEvent::KEEP_DAYS))->delete())
    ->daily()->name('webhooks-housekeeping');

// Refund records: TxHashes waiting for their chain check (results go out as refund.verified / refund.verification_failed).
Schedule::call(fn (RefundVerifier $verifier) => $verifier->runDue())->everyMinute()->name('refunds-verify')->withoutOverlapping();

// Expired payments: a late transfer is recorded and alerted (the payment stays expired).
Schedule::call(function (PaymentMonitor $monitor) {
    Payment::where('status', 'expired')->where('late_check_until', '>', now())->orderBy('last_checked_at')->limit(200)->get()
        ->each(function (Payment $p) use ($monitor) {
            $p->forceFill(['last_checked_at' => now()])->save();
            $monitor->checkLate($p);
        });
})->everyFiveMinutes()->name('payments-late-watch')->withoutOverlapping();

// Money that no payment claimed (wrong amount, missing tag / reference …) is recorded so it is never unseen.
Schedule::call(fn (UnmatchedScanner $scanner) => $scanner->run())->everyFiveMinutes()->name('payments-unmatched-scan')->withoutOverlapping();

// Approval delay: detected for longer than the currency's alert time.
Schedule::call(fn (Alerts $alerts) => $alerts->scanDelays())->everyFiveMinutes()->name('payments-delay-alerts')->withoutOverlapping();

// Month-end rates for the platform-fee invoices: fetched at 23:59 on the last day of the
// month as a draft; an operator confirms them in the admin portal, which issues the invoices.
Schedule::call(fn (FeeBilling $billing) => $billing->prepare(now()->format('Y-m')))
    ->lastDayOfMonth('23:59')->name('month-end-rates')->withoutOverlapping();
// Payment reminders for unpaid fee invoices (7 days before / day after / +7 days), once a day in the morning.
Schedule::call(fn (Dunning $dunning) => $dunning->run())->dailyAt('10:17')->name('fee-invoice-reminders')->withoutOverlapping();
// Unpaid fee invoices: agent notice, suspension at due + 2 months, termination at due + 3 months (after the reminders).
Schedule::call(fn (Nonpayment $nonpayment) => $nonpayment->run())->dailyAt('10:20')->name('fee-nonpayment')->withoutOverlapping();
Schedule::call(fn (JoinFeeDunning $dunning) => $dunning->run())->dailyAt('10:23')->name('join-fee-reminders')->withoutOverlapping();
Schedule::call(fn (InitialFeeDunning $dunning) => $dunning->run())->dailyAt('10:26')->name('online-initial-fee-reminders')->withoutOverlapping();
// Payment reminders for unpaid terminal and business card orders (never cancels them).
Schedule::call(fn (OrderDunning $dunning) => $dunning->run())->dailyAt('10:29')->name('order-reminders')->withoutOverlapping();

// Deploy check: can this server reach each chain data source? (no addresses or keys printed)
Artisan::command('mp:chains-check', function () {
    $t = config('chains.timeout');
    $this->line('  network  '.config('chains.network'));
    $probe = function (string $name, callable $fn) {
        try {
            $this->line(sprintf('  %-8s %s', $name, $fn() ? 'ok' : 'unexpected answer'));
        } catch (Throwable $e) {
            $this->line(sprintf('  %-8s failed (%s)', $name, class_basename($e)));
        }
    };
    $probe('BTC', fn () => is_numeric(Http::timeout($t)->get(rtrim(config('chains.bitcoin.base_url'), '/').'/blocks/tip/height')->throw()->body()));
    foreach (config('chains.xrpl.urls') as $i => $url) {
        $probe('XRP #'.($i + 1), fn () => Http::timeout($t)->post($url, ['method' => 'server_info', 'params' => [new stdClass]])->throw()->json('result.status') === 'success');
    }
    $probe('SOL', fn () => is_int(Http::timeout($t)->post(config('chains.solana.url'), ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'getSlot'])->throw()->json('result')));
    if (config('chains.ethereum.url')) {
        $probe('ETH/JPYC', fn () => is_string(Http::timeout($t)->post(config('chains.ethereum.url'), ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'eth_blockNumber', 'params' => []])->throw()->json('result')));
        // The token QR codes assume the decimals in Chains::TOKENS: confirm them on chain (decimals()).
        foreach (array_intersect(array_keys(Chains::TOKENS), PaymentView::coins()) as $token) {
            $contract = Chains::contract($token);
            if (! $contract) {
                $this->line("  {$token} not monitored on this network (no test token contract set)");

                continue;
            }
            $dec = hexdec(substr((string) Http::timeout($t)->post(config('chains.ethereum.url'), ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'eth_call',
                'params' => [['to' => $contract, 'data' => '0x313ce567'], 'latest']])->json('result'), 2));
            $want = Chains::TOKENS[$token];
            $this->line("  {$token} decimals on chain: {$dec}".($dec === $want ? ' (as expected)' : " (UNEXPECTED, {$want} expected: QR amounts would be wrong)"));
        }
    } else {
        $this->line('  ETH/JPYC not monitored yet (ALCHEMY_API_KEY not set)');
    }
})->purpose('Check that the chain data sources answer');

// Activation key for a terminal (until the merchant portal screen exists). Shown once.
Artisan::command('mp:terminal-key {merchant_code}', function (string $merchant_code) {
    $merchant = Merchant::where('code', strtoupper($merchant_code))->first();
    if (! $merchant) {
        $this->error('Merchant not found.');

        return 1;
    }
    $this->info(TerminalActivationKey::issue($merchant).'  (valid '.TerminalActivationKey::VALID_HOURS.' h, one use)');
})->purpose('Issue a terminal activation key for a merchant');

// CI (android workflow) copies each signed APK to the server and registers it here. With --publish it
// goes out at once (terminals install it at their next idle check); without, it waits as pending for
// 公開 in 端末アプリ配信. A version already registered is skipped; an older one is refused.
Artisan::command('mp:app-release-import {path} {--notes=} {--publish}', function (AppReleases $releases) {
    $path = (string) $this->argument('path');
    if (! is_file($path)) {
        $this->error('No such file.');

        return 1;
    }
    preg_match(AppReleases::NAME, basename($path), $m);
    if (isset($m[2]) && AppRelease::where('version_code', (int) $m[2])->exists()) {
        $this->line("Version code {$m[2]} is already registered: skipped.");

        return 0;
    }
    $publish = (bool) $this->option('publish');
    try {
        $r = $releases->register($path, basename($path), null, null, $this->option('notes') ?: null, null, $publish ? 'active' : 'pending');
    } catch (ValidationException $e) {
        $this->error(collect($e->errors())->flatten()->implode(' '));

        return 1;
    }
    $this->info($publish ? "Published {$r->version_name} ({$r->version_code}): terminals update at their next check."
        : "Registered {$r->version_name} ({$r->version_code}) as pending: publish it in 端末アプリ配信.");

    return 0;
})->purpose('Register a signed terminal APK built by CI (published at once with --publish)');

// Renders the public pages through the HTTP kernel and prints each status. A failure shows only the
// exception class and the first app frame (never the message: deploy logs are public).
Artisan::command('mp:page-check', function () {
    $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost';
    $paths = array_map(fn ($p) => '/docs/api/'.$p, array_keys(ApiDocsController::PAGES));
    $bad = 0;
    foreach ($paths as $path) {
        $response = app(Kernel::class)->handle(Request::create($path, 'GET', [], [], [], ['HTTP_HOST' => $host, 'HTTPS' => 'on']));
        $line = $path.' '.$response->getStatusCode();
        if ($response->getStatusCode() >= 500 && ($e = $response->exception ?? null)) {
            $frame = collect($e->getTrace())->first(fn ($f) => str_contains($f['file'] ?? '', base_path('app')) || str_contains($f['file'] ?? '', 'storage/framework/views'));
            $line .= ' '.get_class($e).' at '.str_replace(base_path().'/', '', $e->getFile()).':'.$e->getLine()
                .($frame ? ' (from '.str_replace(base_path().'/', '', $frame['file']).':'.$frame['line'].')' : '');
            for ($p = $e->getPrevious(); $p; $p = $p->getPrevious()) {
                $line .= ' <- '.get_class($p).' at '.str_replace(base_path().'/', '', $p->getFile()).':'.$p->getLine();
            }
            $bad++;
        }
        $this->line($line);
    }

    return $bad ? 1 : 0;
})->purpose('Render the public docs pages and report failures without messages');
