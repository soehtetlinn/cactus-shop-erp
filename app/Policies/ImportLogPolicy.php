<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\ImportLog;
use Illuminate\Auth\Access\HandlesAuthorization;

class ImportLogPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:ImportLog');
    }

    public function view(AuthUser $authUser, ImportLog $importLog): bool
    {
        return $authUser->can('View:ImportLog');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:ImportLog');
    }

    public function update(AuthUser $authUser, ImportLog $importLog): bool
    {
        return $authUser->can('Update:ImportLog');
    }

    public function delete(AuthUser $authUser, ImportLog $importLog): bool
    {
        return $authUser->can('Delete:ImportLog');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:ImportLog');
    }

}