<?php

namespace App\Filament\Resources\Addons;

use App\Enums\AddonPricingModel;
use App\Filament\Forms\ImageUpload;
use App\Filament\Forms\MoneyInput;
use App\Filament\Resources\Addons\Pages\CreateAddon;
use App\Filament\Resources\Addons\Pages\EditAddon;
use App\Filament\Resources\Addons\Pages\ListAddons;
use App\Filament\Resources\Addons\RelationManagers\UnitsRelationManager;
use App\Models\Addon;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;
use UnitEnum;

/** Figma "Extras & equipment" (173:8126). Prices and per day / per trip are Policy 25. */
class AddonResource extends Resource
{
    protected static ?string $model = Addon::class;

    protected static ?string $slug = 'extras';

    protected static ?string $modelLabel = 'extra';

    protected static ?string $navigationLabel = 'Extras & Equipment';

    protected static string|UnitEnum|null $navigationGroup = 'Fleet & customers';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-sparkles';

    protected static ?int $navigationSort = 3;

    /** Icon choices for the card tile (Heroicons; Figma uses matching line icons). */
    public const ICONS = [
        'child' => ['heroicon-o-face-smile', 'Child seat'],
        'umbrella' => ['heroicon-o-sun', 'Beach gear'],
        'chair' => ['heroicon-o-home-modern', 'Chairs'],
        'cooler' => ['heroicon-o-briefcase', 'Cooler / bag'],
        'board' => ['heroicon-o-lifebuoy', 'Water gear'],
        'device' => ['heroicon-o-device-phone-mobile', 'Device'],
        'gift' => ['heroicon-o-gift', 'Other'],
    ];

    public const TONES = ['coral' => 'Coral', 'gold' => 'Gold', 'teal' => 'Teal', 'indigo' => 'Indigo', 'red' => 'Red', 'green' => 'Green'];

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Section::make('The extra')->columns(2)->columnSpanFull()->schema([
                TextInput::make('name')->required()->maxLength(60)->live(onBlur: true)
                    ->afterStateUpdated(fn (Set $set, ?string $state, string $operation) => $operation === 'create' ? $set('slug', Str::slug((string) $state)) : null),
                TextInput::make('slug')->required()->alphaDash()->maxLength(60)->unique(ignoreRecord: true),
                TextInput::make('description')->label('Short description')->maxLength(80)->placeholder('For babies up to 22 lb')->columnSpanFull(),
                Select::make('icon')->options(collect(self::ICONS)->map(fn (array $i) => $i[1]))->required()->default('gift')->native(false),
                Select::make('tone')->label('Colour')->options(self::TONES)->required()->default('teal')->native(false),
                ImageUpload::make('image_path', 'extras')->label('Photo for the booking site')->columnSpanFull(),
            ]),
            Section::make('Price')
                ->description('Policy 25. Leave the price empty until the owner decides. The owner approves all extras prices together.')
                ->columns(3)->columnSpanFull()->schema([
                    Select::make('pricing_model')->label('Charged')->options(AddonPricingModel::options())->native(false)->placeholder('Not decided'),
                    MoneyInput::make('price_cents')->label('Price'),
                    MoneyInput::make('max_charge_cents')->label('Most we charge per rental')->helperText('Optional cap for per-day extras.'),
                ]),
            Section::make('Stock')->columns(3)->columnSpanFull()->schema([
                Toggle::make('tracks_units')->label('Count each item')->default(true)
                    ->helperText('On for car seats and coolers. Off for services with no stock.'),
                TextInput::make('max_per_reservation')->label('Most per booking')->integer()->required()->minValue(1)->maxValue(10)->default(1),
                TextInput::make('sort')->integer()->default(0)->minValue(0),
                Toggle::make('taxable')->default(true),
                Toggle::make('shown_online')->label('Shown online')->default(true),
                Toggle::make('is_active')->label('Active')->default(true),
            ]),
        ]);
    }

    public static function getRelations(): array
    {
        return [UnitsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAddons::route('/'),
            'create' => CreateAddon::route('/create'),
            'edit' => EditAddon::route('/{record}/edit'),
        ];
    }
}
