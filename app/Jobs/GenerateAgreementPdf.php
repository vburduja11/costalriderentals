<?php

namespace App\Jobs;

use App\Domain\Agreements\AgreementPdf;
use App\Models\Agreement;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Builds the signed agreement PDF after signing or countersigning (spec I7: queued). */
class GenerateAgreementPdf implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $agreementId, public ?int $userId = null) {}

    public function handle(AgreementPdf $pdf): void
    {
        $pdf->generate(Agreement::query()->findOrFail($this->agreementId), $this->userId);
    }
}
