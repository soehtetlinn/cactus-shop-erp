<?php

namespace App\Filament\Resources\Listings\Pages;

use App\Filament\Resources\Listings\ListingResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditListing extends EditRecord
{
    protected static string $resource = ListingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ListingResource::find1688Action(),
            ListingResource::approveAction()->after(fn () => $this->refreshFormData(['status', 'approved'])),
            DeleteAction::make(),
        ];
    }
}
