<?php

namespace App\Console\Commands;

use App\Enums\StaffRole;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Creates a staff login. The password is asked for privately so it never
 * lands in shell history. Staff set up multi-factor at their first login.
 */
#[Signature('staff:create {--name= : Full name} {--email= : Login email} {--role= : owner, manager or counter_staff}')]
#[Description('Create a staff account for the admin')]
class CreateStaff extends Command
{
    public function handle(): int
    {
        $name = $this->option('name') ?: $this->ask('Full name');
        $email = $this->option('email') ?: $this->ask('Email');
        $roleOption = $this->option('role');
        if (! is_string($roleOption) || $roleOption === '') {
            $choice = $this->choice('Role', StaffRole::values(), 0);
            $roleOption = is_string($choice) ? $choice : '';
        }
        $role = StaffRole::tryFrom($roleOption);

        if (! $role) {
            $this->error('Role must be one of: '.implode(', ', StaffRole::values()));

            return self::FAILURE;
        }

        $password = (string) $this->secret('Password (at least 12 characters)');
        $confirm = (string) $this->secret('Type the password again');

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $password, 'password_confirmation' => $confirm],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255', 'unique:users,email'],
                'password' => ['required', 'string', 'min:12', 'confirmed'],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        // All or nothing: a failure part-way must not leave a login without a role.
        DB::transaction(function () use ($name, $email, $password, $role) {
            // Roles are fixed by the spec, so make sure they exist (safe to re-run).
            (new RolesAndPermissionsSeeder)->run();

            User::create(['name' => $name, 'email' => $email, 'password' => $password])
                ->assignRole($role->value);
        });

        $this->info("{$role->label()} account created for {$email}.");
        $this->line('At first login they will be asked to set up multi-factor (authenticator app).');

        return self::SUCCESS;
    }
}
