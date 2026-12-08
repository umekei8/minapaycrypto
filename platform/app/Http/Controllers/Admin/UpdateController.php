<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Portal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * アップデート (mockup a-update). Updates are not uploaded here: a push to the release branch is
 * tested and deployed by GitHub Actions (deploy/remote-deploy.sh). This page shows what is live,
 * the releases kept on the server and the database migrations applied.
 */
class UpdateController extends Controller
{
    public const REPOSITORY = 'https://github.com/umekei8/minapaycrypto';

    public function index(): View
    {
        $current = realpath(base_path()) ?: base_path();

        return view('admin.updates.index', [
            'portal' => Portal::Admin,
            'current' => self::release(basename($current)) + ['name' => basename($current)],
            'releases' => self::releases(dirname($current), basename($current)),
            'migrations' => DB::table('migrations')->orderByDesc('id')->limit(15)->get(['migration', 'batch']),
            'migrationCount' => DB::table('migrations')->count(),
            'repository' => self::REPOSITORY,
        ]);
    }

    /** "20261207122559-1863bc8" → deployed time (UTC in the name) and commit. */
    public static function release(string $name): array
    {
        if (! preg_match('/^(\d{14})-([0-9a-f]{7,40})$/', $name, $m)) {
            return ['at' => null, 'sha' => null];
        }

        return ['at' => Carbon::createFromFormat('YmdHis', $m[1], 'UTC')->setTimezone(config('app.timezone')), 'sha' => $m[2]];
    }

    /** Release directories next to the live one, newest first (old ones the deploy replaced with links are left out). */
    private static function releases(string $dir, string $live): array
    {
        if (basename($dir) !== 'releases' || ! is_dir($dir)) {
            return [];
        }
        $out = [];
        foreach (scandir($dir, SCANDIR_SORT_DESCENDING) ?: [] as $n) {
            $path = $dir.'/'.$n;
            if ($n[0] === '.' || is_link($path) || ! is_dir($path) || ! ($r = self::release($n))['at']) {
                continue;
            }
            $out[] = $r + ['name' => $n, 'live' => $n === $live];
        }

        return $out;
    }
}
