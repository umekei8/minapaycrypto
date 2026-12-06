<?php

namespace App\Console\Commands;

use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Services\Auth\Invitations;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * Run by every deploy. Only while no admin exists: creates the first super admin
 * and e-mails them a link to set their password. Afterwards it does nothing.
 */
class BootstrapAdmin extends Command
{
    protected $signature = 'mp:bootstrap-admin {email} {--name=管理者}';

    protected $description = 'Create the first super admin (invitation e-mail) when no admin exists yet';

    public function handle(Invitations $invitations): int
    {
        if (AdminUser::exists()) {
            $this->line('Admin users already exist: nothing to do.');

            return self::SUCCESS;
        }
        if (Validator::make(['e' => $this->argument('email')], ['e' => 'required|email'])->fails()) {
            $this->error('Invalid e-mail address.');

            return self::FAILURE;
        }
        $admin = AdminUser::create([
            'email' => $this->argument('email'), 'name' => $this->option('name'),
            'password' => Invitations::randomPassword(), 'role' => 'super',
        ]);
        AuditLog::record('admin.bootstrapped', null, $admin, null, ['role' => 'super']);
        $invitations->send($admin);
        $this->info('First admin created; a password-setup e-mail was sent.');

        return self::SUCCESS;
    }
}
