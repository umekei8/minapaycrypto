<?php

namespace App\Http\Controllers\Merchant;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Public\MerchantApplicationController;
use App\Models\AuditLog;
use App\Models\Merchant;
use App\Models\MerchantChangeRequest as Change;
use App\Models\Terminal;
use App\Support\BankAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * 加盟店情報: the registered details (read-only) and change requests. Changes are applied
 * only after an operator approves them; payments keep working meanwhile. One open request at a time.
 */
class ProfileController extends Controller
{
    public function show(Request $request): View
    {
        $merchant = $request->user('merchant')->merchant;

        return view('merchant.profile.show', [
            'm' => $merchant->load('agent'),
            'pending' => Change::where('merchant_id', $merchant->id)->where('status', 'pending')->first(),
            'history' => Change::where('merchant_id', $merchant->id)->orderByDesc('id')->limit(30)->get(),
            'isOwner' => $request->user('merchant')->role === 'owner',
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $this->ownerOnly($request);
        $merchant = $request->user('merchant')->merchant;
        if ($this->hasPending($merchant->id)) {
            return redirect()->route('merchant.profile')->withErrors(['change' => '申請中の変更があります。運営の確認が終わるか、申請を取り消してから申請してください。']);
        }

        // Terminals in use: what changing to オンラインのみ means for them is shown before the request is sent.
        return view('merchant.profile.form', ['m' => $merchant,
            'activeTerminals' => Terminal::where('merchant_id', $merchant->id)->where('status', 'active')->count()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->ownerOnly($request);
        $user = $request->user('merchant');
        $merchant = $user->merchant;
        abort_if($this->hasPending($merchant->id), 409);
        $data = $request->validate([
            'store_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:32', 'regex:/^[0-9+\-() ]{8,}$/'],
            'postal_code' => ['nullable', 'regex:/^\d{3}-?\d{4}$/'],
            'address' => ['required', 'string', 'max:255'],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'company' => ['required', 'string', 'max:255'],
            'representative' => ['required', 'string', 'max:100'],
            'usage' => ['required', Rule::in(array_keys(Merchant::USAGES))],
            'industry' => ['required', Rule::in(array_keys(Merchant::INDUSTRIES))],
            'reason' => ['nullable', 'string', 'max:500'],
            'document' => ['nullable', ...MerchantApplicationController::FILE_RULE],
            'change_bank' => ['nullable', 'boolean'],
            ...($request->boolean('change_bank') ? ['bank_name' => ['required', 'string', 'max:50']] + BankAccount::rules() : []),
        ], ['phone.regex' => '電話番号は数字とハイフンで入力してください。', 'postal_code.regex' => '郵便番号は 123-4567 の形式で入力してください。'],
            Change::FIELDS + BankAccount::LABELS + ['reason' => '変更の理由', 'document' => '確認書類']);
        $data['email'] = mb_strtolower(trim($data['email']));
        $data['postal_code'] = isset($data['postal_code']) ? preg_replace('/^(\d{3})-?(\d{4})$/', '$1-$2', $data['postal_code']) : null;

        $changes = [];
        foreach (array_diff(array_keys(Change::FIELDS), ['bank_account']) as $f) {
            $new = blank($data[$f] ?? null) ? null : trim((string) $data[$f]);
            if ($new !== $merchant->{$f}) {
                $changes[$f] = [$merchant->{$f}, $new];
            }
        }
        // The account itself is stored encrypted; the request's fields keep masked values for display and mails.
        $bank = $request->boolean('change_bank') ? BankAccount::fromInput($data) : null;
        if ($bank && $bank != $merchant->bank_account) {
            $changes['bank_account'] = [BankAccount::masked($merchant->bank_account), BankAccount::masked($bank)];
        }
        if (! $changes) {
            return back()->withInput()->withErrors(['change' => '変更された項目がありません。']);
        }
        if (array_intersect(array_keys($changes), Change::NEEDS_DOCUMENT) && ! $request->hasFile('document')) {
            return back()->withInput()->withErrors(['document' => '会社名・屋号・代表者・振込先口座を変更するときは、確認書類（登記事項証明書・本人確認書類・通帳の写しなど）を添付してください。']);
        }
        $file = $request->file('document');
        $change = Change::create([
            'merchant_id' => $merchant->id, 'requested_by' => $user->id, 'fields' => $changes, 'bank_account' => isset($changes['bank_account']) ? $bank : null, 'reason' => $data['reason'] ?? null,
            'document_path' => $file?->store("change-requests/{$merchant->code}", 'local'),
            'document_name' => $file ? mb_substr($file->getClientOriginalName(), 0, 200) : null,
            'document_mime' => $file ? ($file->getMimeType() ?? 'application/octet-stream') : null,
        ]);
        AuditLog::record('merchant.change_requested', $user, $merchant, null, ['request' => $change->id, 'fields' => array_keys($changes)]);

        return redirect()->route('merchant.profile')->with('status', '変更を申請しました。運営の確認後に反映し、メールでお知らせします。');
    }

    /**
     * 地図への掲載: what a future public map may show, and a corrected pin. Public details only, so it is
     * saved at once (audit-logged) instead of going through a change request.
     */
    public function map(Request $request): RedirectResponse
    {
        $this->ownerOnly($request);
        $user = $request->user('merchant');
        $merchant = $user->merchant;
        // "35.6812, 139.7671" copied from a map app into the latitude field fills both fields.
        if ($request->filled('latitude') && ! $request->filled('longitude')
            && preg_match('/^\s*(-?\d+(?:\.\d+)?)\s*[,、，]\s*(-?\d+(?:\.\d+)?)\s*$/u', (string) $request->input('latitude'), $m)) {
            $request->merge(['latitude' => $m[1], 'longitude' => $m[2]]);
        }
        $data = $request->validate([
            'map_listed' => ['nullable', 'boolean'],
            'map_description' => ['nullable', 'string', 'max:200'],
            'map_hours' => ['nullable', 'string', 'max:100'],
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:20,46'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:122,154'],
        ], ['latitude.between' => '日本国内の緯度（20〜46）を入力してください。', 'longitude.between' => '日本国内の経度（122〜154）を入力してください。'],
            ['map_description' => '紹介文', 'map_hours' => '営業時間', 'latitude' => '緯度', 'longitude' => '経度']);
        $before = $merchant->only(['map_listed', 'map_description', 'map_hours', 'latitude', 'longitude']);
        $values = ['map_listed' => $request->boolean('map_listed'), 'map_description' => $data['map_description'] ?? null, 'map_hours' => $data['map_hours'] ?? null];
        $lat = $data['latitude'] ?? null;
        if ($lat !== null && ((string) $lat !== (string) $merchant->latitude || (string) $data['longitude'] !== (string) $merchant->longitude)) {
            $values += ['latitude' => $lat, 'longitude' => $data['longitude'], 'location_source' => 'manual', 'location_checked_at' => now()];
        }
        $merchant->update($values);
        AuditLog::record('merchant.map_updated', $user, $merchant, $before, $merchant->only(array_keys($before)));

        return redirect()->route('merchant.profile')->with('status', '地図への掲載設定を保存しました。');
    }

    public function cancel(Request $request, Change $change): RedirectResponse
    {
        $this->ownerOnly($request);
        $user = $request->user('merchant');
        abort_unless((int) $change->merchant_id === (int) $user->merchant_id, 404);
        abort_unless($change->status === 'pending', 409);
        $change->update(['status' => 'canceled', 'decided_at' => now()]);
        if ($change->document_path) {
            Storage::disk('local')->delete($change->document_path);
        }
        AuditLog::record('merchant.change_canceled', $user, $change->merchant, null, ['request' => $change->id]);

        return redirect()->route('merchant.profile')->with('status', '変更申請を取り消しました。');
    }

    private function hasPending(int $merchantId): bool
    {
        return Change::where('merchant_id', $merchantId)->where('status', 'pending')->exists();
    }

    private function ownerOnly(Request $request): void
    {
        abort_unless($request->user('merchant')->role === 'owner', 403, '加盟店情報の変更申請は、オーナー権限のユーザーだけが行えます。');
    }
}
