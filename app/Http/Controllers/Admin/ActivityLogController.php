<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Services\ActivityLogService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ActivityLogController extends Controller
{
    /**
     * Display the system-wide activity logs and security monitoring dashboard.
     */
    public function index(Request $request): Response
    {
        $search = trim((string) $request->input('search', ''));
        $role = (string) $request->input('role', 'all');
        $activityType = (string) $request->input('activity_type', 'all');
        $suspicious = (string) $request->input('suspicious', 'all');
        $fromDate = $request->input('from_date');
        $toDate = $request->input('to_date');

        $query = ActivityLog::query();

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('user_name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('ip_address', 'like', "%{$search}%")
                    ->orWhere('activity_type', 'like', "%{$search}%")
                    ->orWhere('metadata->attempted_email', 'like', "%{$search}%");

                if (ctype_digit($search)) {
                    $q->orWhere('user_id', (int) $search);
                }
            });
        }

        if ($role !== 'all' && in_array($role, ['admin', 'supplier', 'customer', 'guest'], true)) {
            $query->where('user_role', $role);
        }

        if ($activityType !== 'all' && array_key_exists($activityType, ActivityLogService::ACTIVITY_TYPES)) {
            $query->where('activity_type', $activityType);
        }

        if (in_array($suspicious, ['only', '1', 'true'], true)) {
            $query->where('is_suspicious', true);
        }

        if (! empty($fromDate)) {
            $query->whereDate('created_at', '>=', $fromDate);
        }

        if (! empty($toDate)) {
            $query->whereDate('created_at', '<=', $toDate);
        }

        $logs = $query
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $suspiciousAlerts = ActivityLog::query()
            ->where('is_suspicious', true)
            ->latest('id')
            ->take(5)
            ->get();

        return Inertia::render('Admin/ActivityLogs/Index', [
            'logs' => $logs,
            'suspiciousAlerts' => $suspiciousAlerts,
            'activityTypes' => ActivityLogService::ACTIVITY_TYPES,
            'filters' => [
                'search' => $search,
                'role' => $role ?: 'all',
                'activity_type' => $activityType ?: 'all',
                'suspicious' => $suspicious ?: 'all',
                'from_date' => $fromDate ?: '',
                'to_date' => $toDate ?: '',
            ],
            'stats' => [
                'total' => ActivityLog::count(),
                'today' => ActivityLog::whereDate('created_at', today())->count(),
                'failedLoginsToday' => ActivityLog::where('activity_type', 'failed_login')
                    ->whereDate('created_at', today())
                    ->count(),
                'suspicious' => ActivityLog::where('is_suspicious', true)->count(),
            ],
        ]);
    }
}
