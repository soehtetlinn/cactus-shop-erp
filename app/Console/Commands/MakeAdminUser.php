<?php

namespace App\Console\Commands;

use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Spatie\Permission\Models\Role;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/** Create (or promote) the shop Admin. The password is typed by you and never printed. */
#[Signature('shop:admin {--email= : Email of the admin (use your Google email to also allow Google sign-in)} {--name=}')]
#[Description('Create the first Admin user, or promote an existing user to Admin')]
class MakeAdminUser extends Command
{
    public function handle(): int
    {
        if (! Role::where('name', 'Admin')->exists()) {
            $this->callSilently('db:seed', ['--class' => RolesSeeder::class, '--force' => true]);
        }

        $email = strtolower($this->option('email') ?: text('Admin email', required: true, validate: fn ($v) => filter_var($v, FILTER_VALIDATE_EMAIL) ? null : 'Not a valid email'));
        $user = User::where('email', $email)->first();

        if (! $user) {
            $user = User::create([
                'name' => $this->option('name') ?: text('Name shown in the app', default: 'Admin', required: true),
                'email' => $email,
                'password' => password('Password (min 8 characters)', required: true, validate: fn ($v) => strlen($v) >= 8 ? null : 'At least 8 characters'),
                'status' => User::ACTIVE,
            ]);
        }

        $user->forceFill(['status' => User::ACTIVE, 'approved_at' => $user->approved_at ?? now()])->save();
        $user->syncRoles(['Admin']);

        $this->info("{$email} is now an Admin. Sign in at ".url('/admin'));

        return self::SUCCESS;
    }
}
