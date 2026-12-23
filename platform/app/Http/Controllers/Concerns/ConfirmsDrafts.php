<?php

namespace App\Http\Controllers\Concerns;

use App\Support\Portal;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Form → confirm → order as POST → redirect → GET: the validated input waits in the session as a draft,
 * the confirm page is a plain GET (reload and Back work), the form is filled again from the draft (修正),
 * and the final POST carries only the draft's token, so a double submit places the order once.
 */
trait ConfirmsDrafts
{
    /** Minutes a draft stays usable on the confirm page. */
    protected const DRAFT_MINUTES = 60;

    protected const DRAFT_EXPIRED = 'ご入力から時間が経ったため、確認画面の有効期限が切れました。お手数ですが、もう一度ご入力ください。';

    protected function putDraft(Request $request, string $key, array $data): void
    {
        $request->session()->put('drafts.'.$key, ['token' => Str::random(40), 'data' => $data, 'at' => now()->timestamp]);
    }

    /** The draft ['token' => .., 'data' => ..], or null when there is none or it expired. */
    protected function draft(Request $request, string $key): ?array
    {
        $d = $request->session()->get('drafts.'.$key);
        if (! is_array($d) || ! isset($d['token'], $d['data']) || (int) ($d['at'] ?? 0) < now()->subMinutes(self::DRAFT_MINUTES)->timestamp) {
            return null;
        }

        return $d;
    }

    protected function forgetDraft(Request $request, string $key): void
    {
        $request->session()->forget('drafts.'.$key);
    }

    /**
     * Fill the form from the draft while it is shown again (修正, Back): the draft's values act as old input
     * for this request only, unless a failed validation already brought its own.
     */
    protected function refillFromDraft(Request $request, string $key): void
    {
        $session = $request->session();
        if (! $session->hasOldInput() && ($d = $this->draft($request, $key))) {
            $session->now('_old_input', $d['data']);
        }
    }

    /** What an earlier submit of this token placed (the order's route key), if any. */
    protected function placedFor(Request $request, string $key, string $token): ?string
    {
        return $token === '' ? null : Cache::get($this->draftCacheKey($request, $key, $token));
    }

    /**
     * Runs $place (returning the order's route key) once per token: a second submit that arrives while the
     * first is running waits for it and gets the same order back.
     */
    protected function placeOnce(Request $request, string $key, string $token, Closure $place): string
    {
        $cacheKey = $this->draftCacheKey($request, $key, $token);

        return Cache::lock($cacheKey.':lock', 30)->block(20, function () use ($cacheKey, $place) {
            if ($done = Cache::get($cacheKey)) {
                return $done;
            }
            $done = (string) $place();
            Cache::put($cacheKey, $done, now()->addDay());

            return $done;
        });
    }

    private function draftCacheKey(Request $request, string $key, string $token): string
    {
        // The token is random and was handed out to this user only; the user is part of the key all the same.
        return 'draft-placed:'.$key.':'.$request->user(Portal::fromRequest($request)->guard())?->getAuthIdentifier().':'.hash('sha256', $token);
    }
}
