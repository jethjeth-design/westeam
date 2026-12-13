<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class LoginAttemptService
{
    public const MAX_ATTEMPTS = 5;

    public const LOCKOUT_MINUTES = 15;

    public const LOCKOUT_SECONDS = 900;

    /**
     * Seconds to retain consecutive pre-lockout attempt counts.
     */
    protected const ATTEMPT_WINDOW_SECONDS = 86400;

    /**
     * Normalize an email address for consistent rate-limit keying.
     */
    public static function normalizeEmail(?string $email): string
    {
        return Str::lower(trim((string) $email));
    }

    /**
     * Build the cache key for an email address.
     */
    public static function emailKey(string $email): string
    {
        return 'login_attempts:email:'.sha1(self::normalizeEmail($email));
    }

    /**
     * Build the cache key for Google OAuth failures from an IP address.
     */
    public static function googleIpKey(string $ip): string
    {
        return 'login_attempts:google_ip:'.sha1(trim($ip));
    }

    /**
     * Get the current failed attempt count for an email address.
     */
    public static function attempts(string $email): int
    {
        $normalized = self::normalizeEmail($email);

        if ($normalized === '') {
            return 0;
        }

        return self::getState(self::emailKey($normalized))['attempts'];
    }

    /**
     * Determine whether an email address is currently restricted from logging in.
     */
    public static function isLockedOut(string $email): bool
    {
        $normalized = self::normalizeEmail($email);

        if ($normalized === '') {
            return false;
        }

        return self::getState(self::emailKey($normalized))['locked_until'] !== null;
    }

    /**
     * Get remaining lockout seconds for an email address.
     */
    public static function secondsRemaining(string $email): int
    {
        $normalized = self::normalizeEmail($email);

        if ($normalized === '') {
            return 0;
        }

        $lockedUntil = self::getState(self::emailKey($normalized))['locked_until'];

        if ($lockedUntil === null) {
            return 0;
        }

        return max(0, $lockedUntil - now()->getTimestamp());
    }

    /**
     * Get the timestamp when an email restriction expires.
     */
    public static function lockedUntil(string $email): ?Carbon
    {
        $normalized = self::normalizeEmail($email);

        if ($normalized === '') {
            return null;
        }

        $lockedUntil = self::getState(self::emailKey($normalized))['locked_until'];

        return $lockedUntil !== null ? Carbon::createFromTimestamp($lockedUntil) : null;
    }

    /**
     * Record a failed login attempt for an email address.
     *
     * @return array{
     *     attempts: int,
     *     remaining_attempts: int,
     *     is_locked: bool,
     *     just_locked: bool,
     *     locked_until: ?Carbon,
     *     seconds_remaining: int
     * }
     */
    public static function recordFailure(string $email): array
    {
        $normalized = self::normalizeEmail($email);

        if ($normalized === '') {
            return [
                'attempts' => 0,
                'remaining_attempts' => self::MAX_ATTEMPTS,
                'is_locked' => false,
                'just_locked' => false,
                'locked_until' => null,
                'seconds_remaining' => 0,
            ];
        }

        return self::recordKeyFailure(self::emailKey($normalized));
    }

    /**
     * Determine whether an IP address is currently restricted from Google OAuth attempts.
     */
    public static function isGoogleIpLocked(?string $ip): bool
    {
        if (! is_string($ip) || trim($ip) === '') {
            return false;
        }

        return self::getState(self::googleIpKey($ip))['locked_until'] !== null;
    }

    /**
     * Get remaining Google OAuth lockout seconds for an IP address.
     */
    public static function googleIpSecondsRemaining(?string $ip): int
    {
        if (! is_string($ip) || trim($ip) === '') {
            return 0;
        }

        $lockedUntil = self::getState(self::googleIpKey($ip))['locked_until'];

        if ($lockedUntil === null) {
            return 0;
        }

        return max(0, $lockedUntil - now()->getTimestamp());
    }

    /**
     * Get the timestamp when a Google OAuth IP restriction expires.
     */
    public static function googleIpLockedUntil(?string $ip): ?Carbon
    {
        if (! is_string($ip) || trim($ip) === '') {
            return null;
        }

        $lockedUntil = self::getState(self::googleIpKey($ip))['locked_until'];

        return $lockedUntil !== null ? Carbon::createFromTimestamp($lockedUntil) : null;
    }

    /**
     * Get the current Google OAuth failure count for an IP address.
     */
    public static function googleIpAttempts(?string $ip): int
    {
        if (! is_string($ip) || trim($ip) === '') {
            return 0;
        }

        return self::getState(self::googleIpKey($ip))['attempts'];
    }

    /**
     * Record a failed Google OAuth attempt for an IP address.
     *
     * @return array{
     *     attempts: int,
     *     remaining_attempts: int,
     *     is_locked: bool,
     *     just_locked: bool,
     *     locked_until: ?Carbon,
     *     seconds_remaining: int
     * }
     */
    public static function recordGoogleIpFailure(?string $ip): array
    {
        if (! is_string($ip) || trim($ip) === '') {
            return [
                'attempts' => 0,
                'remaining_attempts' => self::MAX_ATTEMPTS,
                'is_locked' => false,
                'just_locked' => false,
                'locked_until' => null,
                'seconds_remaining' => 0,
            ];
        }

        return self::recordKeyFailure(self::googleIpKey($ip));
    }

    /**
     * Reset failed login attempt counters after a successful login.
     */
    public static function clear(?string $email = null, ?string $ip = null): void
    {
        $normalized = self::normalizeEmail($email);

        if ($normalized !== '') {
            Cache::forget(self::emailKey($normalized));
        }

        if (is_string($ip) && trim($ip) !== '') {
            Cache::forget(self::googleIpKey($ip));
        }
    }

    /**
     * Format a clear user-facing error message for a failed login attempt before lockout.
     */
    public static function formatFailedAttemptMessage(int $remainingAttempts): string
    {
        $remaining = max(1, $remainingAttempts);
        $attemptLabel = Str::plural('attempt', $remaining);

        return trans('auth.failed')." You have {$remaining} {$attemptLabel} remaining before a ".self::LOCKOUT_MINUTES.'-minute temporary login restriction.';
    }

    /**
     * Format a clear user-facing error message informing when login can be retried.
     */
    public static function formatLockoutMessage(int $secondsRemaining, ?Carbon $lockedUntil = null): string
    {
        $seconds = max(1, $secondsRemaining);
        $duration = self::formatDuration($seconds);

        if ($lockedUntil !== null) {
            return "Too many failed login attempts. Login is temporarily restricted for {$duration}. Please try again at {$lockedUntil->format('g:i A T')} (in {$duration}).";
        }

        return "Too many failed login attempts. Login is temporarily restricted. Please try again in {$duration}.";
    }

    /**
     * Build structured lockout metadata for the Inertia login view.
     *
     * @return array{
     *     locked: bool,
     *     retry_at: ?string,
     *     seconds_remaining: int,
     *     max_attempts: int,
     *     lockout_minutes: int
     * }
     */
    public static function buildLockoutPayload(int $secondsRemaining, ?Carbon $lockedUntil = null): array
    {
        return [
            'locked' => true,
            'retry_at' => $lockedUntil?->toIso8601String(),
            'seconds_remaining' => max(1, $secondsRemaining),
            'max_attempts' => self::MAX_ATTEMPTS,
            'lockout_minutes' => self::LOCKOUT_MINUTES,
        ];
    }

    /**
     * Format seconds into a human-readable minutes/seconds string.
     */
    public static function formatDuration(int $seconds): string
    {
        $seconds = max(1, $seconds);

        if ($seconds < 60) {
            return "{$seconds} ".Str::plural('second', $seconds);
        }

        $minutes = intdiv($seconds, 60);
        $remainingSeconds = $seconds % 60;

        if ($remainingSeconds === 0) {
            return "{$minutes} ".Str::plural('minute', $minutes);
        }

        return "{$minutes} ".Str::plural('minute', $minutes)." and {$remainingSeconds} ".Str::plural('second', $remainingSeconds);
    }

    /**
     * Retrieve current state for a cache key, automatically resetting expired lockouts.
     *
     * @return array{attempts: int, locked_until: ?int}
     */
    protected static function getState(string $key): array
    {
        $state = Cache::get($key);

        if (! is_array($state)) {
            return [
                'attempts' => 0,
                'locked_until' => null,
            ];
        }

        $lockedUntil = isset($state['locked_until']) ? (int) $state['locked_until'] : null;

        if ($lockedUntil !== null && now()->getTimestamp() >= $lockedUntil) {
            // Automatically reset the counter once the 15-minute restriction period expires.
            Cache::forget($key);

            return [
                'attempts' => 0,
                'locked_until' => null,
            ];
        }

        return [
            'attempts' => max(0, (int) ($state['attempts'] ?? 0)),
            'locked_until' => $lockedUntil,
        ];
    }

    /**
     * Increment failed attempts for a key and trigger the 15-minute restriction at max attempts.
     *
     * @return array{
     *     attempts: int,
     *     remaining_attempts: int,
     *     is_locked: bool,
     *     just_locked: bool,
     *     locked_until: ?Carbon,
     *     seconds_remaining: int
     * }
     */
    protected static function recordKeyFailure(string $key): array
    {
        $state = self::getState($key);

        if ($state['locked_until'] !== null) {
            $secondsRemaining = max(1, $state['locked_until'] - now()->getTimestamp());

            return [
                'attempts' => $state['attempts'],
                'remaining_attempts' => 0,
                'is_locked' => true,
                'just_locked' => false,
                'locked_until' => Carbon::createFromTimestamp($state['locked_until']),
                'seconds_remaining' => $secondsRemaining,
            ];
        }

        $attempts = $state['attempts'] + 1;

        if ($attempts >= self::MAX_ATTEMPTS) {
            $lockedUntil = now()->addMinutes(self::LOCKOUT_MINUTES);
            $lockedUntilTimestamp = $lockedUntil->getTimestamp();

            // Keep cache entry slightly past expiry so getState() cleanly handles exact-second reset.
            Cache::put(
                $key,
                [
                    'attempts' => $attempts,
                    'locked_until' => $lockedUntilTimestamp,
                ],
                now()->addSeconds(self::LOCKOUT_SECONDS + 60)
            );

            return [
                'attempts' => $attempts,
                'remaining_attempts' => 0,
                'is_locked' => true,
                'just_locked' => true,
                'locked_until' => $lockedUntil,
                'seconds_remaining' => self::LOCKOUT_SECONDS,
            ];
        }

        Cache::put(
            $key,
            [
                'attempts' => $attempts,
                'locked_until' => null,
            ],
            now()->addSeconds(self::ATTEMPT_WINDOW_SECONDS)
        );

        return [
            'attempts' => $attempts,
            'remaining_attempts' => self::MAX_ATTEMPTS - $attempts,
            'is_locked' => false,
            'just_locked' => false,
            'locked_until' => null,
            'seconds_remaining' => 0,
        ];
    }
}
