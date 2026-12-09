<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Forms sent by mp.js in the background (header X-MP-Form) get JSON instead of a redirect, so
 * the page stays as it is: entered values, chosen files and the scroll position are kept.
 *  - errors flashed for the next page (validation, withErrors) -> 422 {message, errors}
 *  - any other redirect -> 200 {redirect} (flashed messages stay for that page)
 *  - an HTTP error (403, 404, 419, 429 …) -> {message}
 * Other responses (a page rendered directly) pass through unchanged.
 */
class FormRequests
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (! $request->headers->has('X-MP-Form') || $request->isMethod('GET')) {
            return $response;
        }
        if ($response instanceof RedirectResponse) {
            $bag = $request->hasSession() ? $request->session()->get('errors') : null;
            if ($bag instanceof ViewErrorBag && $bag->any()) {
                $request->session()->forget(['errors', '_old_input']);
                $errors = [];
                foreach ($bag->getBags() as $b) {
                    $errors = array_merge_recursive($errors, $b->getMessages());
                }

                return new JsonResponse(['message' => '入力内容を確認してください。', 'errors' => $errors], 422);
            }

            return new JsonResponse(['redirect' => $response->getTargetUrl()]);
        }
        $status = $response->getStatusCode();
        if ($status >= 400 && ! $response instanceof JsonResponse) {
            $e = $response->exception ?? null;
            $message = match (true) {
                $status === 419 => '画面を開いてから時間が経ったため、送信できませんでした。ページを再読み込みしてから、もう一度送信してください。',
                $status === 429 => '短時間に操作が続いたため、受け付けを一時停止しています。少し待ってから、もう一度送信してください。',
                $e instanceof HttpExceptionInterface && $e->getMessage() !== '' => $e->getMessage(),
                $status === 403 => 'この操作を行う権限がありません。',
                $status === 404 => '対象が見つかりません。削除されたか、URL が変わった可能性があります。',
                $status === 413 => 'ファイルが大きすぎます。小さいファイルにしてください。',
                default => "エラーが発生しました（{$status}）。時間をおいて、もう一度お試しください。",
            };

            return new JsonResponse(['message' => $message], $status);
        }

        return $response;
    }
}
