<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\TermsVersion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Terms versions (加盟店規約・代理店規約・利用規約). A version in force is never changed:
 * applications record which version was agreed to, so a revision is always a new version.
 * Only versions not yet in force can be edited (super admins).
 */
class TermsController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.terms.index', [
            'versions' => TermsVersion::orderBy('kind')->orderByDesc('effective_at')->orderByDesc('id')->get()->groupBy('kind'),
            'current' => collect(TermsVersion::KINDS)->map(fn ($l, $k) => TermsVersion::current($k)?->id),
            'canEdit' => $request->user('admin')->hasRole('super'),
        ]);
    }

    public function create(Request $request): View
    {
        $kind = array_key_exists((string) $request->query('kind'), TermsVersion::KINDS) ? $request->query('kind') : 'merchant';
        $base = TermsVersion::where('kind', $kind)->orderByDesc('effective_at')->orderByDesc('id')->first();

        return view('admin.terms.form', ['t' => new TermsVersion(['kind' => $kind, 'body' => $base?->body, 'effective_at' => today()->addDay()])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $t = TermsVersion::create($data);
        AuditLog::record('terms.created', $request->user('admin'), $t, null, ['kind' => $t->kind, 'version' => $t->version, 'effective_at' => $t->effective_at->toIso8601String()]);

        return redirect()->route('admin.terms.index')->with('status', TermsVersion::KINDS[$t->kind]." {$t->version} を登録しました。");
    }

    public function show(TermsVersion $terms): View
    {
        return view('admin.terms.show', ['t' => $terms]);
    }

    public function edit(TermsVersion $terms): View
    {
        abort_if($terms->effective_at->isPast(), 409, 'A version in force cannot be changed.');

        return view('admin.terms.form', ['t' => $terms]);
    }

    public function update(Request $request, TermsVersion $terms): RedirectResponse
    {
        abort_if($terms->effective_at->isPast(), 409, 'A version in force cannot be changed.');
        $data = $this->validated($request, $terms);
        $terms->update($data);
        AuditLog::record('terms.updated', $request->user('admin'), $terms, null, ['kind' => $terms->kind, 'version' => $terms->version, 'effective_at' => $terms->effective_at->toIso8601String()]);

        return redirect()->route('admin.terms.index')->with('status', TermsVersion::KINDS[$terms->kind]." {$terms->version} を保存しました。");
    }

    private function validated(Request $request, ?TermsVersion $terms = null): array
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(TermsVersion::KINDS))],
            'version' => ['required', 'string', 'max:16', Rule::unique('terms_versions')->where('kind', $request->input('kind'))->ignore($terms?->id)],
            'body' => ['required', 'string', 'max:200000'],
            'effective_at' => ['required', 'date', 'after_or_equal:today'],
        ], ['version.unique' => 'この版はすでに登録されています。'], ['kind' => '種類', 'version' => '版', 'body' => '本文', 'effective_at' => '施行日']);
        $data['body'] = str_replace("\r\n", "\n", $data['body']);
        // Effective from the start of the day; "today" means immediately.
        $at = Carbon::parse($data['effective_at'])->startOfDay();
        $data['effective_at'] = $at->isToday() ? now() : $at;

        return $data;
    }
}
