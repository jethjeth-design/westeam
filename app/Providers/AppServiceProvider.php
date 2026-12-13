<?php

namespace App\Providers;

use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\LoginAttemptService;
use Closure;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        Password::defaults(function (): Password {
            return Password::min(8)
                ->mixedCase()
                ->numbers()
                ->symbols()
                ->rules([
                    function (string $attribute, mixed $value, Closure $fail): void {
                        if (is_string($value) && preg_match('/\p{Z}/u', $value) && ! preg_match('/[\p{S}\p{P}]/u', $value)) {
                            $fail('The :attribute field must contain at least one special character.');
                        }
                    },
                ]);
        });

        $this->registerAuthenticationActivityListeners();
    }

    /**
     * Register event listeners for authentication activity monitoring.
     */
    protected function registerAuthenticationActivityListeners(): void
    {
        Event::listen(Login::class, function (Login $event): void {
            if (! $event->user instanceof User) {
                return;
            }

            $user = $event->user;
            $roleLabel = ActivityLogService::roleLabel($user->role);

            ActivityLogService::log(
                activityType: 'login',
                description: "{$roleLabel} {$user->name} logged in.",
                user: $user,
                metadata: ['guard' => $event->guard]
            );
        });

        Event::listen(Logout::class, function (Logout $event): void {
            if (! $event->user instanceof User) {
                return;
            }

            $user = $event->user;
            $roleLabel = ActivityLogService::roleLabel($user->role);

            ActivityLogService::log(
                activityType: 'logout',
                description: "{$roleLabel} {$user->name} logged out.",
                user: $user,
                metadata: ['guard' => $event->guard]
            );
        });

        Event::listen(Failed::class, function (Failed $event): void {
            $user = $event->user instanceof User ? $event->user : null;
            $email = is_string($event->credentials['email'] ?? null)
                ? $event->credentials['email']
                : null;
            $normalizedEmail = $email !== null ? LoginAttemptService::normalizeEmail($email) : null;
            $willLock = $normalizedEmail !== null
                && $normalizedEmail !== ''
                && (LoginAttemptService::attempts($normalizedEmail) + 1) >= LoginAttemptService::MAX_ATTEMPTS;

            ActivityLogService::recordFailedLogin(
                user: $user,
                email: $normalizedEmail ?: $email,
                isLockout: $willLock,
                authMethod: 'password',
                lockedUntil: $willLock
                    ? now()->addMinutes(LoginAttemptService::LOCKOUT_MINUTES)->toIso8601String()
                    : null
            );
        });

        Event::listen(Lockout::class, function (Lockout $event): void {
            $email = $event->request->input('email');
            $normalizedEmail = is_string($email) ? LoginAttemptService::normalizeEmail($email) : null;
            $user = $normalizedEmail ? User::where('email', $normalizedEmail)->first() : null;
            $lockedUntil = $normalizedEmail
                ? LoginAttemptService::lockedUntil($normalizedEmail)?->toIso8601String()
                : null;

            ActivityLogService::recordFailedLogin(
                user: $user,
                email: $normalizedEmail,
                request: $event->request,
                isLockout: true,
                authMethod: 'password',
                lockedUntil: $lockedUntil
            );
        });
    }
}
