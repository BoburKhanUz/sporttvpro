<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function showLogin()
    {
        if (Auth::check()) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        // Ban shu yerda ham tekshiriladi: middleware'ning o'zi yetarli emas,
        // chunki u ban qilinganga sessiya va "remember" token berilganidan
        // KEYIN ishlaydi. Xabar umumiy — ban borligini oshkor qilmaymiz.
        $notBanned = fn ($query) => $query->whereNull('banned_at')->where('status', '!=', 'banned');

        if (Auth::attempt([...$credentials, $notBanned], $request->boolean('remember'))) {
            $request->session()->regenerate();

            return redirect()->intended(route('admin.dashboard'));
        }

        return back()->withErrors([
            'email' => __('The provided credentials do not match our records.'),
        ])->onlyInput('email');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}
