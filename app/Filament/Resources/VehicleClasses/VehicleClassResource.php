<?php

namespace App\Filament\Resources\VehicleClasses;

use App\Domain\Settings\Policy;
use App\Filament\Forms\ImageUpload;
use App\Filament\Forms\MoneyInput;
use App\Filament\Resources\VehicleClasses\Pages\CreateVehicleClass;
use App\Filament\Resources\VehicleClasses\Pages\EditVehicleClass;
use App\Filament\Resources\VehicleClasses\Pages\ListVehicleClasses;
use App\Models\VehicleClass;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use UnitEnum;

/** What customers book ("Minivan"): rates, deposit (Policy 8) and age override (Policy 1). */
class VehicleClassResource extends Resource
{
    protected static ?string $model = VehicleClass::class;

    protected static ?string $slug = 'fleet/types';

    protected static ?string $modelLabel = 'vehicle type';

    protected static ?string $navigationLabel = 'Vehicle types';

    protected static string|UnitEnum|null $navigationGroup = 'Fleet & customers';

    protected static ?string $navigationParentItem = 'Fleet';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Section::make('Vehicle type')
                ->description('What customers pick on the booking site.')
                ->columns(3)
                ->columnSpanFull()
                ->schema([
                    TextInput::make('name')->required()->maxLength(60)->live(onBlur: true)
                        ->afterStateUpdated(fn (Set $set, ?string $state, string $operation) => $operation === 'create' ? $set('slug', Str::slug((string) $state)) : null),
                    TextInput::make('slug')->required()->alphaDash()->maxLength(60)->unique(ignoreRecord: true)
                        ->helperText('Used in the booking site address.'),
                    TextInput::make('sort')->integer()->default(0)->minValue(0),
                    Textarea::make('description')->rows(2)->maxLength(500)->columnSpanFull(),
                    TextInput::make('seats')->integer()->required()->minValue(1)->maxValue(15),
                    TextInput::make('bags')->integer()->required()->minValue(0)->maxValue(15)->default(0),
                    TextInput::make('doors')->integer()->required()->minValue(2)->maxValue(6)->default(4),
                    Select::make('transmission')->options(['Automatic' => 'Automatic', 'Manual' => 'Manual'])->default('Automatic')->required()->native(false),
                ]),
            Section::make('Prices')
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    MoneyInput::make('daily_rate_cents')->label('Daily price')->required(),
                    MoneyInput::make('weekly_rate_cents')->label('Weekly price')->helperText('Leave empty to charge 7 × the daily price.'),
                    MoneyInput::make('deposit_cents')->label('Deposit hold')
                        ->hint(self::policyHint(8))
                        ->helperText('Policy 8. Leave empty until the owner decides; the owner approves all deposits together.'),
                    TextInput::make('min_driver_age')->label('Minimum driver age for this type')->integer()->minValue(16)->maxValue(99)
                        ->hint(self::policyHint(1))
                        ->helperText('Policy 1. Leave empty to use the general minimum age.'),
                ]),
            Section::make('On the booking site')
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    ImageUpload::make('image_path', 'vehicle-types')->label('Photo')->imagePreviewHeight('160'),
                    Toggle::make('shown_online')->label('Shown online')->default(true),
                    Toggle::make('is_active')->label('Active')->default(true)
                        ->helperText('Switch off instead of deleting: old bookings keep pointing at it.'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $depositsApproved = app(Policy::class)->isRuleApproved(8);

        return $table
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('name')->weight('semibold')->searchable()
                    ->description(fn (VehicleClass $r) => "{$r->seats} seats · {$r->bags} bags"),
                TextColumn::make('daily_rate_cents')->label('Daily')->formatStateUsing(fn (int $state) => Money::format($state)),
                TextColumn::make('weekly_rate_cents')->label('Weekly')
                    ->state(fn (VehicleClass $r) => Money::format($r->weeklyRateCents()))
                    ->description(fn (VehicleClass $r) => $r->weekly_rate_cents === null ? '7 × daily' : null),
                TextColumn::make('deposit_cents')->label('Deposit')
                    ->state(fn (VehicleClass $r) => self::depositCell($r, $depositsApproved))->html(),
                TextColumn::make('min_driver_age')->label('Min. age')->placeholder('General rule'),
                TextColumn::make('vehicles_count')->counts('vehicles')->label('Cars'),
                IconColumn::make('shown_online')->label('Online')->boolean(),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVehicleClasses::route('/'),
            'create' => CreateVehicleClass::route('/create'),
            'edit' => EditVehicleClass::route('/{record}/edit'),
        ];
    }

    private static function depositCell(VehicleClass $r, bool $approved): string
    {
        $amount = $r->deposit_cents === null ? '' : e(Money::format($r->deposit_cents)).' ';

        if ($approved && $r->deposit_cents !== null) {
            return $amount;
        }

        return $amount.view('components.policy-label', ['status' => app(Policy::class)->ruleStatus(8)])->render();
    }

    private static function policyHint(int $rule): HtmlString
    {
        return new HtmlString(view('components.policy-label', ['status' => app(Policy::class)->ruleStatus($rule)])->render());
    }
}
