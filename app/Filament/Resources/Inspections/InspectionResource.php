<?php

namespace App\Filament\Resources\Inspections;

use App\Enums\InspectionStatus;
use App\Enums\StaffPermission;
use App\Filament\Resources\Inspections\Pages\ListInspections;
use App\Filament\Resources\Inspections\Pages\RunInspection;
use App\Filament\Resources\Inspections\Pages\ViewInspection;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Models\Inspection;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\Database\Query\Expression as ExpressionContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Expression;
use UnitEnum;

/** Figma "10 — Vehicle Inspections": list (167:6059), iPad steps (208:10870 → 208:11143), return compare (210:10952). */
class InspectionResource extends Resource
{
    protected static ?string $model = Inspection::class;

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static ?string $navigationLabel = 'Inspections';

    protected static ?string $modelLabel = 'inspection';

    protected static ?int $navigationSort = 4;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can(StaffPermission::ManageBookings->value);
    }

    public static function canViewAny(): bool
    {
        return static::canAccess();
    }

    public static function canView(Model $record): bool
    {
        return static::canAccess();
    }

    public static function canCreate(): bool
    {
        return false; // Put on the list by bookings (ScheduleInspection).
    }

    public static function table(Table $table): Table
    {
        return $table
            // Not finished first, then by when they are due.
            ->defaultSort(fn (Builder $query): Builder => $query->orderByRaw("inspections.status = 'completed'")
                ->orderBy(self::dueAt()))
            ->searchable()
            ->searchUsing(fn (Builder $query, string $search) => $query->where(fn (Builder $q) => $q
                ->whereHas('reservation', fn (Builder $r) => $r->where('number', 'like', '%'.ltrim($search, '#').'%'))
                ->orWhereHas('vehicle', fn (Builder $v) => $v->where('make', 'like', "%{$search}%")->orWhere('model', 'like', "%{$search}%")
                    ->orWhere('unit_number', 'like', "%{$search}%")->orWhere('plate', 'like', "%{$search}%"))))
            ->searchPlaceholder('Vehicle or #CRR number')
            ->recordUrl(fn (Inspection $record) => $record->isCompleted() ? static::getUrl('view', ['record' => $record]) : null)
            ->columns([
                ViewColumn::make('vehicle')->label('Vehicle')->view('filament.inspections.columns.vehicle'),
                ViewColumn::make('type')->label('Type')->view('filament.inspections.columns.type'),
                ViewColumn::make('when')->label('When')->view('filament.inspections.columns.when'),
                ViewColumn::make('by')->label('Done by')->view('filament.inspections.columns.by'),
                ViewColumn::make('photos_done')->label('Photos')->view('filament.inspections.columns.photos'),
                ViewColumn::make('result')->label('Result')->view('filament.inspections.columns.result'),
            ])
            ->recordActions([
                Action::make('booking')->label('Booking')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->link()
                    ->url(fn (Inspection $r) => ReservationResource::getUrl('view', ['record' => $r->reservation_id])),
                Action::make('start')
                    ->label(fn (Inspection $r) => $r->status === InspectionStatus::InProgress ? 'Resume' : 'Start')
                    ->icon(Heroicon::OutlinedClipboardDocumentCheck)->button()
                    ->extraAttributes(['class' => 'crr-btn crr-btn--primary'])
                    ->visible(fn (Inspection $r) => ! $r->isCompleted())
                    ->url(fn (Inspection $r) => static::getUrl('run', ['record' => $r])),
                Action::make('review')
                    ->label('Review')->icon(Heroicon::OutlinedEye)->button()
                    ->extraAttributes(['class' => 'crr-btn crr-btn--accent'])
                    ->visible(fn (Inspection $r) => self::needsReview($r))
                    ->url(fn (Inspection $r) => static::getUrl('view', ['record' => $r])),
                Action::make('open')
                    ->label('Open')->icon(Heroicon::OutlinedEye)->button()
                    ->extraAttributes(['class' => 'crr-btn crr-btn--secondary'])
                    ->visible(fn (Inspection $r) => $r->isCompleted() && ! self::needsReview($r))
                    ->url(fn (Inspection $r) => static::getUrl('view', ['record' => $r])),
            ]);
    }

    /** A finished return with new damage whose charges are not on the bill yet. */
    public static function needsReview(Inspection $inspection): bool
    {
        return $inspection->isCompleted() && $inspection->isReturn() && $inspection->charges_added_at === null && $inspection->newDamages()->isNotEmpty();
    }

    /** When the inspection is due: pickup time for pickups, return time for returns. */
    public static function dueAt(): ExpressionContract
    {
        return new Expression(
            "(select case when inspections.type = 'pickup' then reservations.pickup_at else reservations.return_at end from reservations where reservations.id = inspections.reservation_id)"
        );
    }

    /** @return Builder<Inspection> */
    public static function getEloquentQuery(): Builder
    {
        return Inspection::query()->with(['reservation.customer', 'vehicle.photos', 'performer', 'photos', 'damages']);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInspections::route('/'),
            'view' => ViewInspection::route('/{record}'),
            'run' => RunInspection::route('/{record}/run'),
        ];
    }
}
