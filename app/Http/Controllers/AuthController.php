<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function home(Request $request)
    {
        $user = $request->user();

        if ($user === null) {
            return redirect()->route('login');
        }

        return redirect()->route($this->stationRoute($user));
    }

    public function showLogin(Request $request)
    {
        return $request->user() ? $this->home($request) : view('auth.login');
    }

    public function login(LoginRequest $request)
    {
        $request->authenticate();
        $request->session()->regenerate();

        $user = $request->user();
        $user->update(['last_login_at' => now()]);

        return redirect()->intended(route($this->stationRoute($user)));
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function stationRoute(User $user): string
    {
        return match (true) {
            $user->can('report.daily') => 'dashboard',
            $user->can('pos.use') => 'pos.index',
            $user->can('dip.record') => 'tank.readings',
            $user->hasRole('System Admin') => 'variance.index',
            $user->can('sales.view') => 'sales.index',
            default => abort(403),
        };
    }
}
