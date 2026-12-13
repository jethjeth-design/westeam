<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\User;
use App\Services\ActivityLogService;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('Profile/Edit', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => session('status'),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->role !== 'customer' && ($request->hasFile('avatar') || $request->boolean('remove_avatar'))) {
            abort(403, 'Only customers can update customer profile pictures.');
        }

        $validated = $request->validated();

        $user->fill([
            'name' => $validated['name'],
            'email' => $validated['email'],
        ]);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        if ($user->role === 'customer') {
            if ($request->hasFile('avatar')) {
                $this->deleteLocalAvatar($user);
                $user->avatar = $request->file('avatar')->store('avatars', 'public');
            } elseif ($request->boolean('remove_avatar')) {
                $this->deleteLocalAvatar($user);
                $user->avatar = null;
            }
        }

        $user->save();

        ActivityLogService::log(
            activityType: 'profile_updated',
            description: ActivityLogService::roleLabel($user->role)." {$user->name} updated their account profile.",
            user: $user,
            request: $request
        );

        // Redirect the user to the appropriate settings page based on their role
        if ($user->role === 'supplier') {
            return Redirect::route('supplier.settings');
        }

        if ($user->role === 'customer') {
            return Redirect::route('profile.edit');
        }

        if ($user->role === 'admin') {
            return Redirect::route('profile.edit');
        }

        // Fallback
        return Redirect::route('profile.edit');
    }

    /**
     * Remove the authenticated customer's profile picture.
     */
    public function destroyAvatar(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->role !== 'customer') {
            abort(403, 'Only customers can remove customer profile pictures.');
        }

        $this->deleteLocalAvatar($user);
        $user->avatar = null;
        $user->save();

        ActivityLogService::log(
            activityType: 'profile_updated',
            description: ActivityLogService::roleLabel($user->role)." {$user->name} removed their profile picture.",
            user: $user,
            request: $request
        );

        return Redirect::route('profile.edit')->with('success', 'Profile picture removed.');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        if ($user->role === 'customer') {
            $this->deleteLocalAvatar($user);
        }

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }

    /**
     * Delete the user's locally stored avatar from public storage if present.
     */
    protected function deleteLocalAvatar(User $user): void
    {
        $path = $user->localAvatarPath();

        if ($path && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }
}
