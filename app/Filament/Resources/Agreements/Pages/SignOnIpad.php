<?php

namespace App\Filament\Resources\Agreements\Pages;

use App\Enums\SignatureChannel;
use App\Filament\Resources\Agreements\AgreementResource;
use App\Http\Controllers\Admin\DocumentController;
use App\Livewire\Concerns\SignsAgreement;
use App\Models\Agreement;
use App\Models\User;

/**
 * Full-screen counter signing (spec I4 "SignAgreement"): the renter initials the 10 terms,
 * ticks the acknowledgements and signs; the signed-in staff member is the rental clerk.
 */
class SignOnIpad extends AgreementPage
{
    use SignsAgreement;

    /** No sidebar or top bar: one job on the screen. */
    protected static string $layout = 'filament-panels::components.layout.base';

    protected string $view = 'filament.agreements.sign-on-ipad';

    public function mount(int|string $record): void
    {
        parent::mount($record);
        $this->startSigning();
    }

    public function getTitle(): string
    {
        return 'Sign · '.$this->record->number;
    }

    protected function signingAgreement(): Agreement
    {
        return $this->record->refresh();
    }

    protected function signingChannel(): SignatureChannel
    {
        return SignatureChannel::IpadCounter;
    }

    protected function signingStaff(): ?User
    {
        /** @var User|null */
        return auth()->user();
    }

    public function pdfUrl(): ?string
    {
        $document = $this->record->refresh()->document;

        return $document ? DocumentController::url($document) : null;
    }

    public function closeUrl(): string
    {
        return AgreementResource::getUrl('view', ['record' => $this->record]);
    }
}
