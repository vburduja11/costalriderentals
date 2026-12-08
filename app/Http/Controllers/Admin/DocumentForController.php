<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Documents\DocumentStore;
use App\Domain\Documents\MoneyDocuments;
use App\Enums\DocumentType;
use App\Enums\StaffPermission;
use App\Http\Controllers\Controller;
use App\Models\Deposit;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Reservation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Opens a money PDF of a record (a payment's receipt, a deposit's hold receipt, a refund's receipt,
 * the booking's confirmation), making it first if it was never made. Signed and permission-checked
 * like DocumentController.
 */
final class DocumentForController extends Controller
{
    /** @var array<string, class-string<Model>> */
    private const OWNERS = [
        'confirmation' => Reservation::class,
        'receipt' => Payment::class,
        'deposit_hold_receipt' => Deposit::class,
        'additional_charges_invoice' => Deposit::class,
        'deposit_release' => Deposit::class,
        'refund_receipt' => Refund::class,
    ];

    public static function url(DocumentType $type, Model $owner, bool $download = false): string
    {
        return URL::temporarySignedRoute('admin.document.for', now()->addMinutes(30),
            ['type' => $type->value, 'id' => $owner->getKey()] + ($download ? ['download' => 1] : []));
    }

    public function __invoke(Request $request, string $type, int $id, MoneyDocuments $documents, DocumentStore $store): Response
    {
        abort_unless((bool) $request->user()?->can(StaffPermission::ManageBookings->value), 403);
        $class = self::OWNERS[$type] ?? abort(404);
        $owner = $class::query()->findOrFail($id);
        $document = $documents->ensure(DocumentType::from($type), $owner, $request->user()->getKey());

        return DocumentController::pdf($store->read($document), $document->filename(), $request->boolean('download'));
    }
}
