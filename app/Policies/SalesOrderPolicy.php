<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\SalesOrder;
use Illuminate\Auth\Access\HandlesAuthorization;

class SalesOrderPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:SalesOrder');
    }

    public function view(AuthUser $authUser, SalesOrder $salesOrder): bool
    {
        return $authUser->can('View:SalesOrder');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:SalesOrder');
    }

    public function update(AuthUser $authUser, SalesOrder $salesOrder): bool
    {
        return $authUser->can('Update:SalesOrder');
    }

    public function delete(AuthUser $authUser, SalesOrder $salesOrder): bool
    {
        return $authUser->can('Delete:SalesOrder');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:SalesOrder');
    }

}