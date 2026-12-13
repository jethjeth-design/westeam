<?php

namespace App\Http\Controllers\Supplier;

use App\Http\Controllers\Controller;
use App\Services\ActivityLogService;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class SupplierProfileController extends Controller
{
    /**
     * Show supplier business profile.
     */
    public function edit(): RedirectResponse
    {
        return redirect()->route('supplier.settings');
    }

    /**
     * Update supplier business profile.
     */
    public function update(Request $request): RedirectResponse
    {
        $user = Auth::user();

        if (! $user || $user->role !== 'supplier') {
            abort(403);
        }

        $validated = $request->validate([
            'business_name' => [
                'required',
                'string',
                'max:255',
            ],

            'description' => [
                'nullable',
                'string',
            ],

            'contact_number' => [
                'nullable',
                'string',
                'max:30',
            ],

            'address' => [
                'nullable',
                'string',
                'max:500',
            ],

            'profile_picture' => [
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:2048',
            ],

            'supplier_category_ids' => [
                'nullable',
                'array',
            ],

            'supplier_category_ids.*' => [
                'integer',
                'exists:supplier_categories,id',
            ],

            'cover_photo' => [
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:3072',
            ],

            'years_of_experience' => [
                'nullable',
                'integer',
                'min:0',
                'max:100',
            ],

            'facebook_page' => [
                'nullable',
                'string',
                'max:255',
            ],
        ]);

        /*
        |--------------------------------------------------------------------------
        | Get existing profile or create it
        |--------------------------------------------------------------------------
        */

        $profile = $user->supplierProfile()->firstOrCreate(
            [
                'user_id' => $user->id,
            ],
            [
                'status' => 'pending',
            ]
        );

        $wasApproved = $profile->status === 'approved';
        $wasRejected = $profile->status === 'rejected';

        /*
        |--------------------------------------------------------------------------
        | Profile Picture
        |--------------------------------------------------------------------------
        */

        $profilePicture = $profile->profile_picture;

        if ($request->hasFile('profile_picture')) {
            if ($profilePicture) {
                Storage::disk('public')->delete($profilePicture);
            }

            $profilePicture = $request
                ->file('profile_picture')
                ->store('supplier-profiles', 'public');
        }

        /*
        |--------------------------------------------------------------------------
        | Cover Photo
        |--------------------------------------------------------------------------
        */

        $coverPhoto = $profile->cover_photo;

        if ($request->hasFile('cover_photo')) {
            if ($coverPhoto) {
                Storage::disk('public')->delete($coverPhoto);
            }

            $coverPhoto = $request
                ->file('cover_photo')
                ->store('supplier-covers', 'public');
        }

        /*
        |--------------------------------------------------------------------------
        | Update Profile
        |--------------------------------------------------------------------------
        */

        $profileData = [
            'business_name' => $validated['business_name'],
            'description' => $validated['description'] ?? null,
            'contact_number' => $validated['contact_number'] ?? null,
            'address' => $validated['address'] ?? null,
            'profile_picture' => $profilePicture,
            'cover_photo' => $coverPhoto,
            'years_of_experience' => $validated['years_of_experience'] ?? null,
            'facebook_page' => $validated['facebook_page'] ?? null,
        ];

        // Approved profiles stay approved on normal edits; pending and rejected profiles require admin review.
        if (! $wasApproved) {
            $profileData['status'] = 'pending';

            if ($wasRejected) {
                $profileData['rejection_reason'] = null;
            }
        }

        $profile->update($profileData);

        /*
        |--------------------------------------------------------------------------
        | Update Categories
        |--------------------------------------------------------------------------
        */

        $profile->categories()->sync(
            $validated['supplier_category_ids'] ?? []
        );

        ActivityLogService::log(
            activityType: 'profile_updated',
            description: "Updated Event Partner business profile '{$profile->business_name}' (status: {$profile->status}).",
            user: $user,
            request: $request,
            metadata: [
                'supplier_profile_id' => $profile->id,
                'status' => $profile->status,
            ]
        );

        if ($wasApproved) {
            return redirect()
                ->route('supplier.settings')
                ->with(
                    'success',
                    'Your business profile has been updated.'
                );
        }

        $user->setRelation('supplierProfile', $profile->fresh());

        // Notify admin that pending/rejected supplier updated profile and awaits review
        NotificationService::notifyAdminSupplierProfileUpdated($user);

        return redirect()
            ->route('supplier.settings')
            ->with(
                'success',
                'Your profile has been submitted for review.'
            );
    }
}
