<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppRelease;
use App\Models\AuditLog;
use App\Models\Terminal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * 端末アプリ配信: the operator uploads an APK built by CI; terminals check for it and update themselves
 * (Android verifies that it is signed with the same key as the installed app). Withdrawing a version
 * stops offering it; terminals never go back to a lower version.
 */
class AppReleaseController extends Controller
{
    /** CI names APKs minapay-terminal-<flavor>-<versionName>-<versionCode>.apk */
    private const NAME = '/-(\d+\.\d+\.\d+(?:-[a-z]+)?)-(\d+)\.apk$/i';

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

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'apk' => ['required', 'file', 'max:204800'],
            'version_name' => ['nullable', 'string', 'max:32', 'regex:/^\d+\.\d+\.\d+(-[a-z]+)?$/'],
            'version_code' => ['nullable', 'integer', 'min:1', 'max:2100000000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [], ['apk' => 'APKファイル', 'version_name' => 'バージョン名', 'version_code' => 'バージョンコード', 'notes' => '変更内容']);
        $file = $request->file('apk');
        if (strtolower($file->getClientOriginalExtension()) !== 'apk' || ! $this->isZip($file->getRealPath())) {
            throw ValidationException::withMessages(['apk' => 'APKファイル（.apk）を選んでください。']);
        }
        preg_match(self::NAME, $file->getClientOriginalName(), $m);
        $name = $data['version_name'] ?? ($m[1] ?? null);
        $code = isset($data['version_code']) ? (int) $data['version_code'] : (isset($m[2]) ? (int) $m[2] : null);
        if (! $name || ! $code) {
            throw ValidationException::withMessages(['version_code' => 'ファイル名から版を読み取れません。バージョン名とバージョンコードを入力してください。']);
        }
        if (AppRelease::where('version_code', $code)->exists()) {
            throw ValidationException::withMessages(['version_code' => "バージョンコード {$code} はすでに登録されています。"]);
        }
        $max = (int) AppRelease::max('version_code');
        if ($code <= $max) {
            throw ValidationException::withMessages(['version_code' => "バージョンコードは登録済みの最大値（{$max}）より大きくしてください。端末は低い版には戻りません。"]);
        }

        $release = AppRelease::create([
            'version_name' => $name, 'version_code' => $code,
            'path' => $file->storeAs('app-releases', "minapay-terminal-{$code}.apk", 'local'),
            'size' => $file->getSize(), 'sha256' => hash_file('sha256', $file->getRealPath()),
            'notes' => $data['notes'] ?? null, 'uploaded_by' => $request->user('admin')->id,
        ]);
        AuditLog::record('app_release.published', $request->user('admin'), $release, null, $release->only(['version_name', 'version_code', 'sha256']));

        return redirect()->route('admin.app-releases.index')->with('status', "{$name}（{$code}）を配信しました。端末は次の確認（5分以内）で更新を案内します。");
    }

    public function withdraw(Request $request, AppRelease $release): RedirectResponse
    {
        if ($release->status === 'active') {
            $release->update(['status' => 'withdrawn']);
            AuditLog::record('app_release.withdrawn', $request->user('admin'), $release, ['status' => 'active'], ['status' => 'withdrawn']);
        }

        return redirect()->route('admin.app-releases.index')->with('status', "{$release->version_name} の配信を停止しました。すでに更新した端末はそのままです。");
    }

    public function download(AppRelease $release)
    {
        return Storage::disk('local')->download($release->path, "minapay-terminal-{$release->version_name}-{$release->version_code}.apk",
            ['Content-Type' => 'application/vnd.android.package-archive']);
    }

    /** An APK is a ZIP archive. */
    private function isZip(string $path): bool
    {
        $h = fopen($path, 'rb');
        $sig = $h ? fread($h, 4) : '';
        if ($h) {
            fclose($h);
        }

        return $sig === "PK\x03\x04";
    }
}
