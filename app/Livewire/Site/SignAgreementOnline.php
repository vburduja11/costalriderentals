<?php

namespace App\Livewire\Site;

use App\Domain\Agreements\Actions\SendAgreementForSignature;
use App\Domain\Settings\Policy;
use App\Enums\AgreementStatus;
use App\Enums\ReservationStatus;
use App\Enums\SignatureChannel;
use App\Http\Controllers\Site\CustomerDocumentController;
use App\Livewire\Concerns\SignsAgreement;
use App\Models\Agreement;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Online signing from the emailed link (signed URL; no account). Policy 24 can turn it off.
 * The first visit marks the agreement opened ("Opened, not signed" for staff).
 */
class SignAgreementOnline extends Component
{
    use SignsAgreement;

    #[Locked]
    public int $agreementId;

    public function mount(Agreement $agreement): void
    {
        abort_unless(SendAgreementForSignature::onlineSigningAllowed(app(Policy::class)), 404);
        abort_if($agreement->status === AgreementStatus::Voided, 410, 'This agreement was replaced. Please use the newest link we sent you.');
        abort_unless(in_array($agreement->reservation->status, [ReservationStatus::Confirmed, ReservationStatus::CheckedOut], true), 410, 'This booking is no longer active.');

        $this->agreementId = $agreement->id;
        if ($agreement->opened_at === null && $agreement->isOpen()) {
            $agreement->update(['opened_at' => now()]);
        }
        $this->startSigning();
    }

    protected function signingAgreement(): Agreement
    {
        return Agreement::with(['reservation.customer', 'reservation.vehicle', 'reservation.vehicleClass', 'template', 'document'])->findOrFail($this->agreementId);
    }

    protected function signingChannel(): SignatureChannel
    {
        return SignatureChannel::Online;
    }

    protected function signingStaff(): ?User
    {
        return null;
    }

    public function render(): View
    {
        $agreement = $this->signingAgreement();

        return view('livewire.site.sign-agreement-online', [
            'agreement' => $agreement,
            'pdfUrl' => $agreement->document ? CustomerDocumentController::url($agreement->document) : null,
        ])->layout('components.site.layout', ['title' => 'Sign your rental agreement', 'step' => 6]); // checkout step 6, "Agreement"
    }
}
