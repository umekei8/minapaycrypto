<?php

namespace App\Services\Terminals;

use App\Models\AppRelease;
use App\Models\AuditLog;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Registers terminal-app APKs for 端末アプリ配信: uploaded by the operator (published at once) or
 * imported by CI after a signed build (pending until the operator publishes it).
 */
class AppReleases
{
    /** CI names APKs minapay-terminal-<flavor>-<versionName>-<versionCode>.apk */
    public const NAME = '/-(\d+\.\d+\.\d+(?:-[a-z]+)?)-(\d+)\.apk$/i';

    /** @param 'active'|'pending' $status */
    public function register(string $path, string $fileName, ?string $name, ?int $code, ?string $notes, ?object $by, string $status): AppRelease
    {
        if (strtolower(pathinfo($fileName, PATHINFO_EXTENSION)) !== 'apk' || ! self::isZip($path)) {
            throw ValidationException::withMessages(['apk' => 'APKファイル（.apk）を選んでください。']);
        }
        preg_match(self::NAME, $fileName, $m);
        $name ??= $m[1] ?? null;
        $code ??= isset($m[2]) ? (int) $m[2] : null;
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
        $stored = "app-releases/minapay-terminal-{$code}.apk";
        Storage::disk('local')->put($stored, fopen($path, 'rb'));

        $release = AppRelease::create([
            'version_name' => $name, 'version_code' => $code, 'path' => $stored, 'status' => $status,
            'size' => filesize($path), 'sha256' => hash_file('sha256', $path),
            'notes' => $notes, 'uploaded_by' => $by?->id,
        ]);
        AuditLog::record($status === 'active' ? 'app_release.published' : 'app_release.imported', $by, $release, null,
            $release->only(['version_name', 'version_code', 'sha256']));

        return $release;
    }

    /** An APK is a ZIP archive. */
    public static function isZip(string $path): bool
    {
        $h = @fopen($path, 'rb');
        $sig = $h ? fread($h, 4) : '';
        if ($h) {
            fclose($h);
        }

        return $sig === "PK\x03\x04";
    }
}
