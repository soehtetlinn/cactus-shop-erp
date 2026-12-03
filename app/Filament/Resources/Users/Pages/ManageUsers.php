<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ManageUsers extends ManageRecords
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->after(fn (User $record, array $data) => $record->syncRoles([$data['role'] ?? 'Viewer'])),
        ];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('All'),
            'pending' => Tab::make('Waiting for approval')
                ->badge(User::where('status', User::PENDING)->count() ?: null)
                ->modifyQueryUsing(fn (Builder $q) => $q->where('status', User::PENDING)),
            'active' => Tab::make('Active')->modifyQueryUsing(fn (Builder $q) => $q->where('status', User::ACTIVE)),
            'disabled' => Tab::make('Disabled')->modifyQueryUsing(fn (Builder $q) => $q->where('status', User::DISABLED)),
        ];
    }
}
