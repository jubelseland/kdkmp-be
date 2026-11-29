<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Penjaga halaman dokumentasi API (config/api-docs.php).
 *
 * - Dimatikan: 404.
 * - Di luar environment local wajib Basic Auth; tanpa kredensial terkonfigurasi: 404.
 * - Di local, Basic Auth hanya diminta bila kredensial diisi.
 */
class RestrictApiDocsAccess
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $isLocal = app()->environment('local');

        abort_unless((bool) (config('api-docs.enabled') ?? $isLocal), 404);

        $username = (string) config('api-docs.username');
        $password = (string) config('api-docs.password');

        if ($username === '' || $password === '') {
            abort_unless($isLocal, 404);
        } elseif (! $this->hasValidCredentials($request, $username, $password)) {
            return response('Unauthorized', 401, ['WWW-Authenticate' => 'Basic realm="API Docs", charset="UTF-8"']);
        }

        $response = $next($request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    private function hasValidCredentials(Request $request, string $username, string $password): bool
    {
        $isUsernameValid = hash_equals($username, (string) $request->getUser());
        $isPasswordValid = hash_equals($password, (string) $request->getPassword());

        return $isUsernameValid && $isPasswordValid;
    }
}
