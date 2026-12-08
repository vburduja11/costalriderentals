<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Inspections\InspectionPhotos;
use App\Enums\StaffPermission;
use App\Http\Controllers\Controller;
use App\Models\InspectionPhoto;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Inspection photos from the private disk: signed 10-minute link plus a staff permission check. */
final class InspectionPhotoController extends Controller
{
    public function __invoke(Request $request, InspectionPhoto $photo, InspectionPhotos $photos): Response
    {
        abort_unless((bool) $request->user()?->can(StaffPermission::ManageBookings->value), 403);

        return response($photos->read($photo), 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'no-store, private, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
