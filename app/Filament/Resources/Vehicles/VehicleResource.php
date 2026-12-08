<?php

namespace App\Filament\Resources\Vehicles;

use App\Enums\VehicleStatus;
use App\Filament\Forms\ImageUpload;
use App\Filament\Forms\MoneyInput;
use App\Filament\Resources\Vehicles\Pages\CreateVehicle;
use App\Filament\Resources\Vehicles\Pages\EditVehicle;
use App\Filament\Resources\Vehicles\Pages\ListVehicles;
use App\Filament\Resources\Vehicles\Pages\ViewVehicle;
use App\Filament\Resources\Vehicles\RelationManagers\BlocksRelationManager;
use App\Filament\Resources\Vehicles\RelationManagers\CostsRelationManager;
use App\Models\Vehicle;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\Layout\View;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Figma "Fleet — All vehicles" (171:7091) and "Vehicle detail" (171:7492). */
class VehicleResource extends Resource
{
    protected static ?string $model = Vehicle::class;

    protected static ?string $slug = 'fleet';

    protected static ?string $navigationLabel = 'Fleet';

    protected static ?string $recordTitleAttribute = 'unit_number';

    protected static string|UnitEnum|null $navigationGroup = 'Fleet & customers';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-truck';

    protected static ?int $navigationSort = 1;

    public static function getGloballySearchableAttributes(): array
    {
        return ['unit_number', 'plate', 'vin', 'make', 'model'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        /** @var Vehicle $record */
        return "{$record->title()} · {$record->unit_number}";
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        /** @var Vehicle $record */
        return ['Plate' => $record->plate, 'Status' => $record->status->label()];
    }

    public static function getGlobalSearchResultUrl(Model $record): string
    {
        return static::getUrl('view', ['record' => $record]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Section::make('The car')->columns(3)->columnSpanFull()->schema([
                Select::make('vehicle_class_id')->label('Vehicle type')->relationship('vehicleClass', 'name')->required()->native(false)->preload(),
                TextInput::make('unit_number')->label('Unit number')->required()->maxLength(20)->unique(ignoreRecord: true)
                    ->placeholder('CRR-208')->helperText('The "vehicle number" on the paper agreement.'),
                Select::make('status')->options(VehicleStatus::options())->required()->default(VehicleStatus::Available->value)->native(false),
                TextInput::make('year')->integer()->required()->minValue(1990)->maxValue((int) date('Y') + 1),
                TextInput::make('make')->required()->maxLength(40),
                TextInput::make('model')->required()->maxLength(40),
                TextInput::make('trim')->maxLength(40),
                TextInput::make('color')->required()->maxLength(30),
                TextInput::make('body_type')->maxLength(30)->placeholder('Minivan'),
                TextInput::make('vin')->label('VIN')->validationAttribute('VIN')->required()->unique(ignoreRecord: true)
                    ->rule('regex:/^[A-HJ-NPR-Z0-9]{17}$/i')
                    ->validationMessages(['regex' => 'A VIN is 17 letters and numbers (no I, O or Q).'])
                    ->dehydrateStateUsing(fn (?string $state) => $state === null ? null : strtoupper($state)),
                TextInput::make('plate')->required()->maxLength(12),
                TextInput::make('plate_state')->label('Plate state')->required()->length(2)->default('FL'),
            ]),
            Section::make('Details')->columns(3)->columnSpanFull()->schema([
                TextInput::make('seats')->integer()->required()->minValue(1)->maxValue(15),
                TextInput::make('odometer')->label('Odometer (miles)')->integer()->required()->minValue(0),
                Select::make('fuel_type')->options(['gasoline' => 'Gasoline', 'diesel' => 'Diesel', 'hybrid' => 'Hybrid', 'electric' => 'Electric'])->required()->default('gasoline')->native(false),
                TextInput::make('tank_gallons')->numeric()->minValue(0)->maxValue(60)->suffix('gal'),
                TextInput::make('max_payload_lbs')->label('Max payload')->integer()->minValue(0)->suffix('lb'),
                MoneyInput::make('daily_rate_override_cents')->label('Daily price for this car')->helperText('Leave empty to use the vehicle type price.'),
                DatePicker::make('acquired_on')->label('Bought on')->native(false),
                MoneyInput::make('acquisition_cost_cents')->label('Bought for'),
                Textarea::make('notes')->rows(2)->columnSpanFull(),
            ]),
            Section::make('Photos')->columnSpanFull()->schema([
                Repeater::make('photos')
                    ->relationship()
                    ->hiddenLabel()
                    ->orderColumn('sort')
                    ->grid(3)
                    ->defaultItems(0)
                    ->addActionLabel('Add photo')
                    ->schema([
                        ImageUpload::make('path', 'vehicles')->hiddenLabel()->required()->imagePreviewHeight('140'),
                        TextInput::make('alt')->label('Describe the photo')->maxLength(120),
                        Toggle::make('is_primary')->label('Main photo'),
                    ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['vehicleClass', 'photos', 'blocks' => fn ($b) => $b->whereNull('ends_at')]))
            ->defaultSort('unit_number')
            ->searchable(['unit_number', 'plate', 'vin', 'make', 'model'])
            ->searchPlaceholder('Vehicle or plate')
            ->contentGrid(['md' => 2, 'xl' => 3, '2xl' => 4])
            ->paginated([12, 24, 48])
            ->defaultPaginationPageOption(24)
            ->recordUrl(fn (Vehicle $record) => static::getUrl('view', ['record' => $record]))
            ->columns([View::make('filament.fleet.vehicle-card')])
            ->extraAttributes(['class' => 'crr-card-grid']);
    }

    public static function getRelations(): array
    {
        return [CostsRelationManager::class, BlocksRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVehicles::route('/'),
            'create' => CreateVehicle::route('/create'),
            'view' => ViewVehicle::route('/{record}'),
            'edit' => EditVehicle::route('/{record}/edit'),
        ];
    }
}
