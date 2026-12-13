<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Supplier\CalendarController;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\BookingIntentService;
use App\Services\LoginAttemptService;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class GoogleAuthController extends Controller
{
    public function __construct(
        protected BookingIntentService $bookingIntentService
    ) {}

    /**
     * Redirect the user to Google OAuth consent screen.
     */
    public function redirect(Request $request): RedirectResponse
    {
        $role = $request->query('role');

        if (LoginAttemptService::isGoogleIpLocked($request->ip())) {
            $seconds = LoginAttemptService::googleIpSecondsRemaining($request->ip());
            $lockedUntil = LoginAttemptService::googleIpLockedUntil($request->ip());

            ActivityLogService::recordFailedLogin(
                user: null,
                email: null,
                request: $request,
                isLockout: true,
                authMethod: 'google',
                lockedUntil: $lockedUntil?->toIso8601String()
            );

            return $this->redirectWithLockout(
                $request,
                $this->resolveFailureRedirectRoute(is_string($role) ? $role : null),
                $seconds,
                $lockedUntil
            );
        }

        if (is_string($role) && in_array($role, ['customer', 'supplier'], true)) {
            $request->session()->put('oauth_intended_role', $role);
        } else {
            $request->session()->forget('oauth_intended_role');
        }

        if ($role !== 'supplier') {
            $this->bookingIntentService->resolvePendingBookingItem($request);
        }

        return Socialite::driver('google')->redirect();
    }

    /**
     * Handle the Google OAuth callback.
     */
    public function callback(Request $request): RedirectResponse
    {
        if ($request->session()->has('google_calendar_connect')) {
            return app(CalendarController::class)->callback($request);
        }

        $intendedRole = $request->session()->get('oauth_intended_role');
        $failureRoute = $this->resolveFailureRedirectRoute(is_string($intendedRole) ? $intendedRole : null);

        if (LoginAttemptService::isGoogleIpLocked($request->ip())) {
            $seconds = LoginAttemptService::googleIpSecondsRemaining($request->ip());
            $lockedUntil = LoginAttemptService::googleIpLockedUntil($request->ip());

            ActivityLogService::recordFailedLogin(
                user: null,
                email: null,
                request: $request,
                isLockout: true,
                authMethod: 'google',
                lockedUntil: $lockedUntil?->toIso8601String()
            );

            return $this->redirectWithLockout($request, $failureRoute, $seconds, $lockedUntil);
        }

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (\Throwable $e) {
            Log::error('Google OAuth callback failed: '.$e->getMessage(), [
                'exception' => $e,
            ]);

            $status = LoginAttemptService::recordGoogleIpFailure($request->ip());

            ActivityLogService::recordFailedLogin(
                user: null,
                email: null,
                request: $request,
                isLockout: $status['is_locked'],
                authMethod: 'google',
                lockedUntil: $status['locked_until']?->toIso8601String()
            );

            if ($status['is_locked']) {
                return $this->redirectWithLockout(
                    $request,
                    $failureRoute,
                    $status['seconds_remaining'],
                    $status['locked_until']
                );
            }

            return redirect()->route($failureRoute)->withErrors([
                'email' => 'Unable to authenticate with Google. Please try again.',
            ]);
        }

        $googleId = (string) $googleUser->getId();
        $googleEmail = (string) $googleUser->getEmail();

        if (empty($googleId) || empty($googleEmail)) {
            $status = LoginAttemptService::recordGoogleIpFailure($request->ip());

            ActivityLogService::recordFailedLogin(
                user: null,
                email: $googleEmail ?: null,
                request: $request,
                isLockout: $status['is_locked'],
                authMethod: 'google',
                lockedUntil: $status['locked_until']?->toIso8601String()
            );

            if ($status['is_locked']) {
                return $this->redirectWithLockout(
                    $request,
                    'login',
                    $status['seconds_remaining'],
                    $status['locked_until']
                );
            }

            return redirect()->route('login')->withErrors([
                'email' => 'Your Google account did not return a valid identifier or email address.',
            ]);
        }

        $normalizedEmail = LoginAttemptService::normalizeEmail($googleEmail);

        // Locate any existing account early so lockouts and audit logs resolve user context.
        $existingUser = User::where('google_id', $googleId)->first()
            ?? User::where('email', $googleEmail)->first()
            ?? User::where('email', $normalizedEmail)->first();

        $lockedEmail = $existingUser && LoginAttemptService::isLockedOut($existingUser->email)
            ? $existingUser->email
            : (LoginAttemptService::isLockedOut($normalizedEmail) ? $normalizedEmail : null);

        if ($lockedEmail !== null) {
            $request->session()->forget('oauth_intended_role');
            $seconds = LoginAttemptService::secondsRemaining($lockedEmail);
            $lockedUntil = LoginAttemptService::lockedUntil($lockedEmail);

            ActivityLogService::recordFailedLogin(
                user: $existingUser,
                email: $normalizedEmail,
                request: $request,
                isLockout: true,
                authMethod: 'google',
                lockedUntil: $lockedUntil?->toIso8601String()
            );

            return $this->redirectWithLockout($request, 'login', $seconds, $lockedUntil);
        }

        // Validate Google email verification flag if present
        $rawUser = is_array($googleUser->user) ? $googleUser->user : [];
        $isVerified = null;
        if (array_key_exists('email_verified', $rawUser)) {
            $isVerified = filter_var($rawUser['email_verified'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        } elseif (array_key_exists('verified_email', $rawUser)) {
            $isVerified = filter_var($rawUser['verified_email'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        }

        if ($isVerified === false) {
            $request->session()->forget('oauth_intended_role');
            $emailStatus = LoginAttemptService::recordFailure($normalizedEmail);
            LoginAttemptService::recordGoogleIpFailure($request->ip());

            ActivityLogService::recordFailedLogin(
                user: $existingUser,
                email: $normalizedEmail,
                request: $request,
                isLockout: $emailStatus['is_locked'],
                authMethod: 'google',
                lockedUntil: $emailStatus['locked_until']?->toIso8601String()
            );

            if ($emailStatus['is_locked']) {
                return $this->redirectWithLockout(
                    $request,
                    'login',
                    $emailStatus['seconds_remaining'],
                    $emailStatus['locked_until']
                );
            }

            return redirect()->route('login')->withErrors([
                'email' => 'Your Google email address has not been verified by Google. Please verify it before continuing.',
            ]);
        }

        // Retrieve and consume registration intent
        $intendedRole = $request->session()->pull('oauth_intended_role');
        if (! in_array($intendedRole, ['customer', 'supplier'], true)) {
            $intendedRole = null;
        }

        // 1. Existing user login / account linking
        $user = $existingUser;

        if ($user) {
            // Prevent changing existing role when registering with a conflicting intent
            if ($intendedRole !== null && $user->role !== $intendedRole) {
                $emailStatus = LoginAttemptService::recordFailure($normalizedEmail);

                ActivityLogService::recordFailedLogin(
                    user: $user,
                    email: $normalizedEmail,
                    request: $request,
                    isLockout: $emailStatus['is_locked'],
                    authMethod: 'google',
                    lockedUntil: $emailStatus['locked_until']?->toIso8601String()
                );

                if ($emailStatus['is_locked']) {
                    return $this->redirectWithLockout(
                        $request,
                        'login',
                        $emailStatus['seconds_remaining'],
                        $emailStatus['locked_until']
                    );
                }

                $roleLabel = $user->role === 'supplier' ? 'an Event Partner' : 'a '.ucfirst($user->role);

                return redirect()->route('login')->withErrors([
                    'email' => "An account with this email already exists as {$roleLabel} account. Please sign in with your credentials or existing login.",
                ]);
            }

            // Link Google account and backfill avatar or verification without duplicates
            $updates = [];
            if (empty($user->google_id)) {
                $updates['google_id'] = $googleId;
            }
            if (empty($user->avatar) && $googleUser->getAvatar()) {
                $updates['avatar'] = $googleUser->getAvatar();
            }
            if (empty($user->email_verified_at)) {
                $updates['email_verified_at'] = now();
            }
            if (! empty($updates)) {
                $user->update($updates);
            }

            // Ensure existing suppliers have a supplier profile
            if ($user->role === 'supplier' && ! $user->supplierProfile()->exists()) {
                $user->supplierProfile()->create([
                    'status' => 'pending',
                    'rejection_reason' => null,
                ]);
            }

            LoginAttemptService::clear($normalizedEmail, $request->ip());
            if ($user->email !== $normalizedEmail) {
                LoginAttemptService::clear($user->email);
            }
            $request->session()->forget('login_lockout');

            Auth::login($user, remember: true);
            $request->session()->regenerate();

            $this->bookingIntentService->forgetCustomerIntendedForNonCustomer($request, $user->role);

            return match ($user->role) {
                'admin' => redirect()->intended(route('admin.dashboard', absolute: false)),
                'supplier' => redirect()->intended(route('supplier.dashboard', absolute: false)),
                'customer' => redirect()->intended(route('customer.dashboard', absolute: false)),
                default => redirect()->intended(route('dashboard', absolute: false)),
            };
        }

        // 2. New user registration: Supplier
        if ($intendedRole === 'supplier') {
            $user = User::create([
                'name' => $googleUser->getName() ?: explode('@', $googleEmail)[0],
                'email' => $googleEmail,
                'role' => 'supplier',
                'google_id' => $googleId,
                'avatar' => $googleUser->getAvatar(),
                'email_verified_at' => now(),
                'password' => Hash::make(Str::random(32)),
            ]);

            $user->supplierProfile()->create([
                'status' => 'pending',
                'rejection_reason' => null,
            ]);

            event(new Registered($user));

            NotificationService::notifyAdminNewSupplier($user);

            ActivityLogService::log(
                activityType: 'account_registered',
                description: "Event Partner account registered via Google ({$user->email}).",
                user: $user,
                request: $request
            );

            LoginAttemptService::clear($normalizedEmail, $request->ip());
            $request->session()->forget('login_lockout');

            Auth::login($user, remember: true);
            $request->session()->regenerate();

            return redirect()->route('supplier.dashboard');
        }

        // 3. New user registration: Customer (default, never allow admin registration)
        $user = User::create([
            'name' => $googleUser->getName() ?: explode('@', $googleEmail)[0],
            'email' => $googleEmail,
            'role' => 'customer',
            'google_id' => $googleId,
            'avatar' => $googleUser->getAvatar(),
            'email_verified_at' => now(),
            'password' => Hash::make(Str::random(32)),
        ]);

        event(new Registered($user));

        NotificationService::notifyAdminNewCustomer($user);

        ActivityLogService::log(
            activityType: 'account_registered',
            description: "Customer account registered via Google ({$user->email}).",
            user: $user,
            request: $request
        );

        LoginAttemptService::clear($normalizedEmail, $request->ip());
        $request->session()->forget('login_lockout');

        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->intended(route('customer.dashboard', absolute: false));
    }

    /**
     * Resolve the route to redirect back to when Google authentication fails.
     */
    protected function resolveFailureRedirectRoute(?string $intendedRole): string
    {
        return match ($intendedRole) {
            'supplier' => 'supplier.register',
            'customer' => 'register',
            default => 'login',
        };
    }

    /**
     * Redirect with a clear login restriction error and lockout metadata.
     */
    protected function redirectWithLockout(
        Request $request,
        string $routeName,
        int $secondsRemaining,
        ?Carbon $lockedUntil = null
    ): RedirectResponse {
        $request->session()->flash(
            'login_lockout',
            LoginAttemptService::buildLockoutPayload($secondsRemaining, $lockedUntil)
        );

        return redirect()->route($routeName)->withErrors([
            'email' => LoginAttemptService::formatLockoutMessage($secondsRemaining, $lockedUntil),
        ]);
    }
}
