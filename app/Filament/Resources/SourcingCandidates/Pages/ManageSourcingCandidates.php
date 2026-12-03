<?php

namespace App\Filament\Resources\SourcingCandidates\Pages;

use App\Filament\Resources\SourcingCandidates\SourcingCandidateResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageSourcingCandidates extends ManageRecords
{
    protected static string $resource = SourcingCandidateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            SourcingCandidateResource::findAction(),
            CreateAction::make()->label('Add by hand'),
        ];
    }
}
