<?php

namespace App\Filament\Resources\Listings;

use App\Filament\Resources\Listings\Pages\CreateListing;
use App\Filament\Resources\Listings\Pages\EditListing;
use App\Filament\Resources\Listings\Pages\ListListings;
use App\Filament\Resources\Listings\Schemas\ListingForm;
use App\Filament\Resources\Listings\Tables\ListingsTable;
use App\Models\Listing;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/** AI-written listing drafts (from the Telegram photo bot / n8n), approved here. */
class ListingResource extends Resource
{
    protected static ?string $model = Listing::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|UnitEnum|null $navigationGroup = 'Sales';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'title_th';

    public static function getNavigationBadge(): ?string
    {
        $drafts = Listing::where('status', 'Draft')->count();

        return $drafts > 0 ? (string) $drafts : null;
    }

    public static function form(Schema $schema): Schema
    {
        return ListingForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ListingsTable::configure($table);
    }

    /** Like the Apps Script "approve": creates the product + variants when the SKU is new. */
    public static function approveAction(): Action
    {
        return Action::make('approve')
                ->authorize(fn () => (bool) auth()->user()?->can('Update:Listing'))
            ->label('Approve')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('success')
            ->visible(fn (Listing $record) => ! $record->approved)
            ->requiresConfirmation()
            ->modalDescription('Creates the product and its variants (with opening stock) if the SKU is new.')
            ->action(function (Listing $record) {
                try {
                    $product = $record->approve();
                    Notification::make()->title("Approved → product \"{$product->name}\" with {$product->variants()->count()} variant(s)")->success()->send();
                } catch (\RuntimeException $e) {
                    $record->update(['status' => 'Error']);
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListListings::route('/'),
            'create' => CreateListing::route('/create'),
            'edit' => EditListing::route('/{record}/edit'),
        ];
    }
}
