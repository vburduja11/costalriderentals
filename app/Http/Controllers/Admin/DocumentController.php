<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Documents\DocumentStore;
use App\Enums\StaffPermission;
use App\Http\Controllers\Controller;
use App\Models\Document;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/** Staff download of a generated PDF: signed, expiring link plus a permission check (spec I7). */
final class DocumentController extends Controller
{
    public static function url(Document $document, bool $download = false): string
    {
        return URL::temporarySignedRoute('admin.document', now()->addMinutes(10), ['document' => $document->public_id] + ($download ? ['download' => 1] : []));
    }

    public function __invoke(Request $request, Document $document, DocumentStore $store): Response
    {
        abort_unless((bool) $request->user()?->can(StaffPermission::ManageBookings->value), 403);

        return self::pdf($store->read($document), $document->filename(), $request->boolean('download'));
    }

    public static function pdf(string $bytes, string $filename, bool $download = false): Response
    {
        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($download ? 'attachment' : 'inline').'; filename="'.$filename.'"',
            'Cache-Control' => 'no-store, private, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
