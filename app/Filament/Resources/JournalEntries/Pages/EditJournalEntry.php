<?php

namespace App\Filament\Resources\JournalEntries\Pages;

use App\Filament\Resources\JournalEntries\JournalEntryResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditJournalEntry extends EditRecord
{
    protected static string $resource = JournalEntryResource::class;

    public function getTitle(): string
    {
        return $this->record->number ?? 'Draft entry';
    }

    protected function getHeaderActions(): array
    {
        return [
            JournalEntryResource::postAction()->after(fn () => $this->refreshFormData(['state'])),
            JournalEntryResource::draftAction(),
            JournalEntryResource::reverseAction(),
            DeleteAction::make()->visible(fn () => ! $this->record->isPosted()),
        ];
    }

    protected function getFormActions(): array
    {
        return $this->record->isPosted() ? [] : parent::getFormActions();
    }
}
