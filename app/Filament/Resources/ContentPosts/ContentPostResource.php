<?php

namespace App\Filament\Resources\ContentPosts;

use App\Filament\Resources\ContentPosts\Pages\ManageContentPosts;
use App\Models\ContentPost;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Content calendar: what to post, where and when. */
class ContentPostResource extends Resource
{
    protected static ?string $model = ContentPost::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Marketing';

    protected static ?string $navigationLabel = 'Content calendar';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            DatePicker::make('publish_on')->default(now())->required(),
            Select::make('channel')->options(ContentPost::CHANNELS)->required(),
            TextInput::make('title')->required()->columnSpanFull(),
            Select::make('product_id')->relationship('product', 'name')->searchable()->preload(),
            Select::make('status')->options(ContentPost::STATUSES)->default('idea')->required(),
            Textarea::make('caption')->rows(4)->columnSpanFull(),
            TextInput::make('url')->label('Link after posting')->url()->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('publish_on')
            ->defaultGroup(Group::make('publish_on')->date()->label('Date'))
            ->columns([
                TextColumn::make('channel')->badge()->formatStateUsing(fn ($state) => ContentPost::CHANNELS[$state] ?? $state),
                TextColumn::make('title')->searchable()->wrap()->weight('bold'),
                TextColumn::make('product.name')->placeholder('—')->toggleable(),
                SelectColumn::make('status')->options(ContentPost::STATUSES)
                    ->disabled(fn () => ! auth()->user()?->can('Update:ContentPost')),
                TextColumn::make('url')->label('Link')->url(fn ($record) => $record->url, true)->limit(25)->toggleable(),
            ])
            ->filters([
                SelectFilter::make('channel')->options(ContentPost::CHANNELS),
                SelectFilter::make('status')->options(ContentPost::STATUSES),
                Filter::make('upcoming')->default()->query(fn (Builder $q) => $q->whereDate('publish_on', '>=', now()->subDays(7))),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageContentPosts::route('/')];
    }
}
