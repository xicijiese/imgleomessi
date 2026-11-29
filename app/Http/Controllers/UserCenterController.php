<?php

namespace App\Http\Controllers;

use App\Services\UserCenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UserCenterController extends Controller
{
    public function show(Request $request, UserCenter $center): Response
    {
        return Inertia::render('Me/Show', [
            'me' => $center->overview($request->user()),
        ]);
    }

    public function updatePublicProfile(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'profile_version' => app(\App\Services\UserProfileUpdates::class)->versionRules(),
            'profile_public' => ['required', 'boolean'],
            'profile_bio' => ['nullable', 'string', 'max:240'],
        ]);

        try {
            app(\App\Services\UserProfileUpdates::class)->update($request->user(), isset($validated['profile_version']) ? (int) $validated['profile_version'] : null, function ($user) use ($validated): void {
                $user->fill(['profile_public' => (bool) $validated['profile_public'],
                    'profile_bio' => filled($validated['profile_bio'] ?? null) ? $validated['profile_bio'] : null]);
            });
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            if ($e->getStatusCode() !== 409 || $request->expectsJson()) throw $e;
            throw \Illuminate\Validation\ValidationException::withMessages(['profile_version' => $e->getMessage()]);
        }

        return redirect()->route('me.show', [], 303)->with('status', 'public-profile-updated');
    }
}
