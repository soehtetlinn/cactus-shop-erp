<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\JournalEntry;
use Illuminate\Auth\Access\HandlesAuthorization;

class JournalEntryPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:JournalEntry');
    }

    public function view(AuthUser $authUser, JournalEntry $journalEntry): bool
    {
        return $authUser->can('View:JournalEntry');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:JournalEntry');
    }

    public function update(AuthUser $authUser, JournalEntry $journalEntry): bool
    {
        return $authUser->can('Update:JournalEntry');
    }

    public function delete(AuthUser $authUser, JournalEntry $journalEntry): bool
    {
        return $authUser->can('Delete:JournalEntry');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:JournalEntry');
    }

}