<?php

namespace App\Filament\Resources\Agreements\Pages;

use App\Filament\Resources\Agreements\AgreementResource;
use Filament\Actions\Action;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;

/**
 * Figma "Agreements — Every field" (184:10184): every field of the paper form, read-only.
 * Green checks mean staff verified it; purple means the owner still has to decide.
 */
class FullContract extends AgreementPage
{
    protected string $view = 'filament.agreements.full-contract';

    public function getTitle(): string
    {
        return 'Rental agreement · '.$this->record->reservation->customer?->fullName();
    }

    public function getSubheading(): string
    {
        return 'Everything on the paper form, in one place. Green checks mean staff verified it. Purple means the owner still has to decide.';
    }

    /** @return array<string, string> */
    public function getBreadcrumbs(): array
    {
        return [AgreementResource::getUrl() => 'Agreements', AgreementResource::getUrl('contract', ['record' => $this->record]) => '#'.$this->record->reservation->number.' · Full contract'];
    }

    protected function getHeaderActions(): array
    {
        return [
            ViewAgreement::downloadAction('Print / PDF')->record($this->record),
            Action::make('sign')
                ->label('Sign on iPad')->icon(Heroicon::OutlinedDeviceTablet)->size(Size::Large)
                ->extraAttributes(['class' => 'crr-btn crr-btn--primary'])
                ->visible(fn () => $this->record->isOpen())
                ->url(fn () => AgreementResource::getUrl('sign', ['record' => $this->record])),
        ];
    }
}
