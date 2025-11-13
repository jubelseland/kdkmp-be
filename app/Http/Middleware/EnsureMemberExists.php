<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureMemberExists
{
  /**
   * Handle an incoming request.
   *
   * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
   */
  public function handle(Request $request, Closure $next): Response
  {
    $user = $request->user();

    // Check if user is authenticated
    if (!$user) {
      return response()->json([
        'success' => false,
        'message' => 'User tidak terautentikasi',
      ], 401);
    }

    // Check if user has member data
    $member = $user->member;

    if (!$member) {
      return response()->json([
        'success' => false,
        'message' => 'Data anggota tidak ditemukan. Silakan lengkapi data anggota terlebih dahulu.',
      ], 404);
    }

    // Inject member into request attributes for easy access in controllers
    $request->attributes->set('member', $member);

    return $next($request);
  }
}

