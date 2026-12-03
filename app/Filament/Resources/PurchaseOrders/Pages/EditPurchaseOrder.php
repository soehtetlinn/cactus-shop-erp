<?php

namespace App\Filament\Resources\PurchaseOrders\Pages;

use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPurchaseOrder extends EditRecord
{
    protected static string $resource = PurchaseOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            PurchaseOrderResource::receiveAction()
                ->after(fn () => $this->refreshFormData(['status', 'received_at', 'lines'])),
            DeleteAction::make()->visible(fn () => $this->record->status !== 'Received'),
        ];
    }

    protected function afterSave(): void
    {
        $this->record->recalculateLandedCosts();
        $this->refreshFormData(['lines']);
    }
}
