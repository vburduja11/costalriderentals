<?php

namespace App\Filament\Resources\StripeEvents;

use App\Enums\StaffPermission;
use App\Filament\Resources\StripeEvents\Pages\ListStripeEvents;
use App\Jobs\ProcessStripeEvent;
use App\Models\StripeEvent;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** The Stripe webhook inbox (spec I6): every event received, and whether it was handled. Read-only. */
class StripeEventResource extends Resource
{
    protected static ?string $model = StripeEvent::class;

    protected static ?string $slug = 'settings/stripe-events';

    protected static ?string $modelLabel = 'Stripe event';

    protected static ?string $navigationLabel = 'Stripe webhooks';

    protected static string|UnitEnum|null $navigationGroup = 'Finance & system';

    protected static ?string $navigationParentItem = 'Settings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static ?int $navigationSort = 95;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can(StaffPermission::ManageDepositsAndRefunds->value);
    }

    public static function canViewAny(): bool
    {
        return static::canAccess();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('received_at', 'desc')
            ->columns([
                TextColumn::make('received_at')->label('Received')->dateTime('M j, g:i:s A')->sortable(),
                TextColumn::make('type')->badge()->color('gray')->searchable(),
                TextColumn::make('object')->label('About')->state(fn (StripeEvent $r) => $r->objectId())->fontFamily('mono')->copyable(),
                TextColumn::make('status')
                    ->state(fn (StripeEvent $r) => $r->processed_at ? 'Handled' : ($r->last_error ? 'Failed' : 'Waiting'))
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'Handled' => 'success', 'Failed' => 'danger', default => 'warning'
                    }),
                TextColumn::make('attempts')->numeric(),
                TextColumn::make('last_error')->label('Last error')->limit(60)->placeholder('—')->wrap(),
                TextColumn::make('stripe_event_id')->label('Event')->fontFamily('mono')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('processed_at')->label('Handled')->nullable(),
                TernaryFilter::make('failed')->label('With an error')
                    ->queries(true: fn (Builder $q) => $q->whereNotNull('last_error'), false: fn (Builder $q) => $q->whereNull('last_error')),
            ])
            ->recordActions([
                Action::make('process')
                    ->label('Process again')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->visible(fn (StripeEvent $r) => $r->processed_at === null)
                    ->requiresConfirmation()
                    ->action(function (StripeEvent $r) {
                        ProcessStripeEvent::dispatch($r->id);
                        Notification::make()->title('Sent for processing')->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListStripeEvents::route('/')];
    }
}
