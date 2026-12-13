<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\BookingIntentService;
use App\Services\NotificationService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    public function __construct(
        protected BookingIntentService $bookingIntentService
    ) {}

    /**
     * Customer registration page.
     */
    public function create(Request $request): Response
    {
        $bookingItem = $this->bookingIntentService->resolvePendingBookingItem($request);

        return Inertia::render('Auth/Register', [
            'bookingItem' => $bookingItem,
            'bookingPackage' => ($bookingItem && $bookingItem['type'] === 'package') ? $bookingItem : null,
        ]);
    }

    /**
     * Customer registration.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => 'required|string|max:255',

            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                'unique:'.User::class,
            ],

            'password' => [
                'required',
                'confirmed',
                Rules\Password::defaults(),
            ],
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),

            // Default registration = customer
            'role' => 'customer',
        ]);

        event(new Registered($user));

        // Notify admin of new customer registration
        NotificationService::notifyAdminNewCustomer($user);

        ActivityLogService::log(
            activityType: 'account_registered',
            description: "Customer account registered ({$user->email}).",
            user: $user,
            request: $request
        );

        Auth::login($user);

        $this->bookingIntentService->resolvePendingBookingItem($request);

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /*
    |--------------------------------------------------------------------------
    | SUPPLIER REGISTRATION
    |--------------------------------------------------------------------------
    */

    /**
     * Supplier registration page.
     */
    public function supplierCreate(): Response
    {
        return Inertia::render('Auth/SupplierRegister');
    }

    /**
     * Supplier registration.
     *
     * @throws ValidationException
     */
    public function supplierStore(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => 'required|string|max:255',

            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                'unique:'.User::class,
            ],

            'password' => [
                'required',
                'confirmed',
                Rules\Password::defaults(),
            ],
        ]);

        /*
        |--------------------------------------------------------------------------
        | Create Supplier Account
        |--------------------------------------------------------------------------
        */

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'role' => 'supplier',
        ]);

        /*
        |--------------------------------------------------------------------------
        | Create Supplier Profile
        |--------------------------------------------------------------------------
        |
        | Create the profile ONLY ONCE.
        |
        */

        $user->supplierProfile()->create([
            'status' => 'pending',
            'rejection_reason' => null,
        ]);

        /*
        |--------------------------------------------------------------------------
        | Registered Event
        |--------------------------------------------------------------------------
        */

        event(new Registered($user));

        // Notify admin of new supplier registration
        NotificationService::notifyAdminNewSupplier($user);

        ActivityLogService::log(
            activityType: 'account_registered',
            description: "Event Partner account registered ({$user->email}).",
            user: $user,
            request: $request
        );

        /*
        |--------------------------------------------------------------------------
        | Login Supplier
        |--------------------------------------------------------------------------
        */

        Auth::login($user);

        /*
        |--------------------------------------------------------------------------
        | Redirect to Supplier Dashboard
        |--------------------------------------------------------------------------
        */

        return redirect()->route('supplier.dashboard');
    }
}
