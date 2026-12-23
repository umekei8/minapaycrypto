<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\TestMail;
use App\Models\AuditLog;
use App\Models\MailLog;
use App\Support\Input;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use Throwable;

/** メール送信履歴: what was handed to the mail server and its answer, plus a test send. */
class MailLogController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q'));
        $status = array_key_exists((string) $request->query('status'), MailLog::STATUS) ? $request->query('status') : null;
        $logs = MailLog::query()
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('to', 'like', '%'.addcslashes($q, '%_\\').'%')->orWhere('subject', 'like', '%'.addcslashes($q, '%_\\').'%')))
            ->when($status, fn ($w) => $w->where('status', $status))
            ->orderByDesc('id')->simplePaginate(50)->withQueryString();

        return view('admin.mail-logs.index', ['logs' => $logs, 'q' => $q, 'status' => $status,
            'mailer' => config('mail.default'), 'from' => config('mail.from.address')]);
    }

    public function test(Request $request): RedirectResponse
    {
        $request->merge(['to' => Input::email((string) $request->input('to')) ?: null]);
        $data = $request->validate(['to' => ['required', 'email:rfc', 'max:254']], [], ['to' => '送信先']);
        $admin = $request->user('admin');
        try {
            Mail::to($data['to'])->send(new TestMail($admin->name, now()->format('Y-m-d H:i')));
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->with('error', 'メールサーバーが送信を受け付けませんでした。下の履歴でエラーの内容を確認してください。');
        }
        AuditLog::record('mail.test_sent', $admin);

        return back()->with('status', config('mail.default') === 'smtp'
            ? 'メールサーバーが受け付けました。届かない場合は、迷惑メールのフォルダも確認してください。'
            : 'メール送信が設定されていないため、送信せずにログに書きました（MAIL_MAILER='.config('mail.default').'）。');
    }
}
