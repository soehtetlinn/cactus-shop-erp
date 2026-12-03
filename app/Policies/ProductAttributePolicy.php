<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\ProductAttribute;
use Illuminate\Auth\Access\HandlesAuthorization;

class ProductAttributePolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:ProductAttribute');
    }

    public function view(AuthUser $authUser, ProductAttribute $productAttribute): bool
    {
        return $authUser->can('View:ProductAttribute');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:ProductAttribute');
    }

    public function update(AuthUser $authUser, ProductAttribute $productAttribute): bool
    {
        return $authUser->can('Update:ProductAttribute');
    }

    public function delete(AuthUser $authUser, ProductAttribute $productAttribute): bool
    {
        return $authUser->can('Delete:ProductAttribute');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:ProductAttribute');
    }

}