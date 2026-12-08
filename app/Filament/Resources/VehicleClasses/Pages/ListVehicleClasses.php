<?php

namespace App\Filament\Resources\VehicleClasses\Pages;

use App\Domain\Settings\Actions\ApproveRule;
use App\Enums\StaffPermission;
use App\Filament\Resources\VehicleClasses\VehicleClassResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

class ListVehicleClasses extends ListRecords
{
    protected static string $resource = VehicleClassResource::class;

    protected static ?string $title = 'Vehicle types';

    public function getSubheading(): string
    {
        return 'What customers book. Each type has its own prices and deposit.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('approveDeposits')
                ->label('Approve deposits')
                ->icon(Heroicon::OutlinedCheckBadge)
                ->size(Size::Large)
                ->extraAttributes(['class' => 'crr-btn crr-btn--secondary'])
                ->visible(fn () => auth()->user()?->can(StaffPermission::ApproveBusinessRules->value))
                ->requiresConfirmation()
                ->modalHeading('Approve the deposit for every vehicle type?')
                ->modalDescription('Policy 8. The booking site and agreements start using these amounts.')
                ->action(function () {
                    /** @var User $user */
                    $user = auth()->user();
                    try {
                        app(ApproveRule::class)->run($user, 8);
                    } catch (ValidationException $e) {
                        Notification::make()->title('Not ready to approve')->body(implode(' ', $e->validator->errors()->all()))->danger()->send();

                        return;
                    }
                    Notification::make()->title('Deposits approved.')->success()->send();
                }),
            CreateAction::make()->label('Add vehicle type')->icon(Heroicon::OutlinedPlus)->size(Size::Large)
                ->extraAttributes(['class' => 'crr-btn crr-btn--primary']),
        ];
    }
}
