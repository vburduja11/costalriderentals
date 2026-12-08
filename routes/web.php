<?php

use App\Http\Controllers\Admin\DocumentController;
use App\Http\Controllers\Admin\DocumentForController;
use App\Http\Controllers\Admin\InspectionPhotoController;
use App\Http\Controllers\Admin\LicenseImageController;
use App\Http\Controllers\Site\BookingConfirmation;
use App\Http\Controllers\Site\CustomerDocumentController;
use App\Http\Controllers\Site\FleetController;
use App\Http\Controllers\Site\HomeController;
use App\Http\Controllers\Site\ManagePaymentReturn;
use App\Http\Controllers\Site\PageController;
use App\Http\Controllers\Site\SitemapController;
use App\Http\Controllers\Stripe\WebhookController;
use App\Livewire\Booking\DriversStep;
use App\Livewire\Booking\ExtrasStep;
use App\Livewire\Booking\PaymentStep;
use App\Livewire\Booking\ReviewStep;
use App\Livewire\Booking\SearchStep;
use App\Livewire\Manage\FindBooking;
use App\Livewire\Manage\ManageBooking;
use App\Livewire\Site\SignAgreementOnline;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/cars', [FleetController::class, 'index'])->name('cars.index');
Route::get('/cars/{slug}', [FleetController::class, 'show'])->name('cars.show');
Route::get('/about', [PageController::class, 'about'])->name('about');
Route::get('/faq', [PageController::class, 'faq'])->name('faq');
Route::get('/contact', [PageController::class, 'contact'])->name('contact');
Route::get('/rental-terms', [PageController::class, 'terms'])->name('legal.terms');
Route::get('/privacy-policy', [PageController::class, 'privacy'])->name('legal.privacy');
Route::get('/cancellation-policy', [PageController::class, 'cancellation'])->name('legal.cancellation');
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('/robots.txt', fn () => response("User-agent: *\nDisallow: /admin\nDisallow: /book/\n\nSitemap: ".route('sitemap')."\n", 200, ['Content-Type' => 'text/plain']))->name('robots');

// Booking steps 1–4 (spec I5). The hold's public id (a ULID) is the only key in the address.
Route::get('/book', SearchStep::class)->name('book');
Route::middleware('throttle:60,1')->prefix('/book/{hold:public_id}')->group(function () {
    Route::get('/extras', ExtrasStep::class)->name('book.extras');
    Route::get('/drivers', DriversStep::class)->name('book.drivers');
    Route::get('/review', ReviewStep::class)->name('book.review');
    Route::get('/payment', PaymentStep::class)->name('book.payment');
});

// Stripe returns the customer here; the page checks the payment with Stripe itself.
Route::get('/book/confirmation/{reservation:public_id}', BookingConfirmation::class)
    ->middleware('throttle:60,1')->name('book.confirmation');

// Manage My Booking (spec I5): 6-digit code by email, or a signed link from an email. No accounts.
Route::get('/manage', FindBooking::class)->middleware('throttle:30,1')->name('manage');
Route::get('/manage/{reservation:public_id}', ManageBooking::class)->middleware('throttle:60,1')->name('manage.show');
Route::get('/manage/{reservation:public_id}/paid', ManagePaymentReturn::class)->middleware('throttle:30,1')->name('manage.paid');

Route::post('/stripe/webhook', WebhookController::class)->middleware('throttle:600,1')->name('stripe.webhook');

// Staff-only license photos: signed for 30 seconds, permission-checked and logged on every view.
Route::get('/admin/license-images/{image}', LicenseImageController::class)
    ->middleware(['signed', 'throttle:license-images'])->name('admin.license-image');

// Staff PDFs: signed for 10 minutes and permission-checked.
Route::get('/admin/documents/{document:public_id}', DocumentController::class)
    ->middleware(['signed', 'throttle:documents'])->name('admin.document');
Route::get('/admin/document-for/{type}/{id}', DocumentForController::class)
    ->whereNumber('id')->middleware(['signed', 'throttle:documents'])->name('admin.document.for');
Route::get('/admin/inspection-photos/{photo}', InspectionPhotoController::class)
    ->middleware(['signed', 'throttle:inspection-photos'])->name('admin.inspection-photo');

// The renter's own copies and online signing: signed links only (no accounts).
Route::get('/documents/{document:public_id}', CustomerDocumentController::class)
    ->middleware(['signed', 'throttle:30,1'])->name('documents.show');
Route::get('/agreements/{agreement:public_id}/sign', SignAgreementOnline::class)
    ->middleware(['signed', 'throttle:30,1'])->name('agreements.sign');
