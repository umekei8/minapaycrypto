<?php

namespace App\Console\Commands;

use App\Models\AdminUser;
use App\Models\AuditLog;
use App\Services\Auth\Invitations;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Throwable;

/**
 * Run by every deploy. While no admin exists it creates the first super admin and
 * e-mails them a link to set their password. If that e-mail could not be sent
 * (mail settings not ready yet), later deploys retry it until it goes out.
 * A mail failure never fails the deploy. Afterwards it does nothing.
 */
class BootstrapAdmin extends Command
{
    protected $signature = 'mp:bootstrap-admin {email} {--name=管理者}';

    protected $description = 'Create the first super admin (invitation e-mail) when no admin exists yet';

    public function handle(Invitations $invitations): int
    {
        if (AdminUser::exists()) {
            return $this->retryPendingMail($invitations);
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
        $this->info('First admin created.');
        $this->mail($invitations, $admin);

        return self::SUCCESS;
    }

    /** The bootstrapped admin whose invitation e-mail has not gone out yet, if any. */
    private function retryPendingMail(Invitations $invitations): int
    {
        $created = AuditLog::where('action', 'admin.bootstrapped')->latest('id')->first();
        $mailed = AuditLog::where('action', 'admin.bootstrap_mailed')->exists();
        $admin = $created ? AdminUser::find($created->subject_id) : null;
        if (! $admin || $mailed || $this->hasSetPassword($admin)) {
            $this->line('Admin users already exist: nothing to do.');

            return self::SUCCESS;
        }
        $this->line('The first admin has not received the password-setup e-mail yet: retrying.');
        $this->mail($invitations, $admin);

        return self::SUCCESS;
    }

    private function hasSetPassword(AdminUser $admin): bool
    {
        return AuditLog::whereIn('action', ['password.initial_set', 'password.reset'])
            ->where('subject_type', class_basename($admin))->where('subject_id', $admin->id)->exists();
    }

    private function mail(Invitations $invitations, AdminUser $admin): void
    {
        try {
            $invitations->send($admin);
        } catch (Throwable $e) {
            $this->warn('WARNING: the password-setup e-mail could not be sent: '.$e->getMessage());
            $this->warn('Check MAIL_USERNAME / MAIL_PASSWORD (MAIL_USERNAME must be a full address such as no-reply@example.com). The next deploy retries.');

            return;
        }
        AuditLog::record('admin.bootstrap_mailed', null, $admin);
        $this->info('Password-setup e-mail sent.');
    }
}
