<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Merchant;
use App\Models\RegistrationDocument;
use App\Support\IdentityDocuments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Identity / registry documents kept on a merchant or agent (proxy registration, or added later).
 * Viewing is limited to super / admin / reviewer and every view is logged.
 */
class RegistrationDocumentController extends Controller
{
    public function show(RegistrationDocument $document): StreamedResponse
    {
        abort_unless(Storage::disk('local')->exists($document->path), 404);
        $owner = $document->merchant_id ? Merchant::findOrFail($document->merchant_id) : Agent::findOrFail($document->agent_id);
        AuditLog::record('document.viewed', request()->user('admin'), $owner, null, ['document' => $document->kind]);
        $inline = $document->mime === 'application/pdf' || str_starts_with($document->mime, 'image/');

        return Storage::disk('local')->response($document->path, $document->original_name,
            ['Content-Type' => $document->mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'], $inline ? 'inline' : 'attachment');
    }

    public function storeForMerchant(Request $request, Merchant $merchant): RedirectResponse
    {
        return $this->store($request, $merchant, route('admin.merchants.show', $merchant));
    }

    public function storeForAgent(Request $request, Agent $agent): RedirectResponse
    {
        return $this->store($request, $agent, route('admin.agents.show', $agent));
    }

    /** One more document (e.g. for an account registered before documents were collected, or a renewed ID). */
    private function store(Request $request, Merchant|Agent $owner, string $back): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(IdentityDocuments::KINDS))],
            'id_type' => ['nullable', 'required_unless:kind,registration', Rule::in(array_keys(IdentityDocuments::ID_TYPES))],
            'file' => ['required', ...IdentityDocuments::FILE_RULE],
        ], [], ['kind' => '書類', 'file' => 'ファイル'] + IdentityDocuments::LABELS);
        $doc = RegistrationDocument::storeOne($owner, $data['kind'], $request->file('file'),
            $data['kind'] === 'registration' ? null : $data['id_type'], $request->user('admin'));
        AuditLog::record('document.added', $request->user('admin'), $owner, null, ['document' => $doc->kind]);

        return redirect($back)->with('status', $doc->label().' を登録しました。');
    }
}
