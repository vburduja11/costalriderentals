<?php

namespace App\Filament\Resources\Documents;

use App\Enums\DocumentType;
use App\Enums\StaffPermission;
use App\Filament\Resources\Documents\Pages\ListDocuments;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Http\Controllers\Admin\DocumentController;
use App\Models\Customer;
use App\Models\Document;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Number;
use UnitEnum;

/**
 * Every PDF the system has made, across all bookings (agreements, inspection reports, confirmations,
 * receipts, deposit and refund papers). Files stay on the private disk; View and Download go through
 * the signed, permission-checked admin route. Read-only.
 */
class DocumentResource extends Resource
{
    protected static ?string $model = Document::class;

    protected static ?string $slug = 'documents';

    protected static ?string $navigationLabel = 'Documents';

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?int $navigationSort = 6;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can(StaffPermission::ManageBookings->value);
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

    /** @return Builder<Document> */
    public static function getEloquentQuery(): Builder
    {
        /** @var Builder<Document> $query */
        $query = parent::getEloquentQuery();

        // The latest version of each document only; older versions stay on file.
        return $query->with(['reservation.customer'])
            ->whereNotExists(fn ($q) => $q->from('documents as newer')
                ->whereColumn('newer.documentable_type', 'documents.documentable_type')
                ->whereColumn('newer.documentable_id', 'documents.documentable_id')
                ->whereColumn('newer.type', 'documents.type')
                ->whereColumn('newer.version', '>', 'documents.version'));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('generated_at', 'desc')
            ->searchPlaceholder('Booking number, document number or renter')
            ->searchable()
            ->columns([
                TextColumn::make('type')->label('Document')->formatStateUsing(fn (DocumentType $state) => $state->label())
                    ->description(fn (Document $r) => $r->number.($r->version > 1 ? " · version {$r->version}" : '')),
                ViewColumn::make('booking')->label('Booking')->view('filament.documents.columns.booking'),
                TextColumn::make('generated_at')->label('Made')->dateTime('M j, Y g:i A')->sortable(),
                TextColumn::make('size_bytes')->label('Size')->formatStateUsing(fn (int $state) => Number::fileSize($state, 0)),
            ])
            ->filters([
                SelectFilter::make('type')->label('Type')
                    ->options(collect(DocumentType::cases())->mapWithKeys(fn (DocumentType $t) => [$t->value => $t->label()])->all()),
                SelectFilter::make('customer')->label('Customer')->searchable()
                    ->options(fn () => Customer::query()->orderBy('last_name')->get()->mapWithKeys(fn (Customer $c) => [$c->id => $c->fullName().' · '.$c->email])->all())
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null)
                        ? $query->whereHas('reservation', fn (Builder $r) => $r->where('customer_id', $data['value'])) : $query),
                Filter::make('booking')->label('Booking')
                    ->schema([TextInput::make('number')->label('Booking number')->placeholder('CRR-10458')])
                    ->query(fn (Builder $query, array $data) => filled($data['number'] ?? null)
                        ? $query->whereHas('reservation', fn (Builder $r) => $r->where('number', 'like', '%'.ltrim(trim((string) $data['number']), '#').'%')) : $query),
                Filter::make('made')->label('Made between')
                    ->schema([DatePicker::make('from')->label('From'), DatePicker::make('until')->label('Until')])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $w, $d) => $w->whereDate('generated_at', '>=', $d))
                        ->when($data['until'] ?? null, fn (Builder $w, $d) => $w->whereDate('generated_at', '<=', $d))),
            ])
            ->recordActions([
                Action::make('view')->label('View')->icon(Heroicon::OutlinedEye)->link()
                    ->url(fn (Document $r) => DocumentController::url($r), shouldOpenInNewTab: true),
                Action::make('download')->label('Download')->icon(Heroicon::OutlinedArrowDownTray)->link()
                    ->url(fn (Document $r) => DocumentController::url($r, download: true)),
                Action::make('booking')->label('Booking')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->link()
                    ->visible(fn (Document $r) => $r->reservation_id !== null)
                    ->url(fn (Document $r) => ReservationResource::getUrl('view', ['record' => $r->reservation_id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListDocuments::route('/')];
    }
}
