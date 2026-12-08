<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\CheckMaintenance;
use App\Models\AdminUser;
use App\Models\AgentUser;
use App\Models\AuditLog;
use App\Models\MerchantUser;
use App\Models\Setting;
use App\Support\Portal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** システム管理 (mockup a-system): version, maintenance notice and the operation log. */
class SystemController extends Controller
{
    public const ACTORS = ['admin' => 'Admin', 'merchant' => '加盟店', 'agent' => '代理店', 'api' => 'API', 'system' => 'システム'];

    public function index(Request $request): View
    {
        $q = $request->validate(['actor' => ['nullable', 'in:'.implode(',', array_keys(self::ACTORS))], 'action' => ['nullable', 'string', 'max:64'],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        $logs = AuditLog::query()
            ->when($q['actor'] ?? null, fn ($w, $a) => $w->where('actor_type', $a))
            ->when($q['action'] ?? null, fn ($w, $a) => $w->where('action', 'like', addcslashes($a, '%_\\').'%'))
            ->when($q['from'] ?? null, fn ($w, $d) => $w->where('created_at', '>=', $d))
            ->when($q['to'] ?? null, fn ($w, $d) => $w->where('created_at', '<', now()->parse($d)->addDay()))
            ->orderByDesc('id')->simplePaginate(100)->withQueryString();
        $names = fn (string $type, string $model) => $model::whereIn('id', $logs->where('actor_type', $type)->pluck('actor_id')->filter()->unique())->pluck('name', 'id');

        return view('admin.system.index', [
            'portal' => Portal::Admin, 'logs' => $logs, 'q' => $q, 'state' => CheckMaintenance::state(),
            'actors' => ['admin' => $names('admin', AdminUser::class), 'merchant' => $names('merchant', MerchantUser::class), 'agent' => $names('agent', AgentUser::class)],
            'version' => ['release' => basename((string) realpath(base_path())), 'laravel' => app()->version(), 'php' => PHP_VERSION,
                'db' => DB::connection()->getDriverName().' '.DB::connection()->getPdo()->getAttribute(\PDO::ATTR_SERVER_VERSION)],
            'canMaintain' => $request->user('admin')->hasRole('super'),
        ]);
    }

    public function maintenance(Request $request): RedirectResponse
    {
        $data = $request->validate(['enabled' => ['required', 'boolean'], 'message' => ['nullable', 'string', 'max:1000']], [], ['message' => 'お知らせ文']);
        $value = ['enabled' => (bool) $data['enabled'], 'message' => trim((string) ($data['message'] ?? ''))];
        $before = (array) Setting::get('maintenance', []);
        Setting::updateOrCreate(['key' => 'maintenance'], ['value' => $value]);
        Cache::forget(CheckMaintenance::CACHE);
        AuditLog::record('settings.maintenance', $request->user('admin'), null, $before ?: null, $value);

        return back()->with('status', $value['enabled'] ? 'メンテナンス表示をオンにしました。Admin 以外の画面・API は停止中です。' : 'メンテナンス表示をオフにしました。');
    }
}
