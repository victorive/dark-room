<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser hardening: scripts need the per-request nonce Vite adds, and images may only come from
 * the image provider's signed URLs.
 */
final class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        Vite::useCspNonce();

        $response = $next($request);

        $headers = [
            'Content-Security-Policy' => $this->contentSecurityPolicy(),
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
        ];

        if (app()->isProduction()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        $response->headers->add($headers);

        return $response;
    }

    private function contentSecurityPolicy(): string
    {
        $nonce = Vite::cspNonce();
        $pixelforge = parse_url((string) config('pixelforge.base_url'), PHP_URL_SCHEME).'://'.parse_url((string) config('pixelforge.base_url'), PHP_URL_HOST);

        $script = ["'self'", "'nonce-{$nonce}'"];
        $connect = ["'self'"];

        // Vite's dev server serves scripts and hot updates from its own origin.
        if (Vite::isRunningHot()) {
            $hot = rtrim((string) file_get_contents(Vite::hotFile()));
            $script[] = $hot;
            $connect[] = $hot;
            $connect[] = str_replace(['http://', 'https://'], ['ws://', 'wss://'], $hot);
        }

        return implode('; ', [
            "default-src 'self'",
            'script-src '.implode(' ', $script),
            // Vue binds style attributes at runtime; style injection cannot execute code.
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: {$pixelforge}",
            "font-src 'self' data:",
            'connect-src '.implode(' ', $connect),
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);
    }
}
