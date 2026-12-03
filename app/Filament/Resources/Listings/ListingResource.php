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
    /** AI look at the listing photo: Chinese search words + likely sizes/colours + 1688 search links. */
    public static function find1688Action(): Action
    {
        return Action::make('find1688')
            ->label('Find on 1688 (AI)')
            ->icon(Heroicon::OutlinedSparkles)
            ->color('gray')
            ->authorize(fn () => (bool) auth()->user()?->can('Create:SourcingCandidate'))
            ->visible(fn (Listing $record) => filled($record->photo_path))
            ->modalHeading('Find this product on 1688')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close')
            ->modalContent(function (Listing $record) {
                try {
                    $hints = \Illuminate\Support\Facades\Cache::remember("sourcing.hints.{$record->id}.".md5((string) $record->photo_path), 1800, function () use ($record) {
                        $path = (string) $record->photo_path;
                        if (\Illuminate\Support\Str::startsWith($path, ['http://', 'https://'])) {
                            $res = \Illuminate\Support\Facades\Http::timeout(20)->get($path);
                            throw_if($res->failed(), \RuntimeException::class, 'Could not download the photo.');
                            [$bytes, $mime] = [$res->body(), $res->header('Content-Type') ?: 'image/jpeg'];
                        } else {
                            $rel = ltrim(\Illuminate\Support\Str::after($path, 'storage/'), '/');
                            throw_unless(\Illuminate\Support\Facades\Storage::disk('public')->exists($rel), \RuntimeException::class, 'Photo file not found.');
                            [$bytes, $mime] = [\Illuminate\Support\Facades\Storage::disk('public')->get($rel), \Illuminate\Support\Facades\Storage::disk('public')->mimeType($rel) ?: 'image/jpeg'];
                        }

                        return app(\App\Marketing\Gemini::class)->sourcingHints($bytes, $mime);
                    });
                } catch (\RuntimeException $e) {
                    return new \Illuminate\Support\HtmlString('<p style="color:#dc2626">'.e($e->getMessage()).'</p>');
                }

                $links = collect($hints['keywords_cn'])->map(fn ($k) => '<li><a style="color:#047857;text-decoration:underline" target="_blank" rel="noopener" href="'
                    .e(\App\Marketing\Gemini::search1688Url($k)).'">'.e($k).'</a></li>')->implode('');
                $attrs = collect($hints['attributes'])->map(fn ($vals, $name) => '<li><strong>'.e($name).':</strong> '.e(implode(', ', $vals)).'</li>')->implode('');

                return new \Illuminate\Support\HtmlString(
                    '<div style="line-height:1.6"><p><strong>Search 1688 with:</strong></p><ul>'.$links.'</ul>'
                    .'<p style="margin-top:.5rem"><strong>English:</strong> '.e(implode(' · ', $hints['keywords_en'])).'</p>'
                    .($attrs ? '<p style="margin-top:.5rem"><strong>Likely options:</strong></p><ul>'.$attrs.'</ul>' : '')
                    .($hints['note'] ? '<p style="margin-top:.5rem">'.e($hints['note']).'</p>' : '')
                    .'<p style="margin-top:.75rem;color:#6b7280">Tip: you can also use the camera (image search) on 1688.com. '
                    .'When you find the right offer, copy its link into Purchasing → 1688 matches → "Find variants".</p></div>');
            });
    }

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
