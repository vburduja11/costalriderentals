<?php

namespace App\Jobs;

use App\Domain\Agreements\AgreementCopies;
use App\Domain\Agreements\AgreementPdf;
use App\Models\Agreement;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Builds the signed agreement PDF after signing or countersigning (spec I7: queued). */
class GenerateAgreementPdf implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @param  ?string  $copies  'pickup' or 'return': email the new PDF to the renter and the office */
    public function __construct(public int $agreementId, public ?int $userId = null, public ?string $copies = null) {}

    public function handle(AgreementPdf $pdf): void
    {
        $agreement = Agreement::query()->findOrFail($this->agreementId);
        $pdf->generate($agreement, $this->userId);
        if ($this->copies !== null && $agreement->isSigned()) {
            AgreementCopies::send($agreement, $this->copies);
        }
    }
}
