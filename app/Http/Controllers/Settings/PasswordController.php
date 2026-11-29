<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\PublicHomepage;
use App\Services\UserCenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class PasswordController extends Controller
{
    /**
     * Show the user's password settings page.
     */
    public function edit(Request $request, PublicHomepage $homepage, UserCenter $center): Response
    {
        return Inertia::render('settings/Password', [
            'settingsShell' => $homepage->shell(),
            'settingsCenter' => $center->shell($request->user()),
        ]);
    }

    /**
     * Update the user's password.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', Password::defaults(), new \App\Rules\PasswordByteLimit, 'confirmed'],
        ]);

        app(\App\Services\AccountCredentials::class)->change($request->user(), $validated['password']);
        \Illuminate\Support\Facades\Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', '密码已更新，所有设备已退出，请使用新密码重新登录。');
    }
}
