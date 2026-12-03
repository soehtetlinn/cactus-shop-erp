<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\Keyword;
use Illuminate\Auth\Access\HandlesAuthorization;

class KeywordPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:Keyword');
    }

    public function view(AuthUser $authUser, Keyword $keyword): bool
    {
        return $authUser->can('View:Keyword');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:Keyword');
    }

    public function update(AuthUser $authUser, Keyword $keyword): bool
    {
        return $authUser->can('Update:Keyword');
    }

    public function delete(AuthUser $authUser, Keyword $keyword): bool
    {
        return $authUser->can('Delete:Keyword');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:Keyword');
    }

}