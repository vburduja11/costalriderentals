<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Drivers\LicenseVault;
use App\Enums\StaffPermission;
use App\Http\Controllers\Controller;
use App\Models\LicenseImage;
use App\Models\LicenseImageView;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Streams one license photo to staff (spec I8): short-lived signed link, permission check,
 * a row in license_image_views every time, and no caching anywhere.
 */
final class LicenseImageController extends Controller
{
    public const SECONDS = 30;

    public static function url(LicenseImage $image): string
    {
        return URL::temporarySignedRoute('admin.license-image', now()->addSeconds(self::SECONDS), ['image' => $image->id]);
    }

    public function __invoke(Request $request, LicenseImage $image, LicenseVault $vault): Response
    {
        $user = $request->user();
        abort_unless($user !== null && $user->can(StaffPermission::ApproveDrivers->value), 403);
        abort_if($image->purged_at !== null, 410, 'This license image was deleted under the retention policy.');

        LicenseImageView::create([
            'license_image_id' => $image->id, 'user_id' => $user->id, 'viewed_at' => now(),
            'ip' => $request->ip(), 'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
        ]);

        return response($vault->read($image), 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Disposition' => 'inline; filename="license.jpg"',
            'Cache-Control' => 'no-store, private, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
