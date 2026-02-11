<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
  /**
   * Handle an incoming request.
   *
   * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
   */
  public function handle(Request $request, Closure $next): Response
  {
    $response = $next($request);

    // Strict-Transport-Security (HSTS)
    // Forces HTTPS for 1 year including all subdomains
    $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');

    // Content-Security-Policy (CSP)
    // Protects against XSS attacks by controlling resource loading
    $cspDirectives = [
      "default-src 'self'",
      "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdn.jsdelivr.net https://unpkg.com http://localhost:5173 http://127.0.0.1:5173 http://[::1]:5173",
      "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdn.jsdelivr.net https://fonts.bunny.net http://localhost:5173 http://127.0.0.1:5173 http://[::1]:5173",
      "font-src 'self' https://fonts.gstatic.com https://fonts.bunny.net data:",
      "img-src 'self' data: https: blob:",
      "connect-src 'self' https://fcm.googleapis.com https://firebaseinstallations.googleapis.com http://localhost:5173 http://127.0.0.1:5173 http://[::1]:5173 ws://localhost:5173 ws://127.0.0.1:5173 ws://[::1]:5173",
      "frame-src 'self'",
      "object-src 'none'",
      "base-uri 'self'",
      "form-action 'self'",
      "frame-ancestors 'self'",
    ];

    if (app()->environment('production')) {
      $cspDirectives[] = "upgrade-insecure-requests";
    }

    $csp = implode('; ', $cspDirectives);
    
    // Only set CSP header if NOT in local environment to avoid dev server blocking issues
    if (!app()->environment('local')) {
        $response->headers->set('Content-Security-Policy', $csp);
    }

    // X-Frame-Options
    // Prevents clickjacking by controlling iframe embedding
    $response->headers->set('X-Frame-Options', 'SAMEORIGIN');

    // X-Content-Type-Options
    // Prevents MIME type sniffing
    $response->headers->set('X-Content-Type-Options', 'nosniff');

    // Referrer-Policy
    // Controls how much referrer information is sent
    $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

    // Permissions-Policy
    // Controls which browser features can be used
    $permissions = implode(', ', [
      'geolocation=(self)',
      'microphone=()',
      'camera=()',
      'payment=(self)',
      'usb=()',
      'magnetometer=()',
      'gyroscope=()',
      'accelerometer=()'
    ]);
    $response->headers->set('Permissions-Policy', $permissions);

    // Additional security headers (bonus)
    // X-XSS-Protection (legacy but still useful for older browsers)
    $response->headers->set('X-XSS-Protection', '1; mode=block');

    // Remove X-Powered-By header to hide server information
    $response->headers->remove('X-Powered-By');

    return $response;
  }
}
