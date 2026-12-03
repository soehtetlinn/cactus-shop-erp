<?php

namespace App\Filament\Resources\AdCampaigns;

use App\Filament\Resources\AdCampaigns\Pages\ManageAdCampaigns;
use App\Models\AdCampaign;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Ad campaigns with spend, revenue and ROAS (revenue ÷ spend). */
class AdCampaignResource extends Resource
{
    protected static ?string $model = AdCampaign::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static string|UnitEnum|null $navigationGroup = 'Marketing';

    protected static ?string $navigationLabel = 'Ad campaigns';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Select::make('platform')->options(AdCampaign::PLATFORMS)->required(),
            TextInput::make('name')->required()->columnSpan(2),
            Select::make('product_id')->relationship('product', 'name')->searchable()->preload(),
            DatePicker::make('start_on'),
            DatePicker::make('end_on'),
            TextInput::make('budget')->numeric()->prefix('฿'),
            TextInput::make('spend')->numeric()->prefix('฿')->default(0),
            TextInput::make('revenue')->numeric()->prefix('฿')->default(0)->helperText('Sales the platform attributes to this ad'),
            TextInput::make('impressions')->numeric()->default(0),
            TextInput::make('clicks')->numeric()->default(0),
            TextInput::make('orders')->numeric()->default(0),
            Select::make('status')->options(['active' => 'Active', 'paused' => 'Paused', 'ended' => 'Ended'])->default('active'),
            TextInput::make('note')->columnSpan(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        $edit = fn () => ! auth()->user()?->can('Update:AdCampaign');

        return $table
            ->defaultSort('start_on', 'desc')
            ->columns([
                TextColumn::make('platform')->badge(),
                TextColumn::make('name')->searchable()->weight('bold')->wrap(),
                TextColumn::make('start_on')->date()->sortable()->toggleable(),
                TextInputColumn::make('spend')->type('number')->disabled($edit)->summarize(Sum::make()->money('THB')),
                TextInputColumn::make('revenue')->type('number')->disabled($edit)->summarize(Sum::make()->money('THB')),
                TextInputColumn::make('orders')->type('number')->disabled($edit),
                TextColumn::make('roas')->label('ROAS')->state(fn (AdCampaign $r) => $r->roas)->suffix('×')->badge()
                    ->color(fn ($state) => $state === null ? 'gray' : ($state >= 3 ? 'success' : ($state >= 1.5 ? 'warning' : 'danger'))),
                TextColumn::make('cpa')->label('Cost / order')->state(fn (AdCampaign $r) => $r->cpa)->money('THB')->toggleable(),
                TextColumn::make('ctr')->label('CTR')->state(fn (AdCampaign $r) => $r->ctr)->suffix('%')->toggleable(),
                TextColumn::make('status')->badge(),
            ])
            ->filters([
                SelectFilter::make('platform')->options(AdCampaign::PLATFORMS),
                SelectFilter::make('status')->options(['active' => 'Active', 'paused' => 'Paused', 'ended' => 'Ended']),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageAdCampaigns::route('/')];
    }
}
