<?php

namespace App\Filament\Resources\JournalEntries\Pages;

use App\Filament\Resources\JournalEntries\JournalEntryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListJournalEntries extends ListRecords
{
    protected static string $resource = JournalEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New entry')];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('All'),
            'draft' => Tab::make('Draft')->modifyQueryUsing(fn (Builder $q) => $q->where('state', 'draft')),
            'posted' => Tab::make('Posted')->modifyQueryUsing(fn (Builder $q) => $q->where('state', 'posted')),
        ];
    }
}
