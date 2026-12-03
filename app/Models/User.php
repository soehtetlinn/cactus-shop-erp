<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'status', 'google_id', 'avatar_url', 'approved_at', 'last_login_at'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    public const ACTIVE = 'active';

    public const PENDING = 'pending';

    public const DISABLED = 'disabled';

    public const STATUSES = [self::ACTIVE, self::PENDING, self::DISABLED];

    /** Business roles; 'Admin' is Shield's super admin (all permissions via Gate::before). */
    public const ROLES = ['Admin', 'Manager', 'Staff', 'Accountant', 'Viewer'];

    protected $attributes = ['status' => self::ACTIVE];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'approved_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->status === self::ACTIVE && $this->roles()->exists();
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    /** Admin approval: activate and give a role (Viewer by default). */
    public function approve(string $role = 'Viewer'): void
    {
        $this->forceFill(['status' => self::ACTIVE, 'approved_at' => now()])->save();
        $this->syncRoles([$role]);
    }
}
