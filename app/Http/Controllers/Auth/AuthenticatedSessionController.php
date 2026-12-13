<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\BookingIntentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    public function __construct(
        protected BookingIntentService $bookingIntentService
    ) {}

    /**
     * Display the login view.
     */
    public function create(Request $request): Response
    {
        $bookingItem = $this->bookingIntentService->resolvePendingBookingItem($request);

        return Inertia::render('Auth/Login', [
            'canResetPassword' => Route::has('password.request'),
            'status' => session('status'),
            'lockout' => $request->session()->get('login_lockout'),
            'bookingItem' => $bookingItem,
            'bookingPackage' => ($bookingItem && $bookingItem['type'] === 'package') ? $bookingItem : null,
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        $user = $request->user();

        $this->bookingIntentService->resolvePendingBookingItem($request);
        $this->bookingIntentService->forgetCustomerIntendedForNonCustomer($request, $user?->role);

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
