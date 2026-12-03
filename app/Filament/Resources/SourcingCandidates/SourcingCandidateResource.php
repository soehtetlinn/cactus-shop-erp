<?php

namespace App\Filament\Resources\SourcingCandidates;

use App\Filament\Resources\SourcingCandidates\Pages\ManageSourcingCandidates;
use App\Models\Listing;
use App\Models\Product;
use App\Models\SourcingCandidate;
use App\Sourcing\VariantDiscovery;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;
use UnitEnum;

/**
 * Phase B: 1688 offers with their sizes / colours. "Find variants" reads a 1688 link
 * (or pasted page source); "Create variants" turns a match into product variants.
 */
class SourcingCandidateResource extends Resource
{
    protected static ?string $model = SourcingCandidate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMagnifyingGlassCircle;

    protected static string|UnitEnum|null $navigationGroup = 'Purchasing';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = '1688 matches';

    public static function optionsSummary(?SourcingCandidate $record, bool $html = false): string|HtmlString
    {
        $attrs = $record?->raw_skus['attributes'] ?? [];
        if (! $attrs) {
            return '—';
        }
        $parts = array_map(fn ($a) => $a['name'].': '.implode(', ', array_column($a['values'], 'value')), $attrs);

        return $html ? new HtmlString(implode('<br>', array_map('e', $parts))) : implode(' · ', array_map(fn ($a) => $a['name'].' '.count($a['values']), $attrs));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('listing_id')->relationship('listing', 'sku')->searchable()->preload(),
                Select::make('product_id')->relationship('product', 'name')->searchable()->preload(),
                TextInput::make('offer_id')->label('1688 offer id'),
                TextInput::make('url')->url(),
                TextInput::make('title')->columnSpanFull(),
                TextInput::make('price_cny')->numeric()->prefix('¥'),
                TextInput::make('sold')->integer(),
                TextInput::make('shop'),
                TextInput::make('photo_path'),
                Toggle::make('chosen'),
                Placeholder::make('options')->label('Sizes / colours found')->columnSpanFull()
                    ->content(fn (?SourcingCandidate $record) => self::optionsSummary($record, true)),
            ]);
    }

    public static function findAction(): Action
    {
        return Action::make('findVariants')
            ->label('Find variants (1688 link)')
            ->icon(Heroicon::OutlinedMagnifyingGlass)
            ->authorize(fn () => (bool) auth()->user()?->can('Create:SourcingCandidate'))
            ->modalDescription('Paste a 1688 product link. If 1688 blocks automatic reading, also paste the page source (open the link, press Ctrl+U, copy all).')
            ->schema([
                TextInput::make('url')->label('1688 link')->url()->placeholder('https://detail.1688.com/offer/123456789.html'),
                Textarea::make('source')->label('Page source (optional)')->rows(4),
                Select::make('listing_id')->label('For listing')->options(fn () => Listing::orderByDesc('id')->limit(200)->pluck('sku', 'id'))->searchable(),
                Select::make('product_id')->label('For product')->options(fn () => Product::orderBy('name')->pluck('name', 'id'))->searchable(),
            ])
            ->action(function (array $data) {
                if (blank($data['url']) && blank($data['source'])) {
                    Notification::make()->title('Paste a 1688 link or the page source.')->warning()->send();

                    return;
                }
                try {
                    $candidate = app(VariantDiscovery::class)->discover(
                        $data['url'] ?: null,
                        $data['source'] ?: null,
                        filled($data['listing_id']) ? Listing::find($data['listing_id']) : null,
                        filled($data['product_id']) ? Product::find($data['product_id']) : null,
                    );
                    Notification::make()->title('Found: '.self::optionsSummary($candidate))->body($candidate->title)->success()->send();
                } catch (\RuntimeException $e) {
                    Notification::make()->title('Could not read the offer')->body($e->getMessage())->danger()->persistent()->send();
                }
            });
    }

    public static function createVariantsAction(): Action
    {
        return Action::make('createVariants')
            ->label('Create variants')
            ->icon(Heroicon::OutlinedSquaresPlus)
            ->color('success')
            ->authorize(fn () => (bool) auth()->user()?->can('Create:ProductVariant'))
            ->visible(fn (SourcingCandidate $record) => ! empty($record->raw_skus['attributes']))
            ->fillForm(fn (SourcingCandidate $record) => [
                'product_id' => $record->product_id ?? $record->listing?->product_id,
                'values' => collect($record->raw_skus['attributes'])->flatMap(fn ($a) => array_column($a['values'], 'value'))->all(),
            ])
            ->schema(fn (SourcingCandidate $record) => [
                Select::make('product_id')->label('Product')->options(fn () => Product::orderBy('name')->pluck('name', 'id'))->searchable()->required(),
                CheckboxList::make('values')->label('Options to create')->columns(4)->required()
                    ->options(collect($record->raw_skus['attributes'])->flatMap(fn ($a) => collect($a['values'])->mapWithKeys(fn ($v) => [$v['value'] => "{$a['name']}: {$v['value']}"]))->all()),
                TextInput::make('sell_price')->label('Sell price ฿ (optional)')->numeric(),
                TextInput::make('weight_g')->label('Weight per unit, g (optional, for cargo cost)')->integer(),
            ])
            ->action(function (SourcingCandidate $record, array $data) {
                try {
                    $n = app(VariantDiscovery::class)->createVariants($record, Product::findOrFail($data['product_id']),
                        filled($data['sell_price']) ? (float) $data['sell_price'] : null,
                        filled($data['weight_g']) ? (int) $data['weight_g'] : null,
                        $data['values']);
                    Notification::make()->title("{$n} variant(s) created")->body('Cost = 1688 price × CNY rate (+ cargo if weight given). Check prices on Variants.')->success()->send();
                } catch (\RuntimeException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('title')->wrap()->limit(60)->url(fn ($record) => $record->url, shouldOpenInNewTab: true)->placeholder('(no title)'),
                TextColumn::make('options')->label('Sizes / colours')->state(fn (SourcingCandidate $r) => self::optionsSummary($r))->tooltip(fn (SourcingCandidate $r) => strip_tags((string) self::optionsSummary($r, true))),
                TextColumn::make('price_cny')->label('Price')->prefix('¥')->numeric(2)->sortable(),
                TextColumn::make('sold')->numeric()->sortable()->toggleable(),
                TextColumn::make('shop')->searchable()->toggleable(),
                TextColumn::make('listing.sku')->label('Listing')->toggleable(),
                TextColumn::make('product.name')->label('Product')->toggleable(),
                ToggleColumn::make('chosen')
                    ->disabled(fn () => ! auth()->user()?->can('Update:SourcingCandidate')),
            ])
            ->recordActions([
                self::createVariantsAction(),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageSourcingCandidates::route('/'),
        ];
    }
}
