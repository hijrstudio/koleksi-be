<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gerbang CMS / API admin, dipasang setelah `auth` / `auth:sanctum`. Dicek di SETIAP request,
 * jadi user yang dinonaktifkan atau dicabut grupnya langsung kehilangan akses (tidak menunggu logout).
 *
 * User dengan kata sandi sementara hanya boleh membuka halaman ganti kata sandi & logout.
 */
class EnsureCmsAccess
{
    /** Route yang tetap boleh dibuka selama kata sandi sementara belum diganti. */
    private const PASSWORD_CHANGE_ROUTES = ['account.password.edit', 'account.password.update', 'logout'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->canAccessCms()) {
            return $this->deny($request);
        }

        if ($user->must_change_password && ! $request->expectsJson() && ! $request->routeIs(self::PASSWORD_CHANGE_ROUTES)) {
            return redirect()->route('account.password.edit')
                ->with('warning', 'Ganti kata sandi sementara Anda terlebih dahulu sebelum memakai CMS.');
        }

        return $next($request);
    }

    private function deny(Request $request): Response
    {
        if ($request->expectsJson()) {
            // Token API milik user CMS yang sudah tidak berhak tidak perlu dipertahankan
            // (token member yang nyasar ke sini dibiarkan: tetap sah untuk API member).
            $user = $request->user();
            $token = $user instanceof User ? $user->currentAccessToken() : null;
            if ($token && method_exists($token, 'delete')) {
                $token->delete();
            }

            return response()->json(['message' => 'Akun ini tidak memiliki akses ke CMS.'], Response::HTTP_FORBIDDEN);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('signin')
            ->withErrors(['email' => 'Akun Anda dinonaktifkan atau tidak lagi memiliki akses ke CMS.']);
    }
}
