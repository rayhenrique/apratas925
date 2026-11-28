<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();
        $request->session()->regenerate();

        /** @var User $user */
        $user = $request->user();

        return redirect()->to($this->resolveSafeRedirect($request, $user));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    private function resolveSafeRedirect(Request $request, User $user): string
    {
        $default = $user->isAdmin()
            ? route('admin.dashboard')
            : route('account.orders.index');

        $intended = $request->session()->pull('url.intended');

        if (! is_string($intended) || $intended === '') {
            return $default;
        }

        // Rejeita caracteres de controle, barras invertidas e prefixos protocol-relative (//)
        if (preg_match('/[\x00-\x1F\x7F\\\\]/', $intended) === 1 || str_starts_with($intended, '//')) {
            return $default;
        }

        $parsed = parse_url($intended);
        if ($parsed === false || isset($parsed['user']) || isset($parsed['pass'])) {
            return $default;
        }

        if (isset($parsed['scheme']) || isset($parsed['host']) || isset($parsed['port'])) {
            $scheme = isset($parsed['scheme']) ? strtolower($parsed['scheme']) : '';
            $host = isset($parsed['host']) ? strtolower($parsed['host']) : '';

            if (! in_array($scheme, ['http', 'https'], true) || $scheme !== strtolower($request->getScheme())) {
                return $default;
            }

            if ($host === '' || $host !== strtolower($request->getHost())) {
                return $default;
            }

            $intendedPort = isset($parsed['port'])
                ? (int) $parsed['port']
                : ($scheme === 'https' ? 443 : 80);

            if ($intendedPort !== (int) $request->getPort()) {
                return $default;
            }
        } elseif (! str_starts_with($intended, '/')) {
            return $default;
        }

        $path = $parsed['path'] ?? '/';
        if (! str_starts_with($path, '/')) {
            return $default;
        }

        $decodedPath = strtolower(rawurldecode($path));
        if (str_contains($decodedPath, '..') || str_contains($decodedPath, '\\')) {
            return $default;
        }

        if (! $user->isAdmin() && ($decodedPath === '/admin' || str_starts_with($decodedPath, '/admin/'))) {
            return $default;
        }

        $normalized = $path;
        if (isset($parsed['query']) && $parsed['query'] !== '') {
            $normalized .= '?'.$parsed['query'];
        }
        if (isset($parsed['fragment']) && $parsed['fragment'] !== '') {
            $normalized .= '#'.$parsed['fragment'];
        }

        return $normalized;
    }
}
