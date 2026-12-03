<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\SourcingCandidate;
use Illuminate\Auth\Access\HandlesAuthorization;

class SourcingCandidatePolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:SourcingCandidate');
    }

    public function view(AuthUser $authUser, SourcingCandidate $sourcingCandidate): bool
    {
        return $authUser->can('View:SourcingCandidate');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:SourcingCandidate');
    }

    public function update(AuthUser $authUser, SourcingCandidate $sourcingCandidate): bool
    {
        return $authUser->can('Update:SourcingCandidate');
    }

    public function delete(AuthUser $authUser, SourcingCandidate $sourcingCandidate): bool
    {
        return $authUser->can('Delete:SourcingCandidate');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:SourcingCandidate');
    }

}