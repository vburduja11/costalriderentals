<?php

namespace App\Domain\Agreements;

use App\Domain\Documents\DocumentNotReady;
use App\Domain\Documents\DocumentStore;
use App\Enums\DocumentType;
use App\Enums\SignatureRole;
use App\Models\Agreement;
use App\Models\Document;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * The 4-page rental agreement (Figma "Documents & PDFs" 01): details and charges,
 * terms 1–4, terms 5–10, sign-off. US Letter, built from the frozen snapshot once signed.
 *
 * Outside production, unapproved values print with the purple "Needs client approval" tag.
 * In production the PDF refuses to generate until the owner approves them (spec I7).
 */
final class AgreementPdf
{
    public function __construct(
        private AgreementView $view,
        private SignatureVault $signatures,
        private DocumentStore $documents,
    ) {}

    /** @return array<string, mixed> */
    public function viewData(Agreement $agreement): array
    {
        $agreement->loadMissing(['reservation', 'template', 'signatures', 'initials']);
        $renter = $agreement->signature(SignatureRole::Renter);
        $initials = $agreement->signatures->first(fn ($s) => $s->role === SignatureRole::Renter && $s->kind === 'initials');

        return [
            'agreement' => $agreement,
            'data' => $this->view->data($agreement),
            'terms' => $this->view->terms($agreement),
            'renterSignature' => $renter,
            'renterSignatureImage' => $renter?->image_path ? $this->signatures->dataUrl($renter->image_path) : null,
            'clerkSignature' => $agreement->signature(SignatureRole::Staff),
            'initials' => $agreement->initials->keyBy('term_key'),
            'initialsText' => $initials?->signer_name,
            'tz' => config('app.timezone'),
        ];
    }

    public function render(Agreement $agreement): string
    {
        $data = $this->viewData($agreement);
        if (app()->isProduction()) {
            $pending = AgreementView::pendingRules($data['data']);
            if ($pending !== [] || ! $agreement->template->isApproved()) {
                throw new DocumentNotReady('The agreement prints values the owner has not approved yet'
                    .($pending !== [] ? ' (rules '.implode(', ', $pending).')' : ' (agreement terms)').'.');
            }
        }

        $pdf = Pdf::loadView('pdf.agreement', $data)->setPaper('letter');
        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        // "Page X of Y" in the footer corner (dompdf fills in the placeholders after layout).
        $dompdf->getCanvas()->page_text(522, 763, 'Page {PAGE_NUM} of {PAGE_COUNT}', (string) $dompdf->getFontMetrics()->getFont('DejaVu Sans'), 6.6, [0.36, 0.42, 0.51]);

        return (string) $dompdf->output();
    }

    /** Render and keep the PDF; it becomes the agreement's document. */
    public function generate(Agreement $agreement, ?int $userId = null): Document
    {
        $document = $this->documents->save($agreement, DocumentType::Agreement, $this->render($agreement), $agreement->number, $userId);
        $agreement->forceFill(['document_id' => $document->id])->saveQuietly();

        return $document;
    }
}
