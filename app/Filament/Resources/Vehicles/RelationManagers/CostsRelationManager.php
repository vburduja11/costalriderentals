<?php

namespace App\Filament\Resources\Vehicles\RelationManagers;

use App\Enums\VehicleCostType;
use App\Filament\Forms\MoneyInput;
use App\Models\VehicleCost;
use App\Support\Money;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Service records and running costs, for "Money from this car". */
class CostsRelationManager extends RelationManager
{
    protected static string $relationship = 'costs';

    protected static ?string $title = 'Service and costs';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('type')->options(VehicleCostType::options())->required()->native(false),
            TextInput::make('notes')->label('What was done')->required()->maxLength(200),
            MoneyInput::make('amount_cents')->label('Cost')->required(),
            DatePicker::make('incurred_on')->label('Date')->required()->native(false),
            TextInput::make('odometer')->label('Miles')->integer()->minValue(0),
            TextInput::make('vendor')->label('Shop')->maxLength(80),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('incurred_on', 'desc')
            ->columns([
                TextColumn::make('incurred_on')->label('Date')->date('M j, Y')->sortable(),
                TextColumn::make('type')->formatStateUsing(fn (VehicleCostType $state) => $state->label())->badge(),
                TextColumn::make('notes')->wrap(),
                TextColumn::make('amount_cents')->label('Cost')->formatStateUsing(fn (int $state) => Money::format($state))->sortable(),
                TextColumn::make('odometer')->label('Miles')->numeric(),
            ])
            ->headerActions([CreateAction::make()->mutateDataUsing(fn (array $data) => [...$data, 'created_by' => auth()->id()])])
            ->recordActions([EditAction::make(), DeleteAction::make()->visible(fn (VehicleCost $r) => true)]);
    }
}
