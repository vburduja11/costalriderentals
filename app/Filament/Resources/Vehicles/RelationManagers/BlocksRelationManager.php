<?php

namespace App\Filament\Resources\Vehicles\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Times a car can't be booked. */
class BlocksRelationManager extends RelationManager
{
    protected static string $relationship = 'blocks';

    protected static ?string $title = 'Blocked dates';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            DateTimePicker::make('starts_at')->label('From')->required()->seconds(false)->native(false),
            DateTimePicker::make('ends_at')->label('Until')->seconds(false)->native(false)
                ->helperText('Leave empty while the car is in the shop.')
                ->rule(fn (Get $get) => $get('starts_at') ? 'after:'.$get('starts_at') : null),
            TextInput::make('reason')->required()->maxLength(120),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('starts_at', 'desc')
            ->columns([
                TextColumn::make('starts_at')->label('From')->dateTime('M j, Y g:i A'),
                TextColumn::make('ends_at')->label('Until')->dateTime('M j, Y g:i A')->placeholder('Until back'),
                TextColumn::make('reason'),
            ])
            ->headerActions([CreateAction::make()->mutateDataUsing(fn (array $data) => [...$data, 'created_by' => auth()->id()])])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
