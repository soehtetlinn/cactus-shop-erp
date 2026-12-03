<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\Listing;
use Illuminate\Auth\Access\HandlesAuthorization;

class ListingPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:Listing');
    }

    public function view(AuthUser $authUser, Listing $listing): bool
    {
        return $authUser->can('View:Listing');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:Listing');
    }

    public function update(AuthUser $authUser, Listing $listing): bool
    {
        return $authUser->can('Update:Listing');
    }

    public function delete(AuthUser $authUser, Listing $listing): bool
    {
        return $authUser->can('Delete:Listing');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:Listing');
    }

}