<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppRelease;
use App\Models\AuditLog;
use App\Models\Terminal;
use App\Services\Terminals\AppReleases;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * 端末アプリ配信: the operator uploads an APK built by CI; terminals check for it and update themselves
 * (Android verifies that it is signed with the same key as the installed app). Withdrawing a version
 * stops offering it; terminals never go back to a lower version.
 */
class AppReleaseController extends Controller
{
    public function index(Request $request): View
    {
        $versions = Terminal::whereNotNull('app_version')->where('status', 'active')
            ->selectRaw('app_version, count(*) as n')->groupBy('app_version')->orderByDesc('app_version')->pluck('n', 'app_version');

        return view('admin.app-releases.index', [
            'releases' => AppRelease::with('uploader')->orderByDesc('version_code')->get(),
            'latest' => AppRelease::latest(), 'versions' => $versions,
            'canEdit' => $request->user('admin')->hasRole('super', 'admin'),
        ]);
    }

    public function store(Request $request, AppReleases $releases): RedirectResponse
    {
        $data = $request->validate([
            'apk' => ['required', 'file', 'max:204800'],
            'version_name' => ['nullable', 'string', 'max:32', 'regex:/^\d+\.\d+\.\d+(-[a-z]+)?$/'],
            'version_code' => ['nullable', 'integer', 'min:1', 'max:2100000000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [], ['apk' => 'APKファイル', 'version_name' => 'バージョン名', 'version_code' => 'バージョンコード', 'notes' => '変更内容']);
        $file = $request->file('apk');
        $release = $releases->register($file->getRealPath(), $file->getClientOriginalName(), $data['version_name'] ?? null,
            isset($data['version_code']) ? (int) $data['version_code'] : null, $data['notes'] ?? null, $request->user('admin'), 'active');

        return redirect()->route('admin.app-releases.index')->with('status', "{$release->version_name}（{$release->version_code}）を配信しました。端末は次の確認（5分以内）で更新を案内します。");
    }

    /** A version imported by CI goes out only when the operator publishes it. */
    public function publish(Request $request, AppRelease $release): RedirectResponse
    {
        abort_unless($release->status === 'pending', 409);
        if ($release->version_code < (int) AppRelease::where('status', 'active')->max('version_code')) {
            return back()->withErrors(['publish' => 'これより新しい版が配信中です。端末は低い版には戻りません。']);
        }
        $release->update(['status' => 'active', 'uploaded_by' => $release->uploaded_by ?? $request->user('admin')->id]);
        AuditLog::record('app_release.published', $request->user('admin'), $release, ['status' => 'pending'], ['status' => 'active']);

        return redirect()->route('admin.app-releases.index')->with('status', "{$release->version_name}（{$release->version_code}）を配信しました。端末は次の確認（5分以内）で更新を案内します。");
    }

    public function withdraw(Request $request, AppRelease $release): RedirectResponse
    {
        if (in_array($release->status, ['active', 'pending'], true)) {
            $before = $release->status;
            $release->update(['status' => 'withdrawn']);
            AuditLog::record('app_release.withdrawn', $request->user('admin'), $release, ['status' => $before], ['status' => 'withdrawn']);
        }

        return redirect()->route('admin.app-releases.index')->with('status', "{$release->version_name} の配信を停止しました。すでに更新した端末はそのままです。");
    }

    public function download(AppRelease $release)
    {
        return Storage::disk('local')->download($release->path, "minapay-terminal-{$release->version_name}-{$release->version_code}.apk",
            ['Content-Type' => 'application/vnd.android.package-archive']);
    }
}
