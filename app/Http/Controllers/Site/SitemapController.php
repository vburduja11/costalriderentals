<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\VehicleClass;
use Illuminate\Http\Response;

final class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $urls = [route('home'), route('cars.index'), route('about'), route('faq'), route('contact'), route('book'), route('legal.terms'), route('legal.privacy'), route('legal.cancellation')];
        foreach (VehicleClass::query()->bookable()->pluck('slug') as $slug) {
            $urls[] = route('cars.show', $slug);
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($urls as $url) {
            $xml .= '<url><loc>'.e($url).'</loc></url>';
        }

        return response($xml.'</urlset>', 200, ['Content-Type' => 'application/xml']);
    }
}
