<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class MakeAdmin extends Command
{
    protected $signature = 'forms:make-admin {email} {--name=}';

    protected $description = 'Create (or reset) an admin login and print a temporary password';

    public function handle(): int
    {
        $password = Str::password(16, symbols: false);
        $user = User::updateOrCreate(['email' => strtolower($this->argument('email'))], [
            'name' => $this->option('name') ?: Str::before($this->argument('email'), '@'),
            'password' => $password, 'is_admin' => true, 'workspace_id' => Workspace::main()->id,
        ]);
        $this->info("Admin {$user->email} ready. Temporary password: {$password}");
        $this->line('Sign in at /admin, change it, and set up the authenticator app when asked.');

        return self::SUCCESS;
    }
}
