<?php

namespace App\Filament\Resources\Staff;

use App\Enums\StaffPermission;
use App\Enums\StaffRole;
use App\Filament\Resources\Staff\Pages\CreateStaff;
use App\Filament\Resources\Staff\Pages\ListStaff;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Owner only: invite staff, change nothing else about them but active / MFA. Never delete (audit trail). */
class StaffResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $slug = 'settings/staff';

    protected static ?string $modelLabel = 'staff member';

    protected static ?string $pluralModelLabel = 'Staff';

    protected static string|UnitEnum|null $navigationGroup = 'Finance & system';

    protected static ?string $navigationParentItem = 'Settings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?int $navigationSort = 91;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can(StaffPermission::ManageStaff->value);
    }

    public static function canViewAny(): bool
    {
        return static::canAccess();
    }

    public static function canCreate(): bool
    {
        return static::canAccess();
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(120),
            TextInput::make('email')->email()->required()->maxLength(160)->unique(User::class, 'email'),
            Select::make('role')
                ->options(collect(StaffRole::cases())->mapWithKeys(fn (StaffRole $r) => [$r->value => $r->label()]))
                ->required()
                ->native(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->searchable()->sortable()->weight('semibold'),
                TextColumn::make('email')->searchable(),
                TextColumn::make('role')
                    ->state(fn (User $record) => $record->roleLabel())
                    ->badge()
                    ->color('info'),
                IconColumn::make('mfa')
                    ->label('Two-step sign-in')
                    ->state(fn (User $record) => $record->getAppAuthenticationSecret() !== null || $record->hasEmailAuthentication())
                    ->boolean(),
                IconColumn::make('is_active')->label('Active')->boolean(),
                TextColumn::make('deactivated_at')->label('Deactivated')->dateTime('M j, Y')->placeholder('—'),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label('Active'),
            ])
            ->recordActions([
                Action::make('deactivate')
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('They are signed out and cannot sign in. Their history stays.')
                    ->visible(fn (User $record) => $record->is_active && $record->isNot(auth()->user()))
                    ->action(function (User $record) {
                        $record->deactivate();
                        Notification::make()->title("{$record->name} deactivated.")->success()->send();
                    }),
                Action::make('reactivate')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (User $record) => ! $record->is_active)
                    ->action(function (User $record) {
                        $record->forceFill(['is_active' => true, 'deactivated_at' => null])->save();
                        Notification::make()->title("{$record->name} reactivated.")->success()->send();
                    }),
                Action::make('resetMfa')
                    ->label('Reset two-step')
                    ->icon(Heroicon::OutlinedKey)
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalDescription('Use this when they lose their phone. They set it up again at next sign-in.')
                    ->visible(fn (User $record) => $record->isNot(auth()->user()))
                    ->action(function (User $record) {
                        $record->resetMultiFactor();
                        Notification::make()->title("Two-step sign-in reset for {$record->name}.")->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStaff::route('/'),
            'create' => CreateStaff::route('/invite'),
        ];
    }
}
