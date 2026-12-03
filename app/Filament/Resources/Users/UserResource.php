<?php

namespace App\Filament\Resources\Users;

use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Hash;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 0;

    public static function getNavigationBadge(): ?string
    {
        $pending = User::where('status', User::PENDING)->count();

        return $pending ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    private static function roleOptions(): array
    {
        return array_combine(User::ROLES, User::ROLES);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')->required(),
                TextInput::make('email')->email()->required()->unique(ignoreRecord: true),
                Select::make('role')
                    ->options(self::roleOptions())
                    ->default('Viewer')
                    ->required()
                    ->dehydrated(false)
                    ->afterStateHydrated(fn (Select $component, ?User $record) => $component->state($record?->roles->first()?->name ?? 'Viewer'))
                    ->saveRelationshipsUsing(fn (User $record, $state) => $record->syncRoles([$state])),
                Select::make('status')->options(array_combine(User::STATUSES, array_map('ucfirst', User::STATUSES)))->default(User::ACTIVE)->required(),
                TextInput::make('password')
                    ->password()
                    ->revealable()
                    ->helperText('Optional. Leave empty for Google-only sign-in, or to keep the current password.')
                    ->dehydrated(fn (?string $state) => filled($state))
                    ->dehydrateStateUsing(fn (string $state) => Hash::make($state))
                    ->minLength(8),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->searchable()->weight('bold'),
                TextColumn::make('email')->searchable()->copyable(),
                TextColumn::make('roles.name')->label('Role')->badge(),
                TextColumn::make('status')->badge()->color(fn (string $state) => match ($state) {
                    User::ACTIVE => 'success',
                    User::PENDING => 'warning',
                    default => 'gray',
                }),
                TextColumn::make('google_id')->label('Google')->formatStateUsing(fn ($state) => $state ? 'Linked' : '')->placeholder('—'),
                TextColumn::make('last_login_at')->label('Last login')->since()->placeholder('never'),
                TextColumn::make('created_at')->label('Joined')->date()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options(array_combine(User::STATUSES, array_map('ucfirst', User::STATUSES))),
            ])
            ->recordActions([
                Action::make('approve')
                    ->icon(Heroicon::OutlinedCheckBadge)
                    ->color('success')
                    ->visible(fn (User $record) => $record->isPending() && auth()->user()?->can('update', $record))
                    ->schema([
                        Select::make('role')->options(self::roleOptions())->default('Viewer')->required(),
                    ])
                    ->action(function (User $record, array $data) {
                        $record->approve($data['role']);
                        Notification::make()->title("{$record->email} approved as {$data['role']}")->success()->send();
                    }),
                Action::make('disable')
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (User $record) => $record->status !== User::DISABLED && $record->id !== auth()->id() && auth()->user()?->can('update', $record))
                    ->action(fn (User $record) => $record->update(['status' => User::DISABLED])),
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageUsers::route('/'),
        ];
    }
}
