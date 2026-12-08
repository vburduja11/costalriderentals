<?php

namespace App\Http\Controllers\Site;

use App\Domain\Documents\DocumentStore;
use App\Http\Controllers\Admin\DocumentController;
use App\Http\Controllers\Controller;
use App\Models\Document;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/** The renter's copy of a document, by signed link only (emails, signing page, Manage My Booking). */
final class CustomerDocumentController extends Controller
{
    public static function url(Document $document, int $days = 30): string
    {
        return URL::temporarySignedRoute('documents.show', now()->addDays($days), ['document' => $document->public_id]);
    }

    public function __invoke(Document $document, DocumentStore $store): Response
    {
        return DocumentController::pdf($store->read($document), $document->filename());
    }
}
