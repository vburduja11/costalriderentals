<?php

namespace App\Domain\Inspections;

use App\Domain\Agreements\AgreementSnapshot;
use App\Domain\Agreements\SignatureVault;
use App\Domain\Documents\DocumentStore;
use App\Domain\Settings\Policy;
use App\Enums\PhotoAngle;
use App\Enums\SignatureRole;
use App\Models\Document;
use App\Models\Inspection;
use App\Models\InspectionItem;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Paper page 3 "Vehicle inspection" as a PDF, one per pickup and per return (spec I7):
 * type, date, mileage, vehicle strip, 15 checks, damage marks with photos, 14 condition areas,
 * reconditioning total, customer and dealer signatures (items 37–43).
 */
final class InspectionPdf
{
    public function __construct(
        private AgreementSnapshot $snapshot,
        private SignatureVault $signatures,
        private InspectionPhotos $photos,
        private DocumentStore $documents,
        private ReturnCharges $charges,
    ) {}

    /** @return array<string, mixed> */
    public function viewData(Inspection $inspection): array
    {
        $inspection->loadMissing(['reservation.customer', 'vehicle.vehicleClass', 'results.item', 'damages.photos', 'photos', 'signatures', 'performer']);
        $renter = $inspection->signature(SignatureRole::Renter);
        $thumb = fn ($photo) => $photo ? 'data:image/jpeg;base64,'.base64_encode($this->photos->read($photo)) : null;
        $results = $inspection->results->keyBy(fn ($r) => $r->item->key);

        return [
            'inspection' => $inspection,
            'business' => $this->snapshot->business(),
            'vehicle' => $inspection->vehicle,
            'checks' => InspectionItem::query()->checks()->get()->map(fn ($i) => ['label' => $i->label, 'result' => $results[$i->key] ?? null]),
            'conditions' => InspectionItem::query()->conditions()->get()->map(fn ($i) => ['label' => $i->label, 'result' => $results[$i->key] ?? null]),
            'walkaround' => collect(PhotoAngle::required())->map(fn (PhotoAngle $a) => ['label' => $a->label(), 'src' => $thumb($inspection->photoFor($a)), 'compare' => $inspection->photoFor($a)?->compare_result]),
            'damages' => $inspection->damages->map(fn ($d) => ['damage' => $d, 'src' => $thumb($d->photos->first())]),
            'renterSignature' => $renter,
            'renterSignatureImage' => $renter?->image_path ? $this->signatures->dataUrl($renter->image_path) : null,
            'staffSignature' => $inspection->signature(SignatureRole::Staff),
            'compare' => $inspection->isReturn() ? $this->charges->for($inspection) : null,
            'milesApproved' => app(Policy::class)->isRuleApproved(15),
            'tz' => (string) config('app.timezone'),
        ];
    }

    public function render(Inspection $inspection): string
    {
        return (string) Pdf::loadView('pdf.inspection', $this->viewData($inspection))->setPaper('letter')->output();
    }

    public function generate(Inspection $inspection, ?int $userId = null): Document
    {
        $number = $inspection->reservation->number.'-'.($inspection->isReturn() ? 'IN' : 'OUT');
        $document = $this->documents->save($inspection, $inspection->type->documentType(), $this->render($inspection), $number, $userId);
        $inspection->forceFill(['document_id' => $document->id])->saveQuietly();

        return $document;
    }
}
