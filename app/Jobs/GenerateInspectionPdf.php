<?php

namespace App\Jobs;

use App\Domain\Inspections\InspectionPdf;
use App\Models\Inspection;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Builds the pickup or return inspection report after it is finished (spec I7: queued). */
class GenerateInspectionPdf implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $inspectionId, public ?int $userId = null) {}

    public function handle(InspectionPdf $pdf): void
    {
        $pdf->generate(Inspection::query()->findOrFail($this->inspectionId), $this->userId);
    }
}
