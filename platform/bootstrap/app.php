<?php

use App\Http\Middleware\AdminViewReadOnly;
use App\Http\Middleware\AuthenticateApiKey;
use App\Http\Middleware\AuthenticateTerminal;
use App\Http\Middleware\CheckMaintenance;
use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\EnsureAdminRole;
use App\Http\Middleware\FormRequests;
use App\Models\MailLog;
use App\Services\Payments\PaymentException;
use App\Support\Portal;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: '',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Send a guest to the login page of the portal they tried to open.
        $middleware->redirectGuestsTo(fn (Request $request) => (Portal::tryFromRequest($request) ?? Portal::Merchant)->route('login'));
        $middleware->alias(['account.active' => EnsureAccountActive::class, 'admin.role' => EnsureAdminRole::class,
            'terminal' => AuthenticateTerminal::class, 'api.key' => AuthenticateApiKey::class]);
        // Customer pages can run inside the merchant's site (HTMLタグ決済 modal, an iframe), where the
        // browser sends no session cookie. These POSTs need no login and act only on random ids.
        $middleware->appendToGroup('web', CheckMaintenance::class);
        $middleware->appendToGroup('web', AdminViewReadOnly::class);
        $middleware->appendToGroup('web', FormRequests::class);   // inside the session, so it can take flashed errors back
        $middleware->appendToGroup('api', CheckMaintenance::class);
        $middleware->validateCsrfTokens(except: ['b/*', 'pay/*/currency', 'pay/*/cancel', 'pay/*/receipt', 'pay/*/test/*']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $isApi = fn (Request $request) => $request->is('api/*', 'terminal/*', 'v1/*') || $request->expectsJson();
        $exceptions->shouldRenderJsonWhen($isApi);
        // A mail the server refused (also when the caller catches and reports it): note it in the send history.
        $exceptions->report(fn (TransportExceptionInterface $e) => MailLog::failed($e));
        // API errors: {"error": {"code", "message"}} with a Japanese message for the screen.
        $exceptions->render(fn (PaymentException $e, Request $request) => $isApi($request)
            ? response()->json(['error' => ['code' => $e->errorCode, 'message' => $e->getMessage()]], $e->status) : null);
        $exceptions->render(fn (ModelNotFoundException|NotFoundHttpException $e, Request $request) => $request->is('api/*', 'terminal/*', 'v1/*')
            ? response()->json(['error' => ['code' => 'not_found', 'message' => '見つかりません。']], 404) : null);
    })->create();
