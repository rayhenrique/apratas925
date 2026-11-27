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

        if (! is_string($intended) || $intended === '' || str_starts_with($intended, '//')) {
            return $default;
        }

        $parsed = parse_url($intended);
        if ($parsed === false) {
            return $default;
        }

        if (isset($parsed['host']) && strcasecmp($parsed['host'], $request->getHost()) !== 0) {
            return $default;
        }

        $path = $parsed['path'] ?? '/';
        if (! $user->isAdmin() && ($path === '/admin' || str_starts_with($path, '/admin/'))) {
            return $default;
        }

        return $intended;
    }
}
