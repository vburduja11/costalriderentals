<?php

namespace App\Domain\Agreements;

use App\Domain\Documents\DocumentNotReady;
use App\Domain\Documents\DocumentStore;
use App\Domain\Inspections\InspectionPhotos;
use App\Enums\DocumentType;
use App\Enums\InspectionStatus;
use App\Enums\PhotoAngle;
use App\Enums\SignatureRole;
use App\Models\Agreement;
use App\Models\Document;
use App\Models\Inspection;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\File;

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
        private InspectionPhotos $photos,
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
            'handover' => $this->handover($agreement),
            'accentBar' => self::accentBar(),
        ];
    }

    /**
     * A term's legal text split for print: the lead-in, the numbered "1.)" or lettered "(a)" items,
     * and any text after the last item (e.g. "IN NO EVENT SHALL…").
     *
     * @return array{intro: string, items: list<array{0: string, 1: string}>, outro: string}
     */
    public static function termParts(string $body): array
    {
        $chunks = preg_split('/(?:^|\s)(\d{1,2}\.\)|\(\d{1,2}\)|\([a-h]\))\s+/u', $body, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($chunks === false || count($chunks) < 4) {
            return ['intro' => trim($body), 'items' => [], 'outro' => ''];
        }
        $intro = trim((string) array_shift($chunks));
        $items = [];
        while ($chunks !== []) {
            $marker = trim((string) array_shift($chunks), '().');
            $items[] = [$marker, trim((string) array_shift($chunks))];
        }
        // The last item ends at its first sentence; what follows is closing text.
        $outro = '';
        $last = count($items) - 1;
        if (preg_match('/^(.*?[.;])\s+([A-Z].*)$/su', $items[$last][1], $m) === 1) {
            $items[$last][1] = $m[1];
            $outro = $m[2];
        }

        return ['intro' => $intro, 'items' => $items, 'outro' => $outro];
    }

    /** The navy → teal → aqua bar across the top of each page (dompdf has no CSS gradients). */
    public static function accentBar(): string
    {
        static $url = null;
        if ($url !== null) {
            return $url;
        }
        $w = 612;
        $img = imagecreatetruecolor($w, 5);
        // Navy until 0%, teal at 60%, aqua at 100%.
        $navy = [7, 28, 61];
        $teal = [0, 143, 165];
        $aqua = [66, 199, 213];
        $mix = fn (int $a, int $b, float $k): int => max(0, min(255, (int) round($a + ($b - $a) * $k)));
        for ($x = 0; $x < $w; $x++) {
            $t = $x / ($w - 1);
            [$from, $to, $k] = $t <= 0.6 ? [$navy, $teal, $t / 0.6] : [$teal, $aqua, ($t - 0.6) / 0.4];
            $color = (int) imagecolorallocate($img, $mix($from[0], $to[0], $k), $mix($from[1], $to[1], $k), $mix($from[2], $to[2], $k));
            imageline($img, $x, 0, $x, 4, $color);
        }
        ob_start();
        imagepng($img);

        return $url = 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    /**
     * The car's condition at pickup and at return, from the finished iPad inspections: mileage, fuel,
     * the 8 walk-around photos and damage marks. Each inspection is signed on its own record, so this
     * page sits outside the agreement's content hash and fills in as the rental goes on.
     *
     * @return list<array<string, mixed>>
     */
    private function handover(Agreement $agreement): array
    {
        $thumb = fn ($photo) => $photo ? $this->photos->thumbDataUrl($photo) : null;

        return array_values($agreement->reservation->inspections()
            ->where('status', InspectionStatus::Completed)->with(['photos', 'damages.photos', 'performer', 'signatures'])
            ->orderBy('completed_at')->get()
            ->map(fn (Inspection $i) => [
                'inspection' => $i,
                'title' => $i->isReturn() ? 'At return' : 'At pickup',
                'renter' => $i->signature(SignatureRole::Renter),
                'photos' => collect(PhotoAngle::required())->map(fn (PhotoAngle $a) => ['label' => $a->label(), 'src' => $thumb($i->photoFor($a))])->all(),
                'damages' => $i->damages->map(fn ($d) => ['damage' => $d, 'src' => $thumb($d->photos->first())])->all(),
            ])->all());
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

        // dompdf caches the embedded Figma fonts here (Inter, Plus Jakarta Sans, IBM Plex Mono, Lobster Two).
        File::ensureDirectoryExists(storage_path('fonts'));
        $pdf = Pdf::loadView('pdf.agreement', $data)->setPaper('letter')->setOption('isFontSubsettingEnabled', true);
        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        // Doc / Footer right: "Page X of Y" (dompdf fills in the placeholders after layout).
        $metrics = $dompdf->getFontMetrics();
        $font = (string) ($metrics->getFont('Inter', 'bold') ?? $metrics->getFont('DejaVu Sans'));
        $dompdf->getCanvas()->page_text(538, 771, 'Page {PAGE_NUM} of {PAGE_COUNT}', $font, 5.8, [0.357, 0.42, 0.498]);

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
