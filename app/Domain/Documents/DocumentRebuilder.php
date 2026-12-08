<?php

namespace App\Domain\Documents;

use App\Domain\Agreements\AgreementPdf;
use App\Domain\Inspections\InspectionPdf;
use App\Enums\DocumentType;
use App\Models\Agreement;
use App\Models\Document;
use App\Models\Inspection;
use RuntimeException;

/** Prints a saved document again from its record (agreement, inspection or money paper), e.g. when the file is missing. */
final class DocumentRebuilder
{
    public function bytes(Document $document): string
    {
        $owner = $document->documentable ?? throw new RuntimeException("The record behind document {$document->public_id} no longer exists.");

        return match (true) {
            $document->type === DocumentType::Agreement && $owner instanceof Agreement => app(AgreementPdf::class)->render($owner),
            in_array($document->type, [DocumentType::InspectionPickup, DocumentType::InspectionReturn], true) && $owner instanceof Inspection => app(InspectionPdf::class)->render($owner),
            in_array($document->type, MoneyDocuments::TYPES, true) => ($docs = app(MoneyDocuments::class))->render($docs->spec($document->type, $owner)),
            default => throw new RuntimeException("Cannot print a {$document->type->value} document again."),
        };
    }
}
