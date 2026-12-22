<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Mail\InquiryMail;
use App\Mail\InquiryReceivedMail;
use App\Models\Inquiry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Throwable;

/**
 * The contact forms of the corporate site (www.minapay-crypto.com, a static site) post here.
 * The site's script sends the form with fetch and reads JSON; without script the browser posts the
 * form and is sent back to the page with ?inquiry=sent|error. The inquiry is stored first, so it is
 * kept even when the mail to support fails.
 */
class InquiryController extends Controller
{
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $origin = $this->allowedOrigin($request);

        // A filled honeypot field means a bot: answer as if accepted, store nothing.
        if (trim((string) $request->input('website')) !== '') {
            return $this->answer($request, $origin, true);
        }

        $v = Validator::make($request->all(), [
            'kind' => ['required', 'in:'.implode(',', array_keys(Inquiry::KINDS))],
            'company' => ['nullable', 'string', 'max:191'],
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email:rfc', 'max:254'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-() ]*$/'],
            'message' => ['required', 'string', 'max:4000'],
            'locale' => ['nullable', 'in:'.implode(',', array_keys(Inquiry::LOCALES))],
            'page' => ['nullable', 'string', 'max:191'],
        ]);
        if ($v->fails()) {
            return $this->answer($request, $origin, false, array_keys($v->errors()->messages()));
        }
        $data = $v->validated();

        $inquiry = Inquiry::create([
            'kind' => $data['kind'], 'company' => self::clean($data['company'] ?? null), 'name' => self::clean($data['name']),
            'email' => trim($data['email']), 'phone' => self::clean($data['phone'] ?? null), 'message' => trim(str_replace("\r\n", "\n", $data['message'])),
            'locale' => $data['locale'] ?? 'ja', 'page' => self::clean($data['page'] ?? null), 'ip' => $request->ip(), 'created_at' => now(),
        ]);
        try {
            Mail::to(config('operator.support_email'))->send(new InquiryMail($inquiry));
            $inquiry->update(['mailed_at' => now()]);
        } catch (Throwable $e) {
            report($e);   // stored: the operator still sees it in the admin portal
        }
        try {
            Mail::to($inquiry->email, $inquiry->name)->locale(InquiryReceivedMail::localeFor($inquiry))->send(new InquiryReceivedMail($inquiry));
        } catch (Throwable $e) {
            report($e);
        }

        return $this->answer($request, $origin, true);
    }

    private static function clean(?string $s): ?string
    {
        $s = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) $s));

        return $s === '' ? null : $s;
    }

    /** The site origin the request came from, if it is one of ours. */
    private function allowedOrigin(Request $request): ?string
    {
        $origins = (array) config('portals.site_origins');
        $origin = (string) $request->headers->get('Origin');
        if ($origin !== '' && in_array($origin, $origins, true)) {
            return $origin;
        }
        $referer = (string) $request->headers->get('Referer');
        foreach ($origins as $o) {
            if ($referer === $o || str_starts_with($referer, $o.'/')) {
                return $o;
            }
        }

        return null;
    }

    private function answer(Request $request, ?string $origin, bool $ok, array $fields = []): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            $res = response()->json($ok ? ['ok' => true] : ['ok' => false, 'fields' => $fields], $ok ? 200 : 422);

            return $origin ? $res->header('Access-Control-Allow-Origin', $origin)->header('Vary', 'Origin') : $res;
        }
        // Without script: back to the page on our site (never to another host).
        $page = (string) $request->input('page');
        $path = preg_match('#^/[A-Za-z0-9/_.-]*$#', $page) && ! str_contains($page, '//') ? $page : '/';
        $base = $origin ?? ((array) config('portals.site_origins'))[0] ?? url('/');

        return redirect()->away($base.$path.'?inquiry='.($ok ? 'sent' : 'error').'#contact');
    }
}
