<?php

namespace App\Console\Commands;

use App\Models\AdminUser;
use App\Models\AuditLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/** Creates the first admin on a fresh server (later admins are added from 担当者管理). */
class CreateAdmin extends Command
{
    protected $signature = 'mp:create-admin {email} {name} {--role=super : super, admin, reviewer, accounting, viewer}';

    protected $description = 'Create an admin user (the password is asked interactively and never echoed)';

    public function handle(): int
    {
        $password = $this->secret('Password (12+ chars, letters and digits)');
        $v = Validator::make(
            ['email' => $this->argument('email'), 'password' => $password, 'role' => $this->option('role')],
            ['email' => ['required', 'email', 'unique:admin_users,email'], 'password' => ['required', Password::min(12)->letters()->numbers()],
                'role' => ['required', 'in:super,admin,reviewer,accounting,viewer']]
        );
        if ($v->fails()) {
            foreach ($v->errors()->all() as $e) {
                $this->error($e);
            }

            return self::FAILURE;
        }
        $admin = AdminUser::create(['email' => $this->argument('email'), 'name' => $this->argument('name'), 'password' => $password, 'role' => $this->option('role')]);
        AuditLog::record('admin.created_by_cli', null, $admin, null, ['email' => $admin->email, 'role' => $admin->role]);
        $this->info("Admin #{$admin->id} created. Log in at /admin/login (2FA code is sent by e-mail).");

        return self::SUCCESS;
    }
}
