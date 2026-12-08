<?php

namespace App\Filament\Resources\Addons\RelationManagers;

use App\Enums\AddonUnitStatus;
use App\Models\AddonUnit;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Each physical item (seat #3), its condition and expiry. Retire instead of deleting. */
class UnitsRelationManager extends RelationManager
{
    protected static string $relationship = 'units';

    protected static ?string $title = 'Items';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('label')->required()->maxLength(40)->placeholder('Seat #3'),
            TextInput::make('serial')->label('Serial number')->maxLength(60),
            Select::make('status')->options(AddonUnitStatus::options())->required()->default('available')->native(false),
            DatePicker::make('expires_on')->label('Expires on')->native(false)->helperText('Car seats have an expiry date on the label.'),
            Textarea::make('notes')->rows(2)->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('label')
            ->columns([
                TextColumn::make('label')->weight('semibold')->searchable(),
                TextColumn::make('serial')->placeholder('—'),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (AddonUnitStatus $state) => $state->label())
                    ->color(fn (AddonUnitStatus $state) => match ($state) {
                        AddonUnitStatus::Available => 'success',
                        AddonUnitStatus::Cleaning => 'warning',
                        AddonUnitStatus::Damaged => 'danger',
                        AddonUnitStatus::Retired => 'gray',
                    }),
                TextColumn::make('expires_on')->label('Expires')->date('M j, Y')->placeholder('—')
                    ->color(fn (AddonUnit $r) => $r->expires_on?->isPast() ? 'danger' : null),
            ])
            ->headerActions([CreateAction::make()->label('Add item')])
            ->recordActions([EditAction::make()]);
    }
}
