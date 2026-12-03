<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\Account;
use Illuminate\Auth\Access\HandlesAuthorization;

class AccountPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:Account');
    }

    public function view(AuthUser $authUser, Account $account): bool
    {
        return $authUser->can('View:Account');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:Account');
    }

    public function update(AuthUser $authUser, Account $account): bool
    {
        return $authUser->can('Update:Account');
    }

    public function delete(AuthUser $authUser, Account $account): bool
    {
        return $authUser->can('Delete:Account');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:Account');
    }

}