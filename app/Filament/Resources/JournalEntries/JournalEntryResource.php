<?php

namespace App\Filament\Resources\JournalEntries;

use App\Filament\Resources\JournalEntries\Pages\CreateJournalEntry;
use App\Filament\Resources\JournalEntries\Pages\EditJournalEntry;
use App\Filament\Resources\JournalEntries\Pages\ListJournalEntries;
use App\Models\Account;
use App\Models\JournalEntry;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class JournalEntryResource extends Resource
{
    protected static ?string $model = JournalEntry::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = 'Accounting';

    protected static ?string $navigationLabel = 'Journal entries';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        $locked = fn (?JournalEntry $record) => $record?->isPosted() ?? false;

        return $schema->columns(1)->components([
            Section::make()
                ->columns(4)
                ->disabled($locked)
                ->schema([
                    Select::make('journal_id')->relationship('journal', 'name')->required()->default(fn () => \App\Models\Journal::byCode('MISC')?->id),
                    DatePicker::make('date')->default(now())->required(),
                    TextInput::make('reference'),
                    TextInput::make('memo'),
                ]),
            Section::make('Lines')
                ->disabled($locked)
                ->schema([
                    Repeater::make('items')
                        ->relationship()
                        ->hiddenLabel()
                        ->minItems(2)
                        ->defaultItems(2)
                        ->live()
                        ->table([
                            Repeater\TableColumn::make('Account'),
                            Repeater\TableColumn::make('Label'),
                            Repeater\TableColumn::make('Partner')->width('10rem'),
                            Repeater\TableColumn::make('Debit')->width('9rem'),
                            Repeater\TableColumn::make('Credit')->width('9rem'),
                        ])
                        ->schema([
                            Select::make('account_id')
                                ->options(fn () => Account::where('active', true)->orderBy('code')->get()->mapWithKeys(fn ($a) => [$a->id => "{$a->code} {$a->name}"]))
                                ->searchable()->required(),
                            TextInput::make('label'),
                            TextInput::make('partner'),
                            TextInput::make('debit')->numeric()->default(0)->minValue(0),
                            TextInput::make('credit')->numeric()->default(0)->minValue(0),
                        ]),
                    Placeholder::make('totals')
                        ->hiddenLabel()
                        ->content(function (Get $get) {
                            $items = collect($get('items') ?? []);
                            $d = round($items->sum(fn ($i) => (float) ($i['debit'] ?? 0)), 2);
                            $c = round($items->sum(fn ($i) => (float) ($i['credit'] ?? 0)), 2);
                            $diff = round($d - $c, 2);

                            return sprintf('Debit %s · Credit %s', number_format($d, 2), number_format($c, 2)).($diff == 0 ? ' · balanced ✓' : ' · difference '.number_format($diff, 2));
                        }),
                ]),
        ]);
    }

    public static function postAction(): Action
    {
        return Action::make('post')
            ->authorize(fn () => (bool) auth()->user()?->can('Update:JournalEntry'))
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->visible(fn (JournalEntry $record) => ! $record->isPosted())
            ->requiresConfirmation()
            ->action(function (JournalEntry $record) {
                try {
                    $record->post();
                    Notification::make()->title("Posted {$record->number}")->success()->send();
                } catch (\RuntimeException $e) {
                    Notification::make()->title('Cannot post')->body($e->getMessage())->danger()->send();
                }
            });
    }

    public static function draftAction(): Action
    {
        return Action::make('resetToDraft')
            ->label('Reset to draft')
            ->authorize(fn () => (bool) auth()->user()?->can('Update:JournalEntry'))
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('gray')
            ->visible(fn (JournalEntry $record) => $record->isPosted() && ! $record->source_type)
            ->requiresConfirmation()
            ->action(function (JournalEntry $record) {
                try {
                    $record->resetToDraft();
                } catch (\RuntimeException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }

    public static function reverseAction(): Action
    {
        return Action::make('reverse')
            ->authorize(fn () => (bool) auth()->user()?->can('Create:JournalEntry'))
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->color('warning')
            ->visible(fn (JournalEntry $record) => $record->isPosted() && ! $record->reversed_entry_id
                && ! JournalEntry::where('reversed_entry_id', $record->id)->exists())
            ->schema([DatePicker::make('date')->default(now())->required()])
            ->action(function (JournalEntry $record, array $data) {
                $rev = $record->reverse($data['date']);
                Notification::make()->title("Reversed with {$rev->number}")->success()->send();
            });
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('date', 'desc')
            ->columns([
                TextColumn::make('date')->date()->sortable(),
                TextColumn::make('number')->searchable()->placeholder('draft')->weight('bold'),
                TextColumn::make('journal.code')->label('Journal')->badge(),
                TextColumn::make('reference')->searchable(),
                TextColumn::make('memo')->limit(40)->searchable(),
                TextColumn::make('source_kind')->label('Source')->badge()->color('gray')->placeholder('manual'),
                TextColumn::make('total')->state(fn (JournalEntry $r) => (float) $r->items()->sum('debit'))->money('THB')->alignEnd(),
                TextColumn::make('state')->badge()->color(fn ($state) => $state === 'posted' ? 'success' : 'warning'),
            ])
            ->filters([
                SelectFilter::make('state')->options(['draft' => 'Draft', 'posted' => 'Posted']),
                SelectFilter::make('journal_id')->label('Journal')->options(fn () => \App\Models\Journal::orderBy('code')->pluck('name', 'id')->all()),
                Filter::make('period')
                    ->schema([DatePicker::make('from'), DatePicker::make('until')])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $d) => $q->whereDate('date', '>=', $d))
                        ->when($data['until'] ?? null, fn (Builder $q, $d) => $q->whereDate('date', '<=', $d))),
            ])
            ->recordActions([
                self::postAction(),
                self::reverseAction(),
                EditAction::make()->visible(fn (JournalEntry $r) => ! $r->isPosted()),
                ViewAction::make()->visible(fn (JournalEntry $r) => $r->isPosted())->url(fn (JournalEntry $r) => self::getUrl('edit', ['record' => $r])),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListJournalEntries::route('/'),
            'create' => CreateJournalEntry::route('/create'),
            'edit' => EditJournalEntry::route('/{record}/edit'),
        ];
    }
}
