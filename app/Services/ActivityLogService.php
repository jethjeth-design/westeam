<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ActivityLogService
{
    public const SUSPICIOUS_FAILED_LOGIN_THRESHOLD = 3;

    public const SUSPICIOUS_WINDOW_MINUTES = 15;

    /**
     * Canonical activity types and display labels.
     *
     * @var array<string, string>
     */
    public const ACTIVITY_TYPES = [
        'login' => 'User Login',
        'logout' => 'User Logout',
        'failed_login' => 'Failed Login Attempt',
        'account_registered' => 'Account Registration',
        'booking_created' => 'Booking Created',
        'booking_cancelled' => 'Booking Cancelled',
        'booking_updated' => 'Booking Status Updated',
        'package_created' => 'Package Created',
        'package_updated' => 'Package Updated',
        'package_deleted' => 'Package Deleted',
        'profile_updated' => 'Profile Updated',
        'password_updated' => 'Password Changed',
        'password_reset' => 'Password Reset',
        'payment_submitted' => 'Payment Submitted',
        'payment_verified' => 'Payment Verified',
        'payment_rejected' => 'Payment Rejected',
        'supplier_approved' => 'Event Partner Approved',
        'supplier_rejected' => 'Event Partner Rejected',
    ];

    /**
     * Record a system activity log entry safely without breaking caller workflows.
     *
     * @param  array<string, mixed>  $metadata
     */
    public static function log(
        string $activityType,
        string $description,
        ?User $user = null,
        ?Request $request = null,
        bool $isSuspicious = false,
        array $metadata = [],
        ?string $fallbackName = null,
        ?string $fallbackRole = null
    ): ?ActivityLog {
        try {
            $resolvedUser = $user ?? (Auth::user() instanceof User ? Auth::user() : null);
            $resolvedRequest = $request ?? (app()->bound('request') ? request() : null);

            return ActivityLog::create([
                'user_id' => $resolvedUser?->id,
                'user_name' => $resolvedUser?->name ?? $fallbackName ?? 'Guest',
                'user_role' => $resolvedUser?->role ?? $fallbackRole ?? 'guest',
                'activity_type' => $activityType,
                'description' => $description,
                'ip_address' => $resolvedRequest?->ip(),
                'is_suspicious' => $isSuspicious,
                'metadata' => empty($metadata) ? null : $metadata,
            ]);
        } catch (\Throwable $e) {
            logger()->error('ActivityLogService error: '.$e->getMessage());

            return null;
        }
    }

    /**
     * Record a failed login attempt and detect suspicious repeated failures.
     */
    public static function recordFailedLogin(
        ?User $user = null,
        ?string $email = null,
        ?Request $request = null,
        bool $isLockout = false,
        string $authMethod = 'password',
        ?string $lockedUntil = null
    ): ?ActivityLog {
        try {
            $resolvedRequest = $request ?? (app()->bound('request') ? request() : null);
            $ipAddress = $resolvedRequest?->ip();
            $normalizedEmail = $email ? strtolower(trim($email)) : null;
            $now = now();

            $windowStart = $now->copy()->subMinutes(self::SUSPICIOUS_WINDOW_MINUTES);

            $recentFailures = ActivityLog::query()
                ->where('activity_type', 'failed_login')
                ->where('created_at', '>=', $windowStart)
                ->where(function ($query) use ($ipAddress, $normalizedEmail, $user) {
                    if ($ipAddress) {
                        $query->where('ip_address', $ipAddress);
                    }

                    if ($user) {
                        $query->orWhere('user_id', $user->id);
                    }

                    if ($normalizedEmail) {
                        $query->orWhere('metadata->attempted_email', $normalizedEmail);
                    }
                })
                ->count();

            $attemptNumber = $recentFailures + 1;
            $isSuspicious = $isLockout || $attemptNumber >= self::SUSPICIOUS_FAILED_LOGIN_THRESHOLD;

            $targetLabel = $normalizedEmail ?: ($user?->email ?? 'unknown account');
            $methodLabel = $authMethod === 'google' ? 'Google login' : 'login';
            $description = $isLockout
                ? "Suspicious activity: Repeated failed {$methodLabel} attempts triggered 15-minute restriction for {$targetLabel}."
                : ($isSuspicious
                    ? "Suspicious activity: Repeated failed {$methodLabel} attempt (#{$attemptNumber} in ".self::SUSPICIOUS_WINDOW_MINUTES." mins) for {$targetLabel}."
                    : "Failed {$methodLabel} attempt for {$targetLabel}.");

            $metadata = [
                'attempted_email' => $normalizedEmail,
                'ip_address' => $ipAddress,
                'attempted_date' => $now->toDateString(),
                'attempted_time' => $now->format('H:i:s'),
                'attempted_at' => $now->toIso8601String(),
                'auth_method' => $authMethod,
                'recent_attempts' => $attemptNumber,
                'lockout' => $isLockout,
            ];

            if ($lockedUntil !== null) {
                $metadata['locked_until'] = $lockedUntil;
            }

            return self::log(
                activityType: 'failed_login',
                description: $description,
                user: $user,
                request: $resolvedRequest,
                isSuspicious: $isSuspicious,
                metadata: $metadata,
                fallbackName: $normalizedEmail ?: 'Unknown',
                fallbackRole: $user?->role ?? 'guest'
            );
        } catch (\Throwable $e) {
            logger()->error('ActivityLogService failed login error: '.$e->getMessage());

            return null;
        }
    }

    /**
     * Format a human-readable role label.
     */
    public static function roleLabel(?string $role): string
    {
        return match ($role) {
            'admin' => 'Admin',
            'supplier' => 'Event Partner',
            'customer' => 'Customer',
            default => 'Guest',
        };
    }
}
