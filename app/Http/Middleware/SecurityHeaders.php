<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Spec I8 "Application security": a Content Security Policy that allows only our own domain, Stripe
 * (Payment Element) and Bunny Fonts (the free font CDN the site and admin use), plus HSTS on HTTPS and
 * the usual browser hardening headers. Livewire, Alpine and Filament need inline scripts and
 * 'unsafe-eval'; everything else is locked to 'self'.
 */
final class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $vite = Vite::isRunningHot() ? ' '.rtrim((string) file_get_contents(public_path('hot')), '/').' ws:'.' wss:' : '';
        // Uploaded photos (cars, extras) are linked from the public disk URL, which comes from APP_URL. If the
        // page is opened on another address (127.0.0.1 vs localhost, www vs bare domain), allow that origin too.
        $storage = $this->origin((string) config('filesystems.disks.public.url'));
        $images = $storage !== null && $storage !== $request->getSchemeAndHttpHost() ? ' '.$storage : '';

        $csp = implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://js.stripe.com https://*.js.stripe.com".$vite,
            "style-src 'self' 'unsafe-inline' https://fonts.bunny.net".$vite,
            "font-src 'self' data: https://fonts.bunny.net",
            "img-src 'self' data: blob: https://*.stripe.com".$images,
            "connect-src 'self' https://api.stripe.com".$vite,
            'frame-src https://js.stripe.com https://*.js.stripe.com https://hooks.stripe.com',
            "frame-ancestors 'self'",
            "form-action 'self'",
            "base-uri 'self'",
            "object-src 'none'",
        ]);

        $headers = [
            'Content-Security-Policy' => $csp,
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(self), microphone=(), geolocation=(), payment=(self "https://js.stripe.com")',
            'Cross-Origin-Opener-Policy' => 'same-origin-allow-popups',
        ];
        if ($request->isSecure()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }
        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }

    private function origin(string $url): ?string
    {
        $parts = parse_url($url);
        if (! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }
}
