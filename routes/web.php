<?php

use App\Http\Controllers\Site\FleetController;
use App\Http\Controllers\Site\HomeController;
use App\Http\Controllers\Site\SitemapController;
use App\Livewire\Booking\DriversStep;
use App\Livewire\Booking\ExtrasStep;
use App\Livewire\Booking\ReviewStep;
use App\Livewire\Booking\SearchStep;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/cars', [FleetController::class, 'index'])->name('cars.index');
Route::get('/cars/{slug}', [FleetController::class, 'show'])->name('cars.show');
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('/robots.txt', fn () => response("User-agent: *\nDisallow: /admin\nDisallow: /book/\n\nSitemap: ".route('sitemap')."\n", 200, ['Content-Type' => 'text/plain']))->name('robots');

// Booking steps 1–4 (spec I5). The hold's public id (a ULID) is the only key in the address.
Route::get('/book', SearchStep::class)->name('book');
Route::middleware('throttle:60,1')->prefix('/book/{hold:public_id}')->group(function () {
    Route::get('/extras', ExtrasStep::class)->name('book.extras');
    Route::get('/drivers', DriversStep::class)->name('book.drivers');
    Route::get('/review', ReviewStep::class)->name('book.review');
});
