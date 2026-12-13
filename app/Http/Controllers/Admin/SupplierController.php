<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SupplierProfile;
use App\Services\ActivityLogService;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SupplierController extends Controller
{
    /**
     * Display suppliers.
     */
    public function index(Request $request)
    {
        $query = SupplierProfile::with([
            'user',
            'categories',
        ])->withCount([
            'bookingItems',
            'reviews',
        ]);

        // Search
        if ($request->filled('search')) {
            $search = trim((string) $request->search);

            $query->where(function ($q) use ($search) {
                $q->where('business_name', 'like', "%{$search}%")
                    ->orWhere('address', 'like', "%{$search}%")
                    ->orWhere('contact_number', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($userQuery) use ($search) {
                        $userQuery
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        // Filter by status
        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        $suppliers = $query
            ->latest()
            ->paginate(10)
            ->withQueryString();

        $initialSupplier = null;
        if ($request->filled('view')) {
            $initialSupplier = SupplierProfile::with(['user', 'categories'])
                ->withCount(['bookingItems', 'reviews'])
                ->find($request->integer('view'));
        }

        return Inertia::render('Admin/Suppliers/Index', [
            'suppliers' => $suppliers,
            'filters' => [
                'search' => $request->search ?? '',
                'status' => $request->status ?? 'all',
            ],
            'stats' => [
                'total' => SupplierProfile::count(),
                'pending' => SupplierProfile::where('status', 'pending')->count(),
                'approved' => SupplierProfile::where('status', 'approved')->count(),
                'rejected' => SupplierProfile::where('status', 'rejected')->count(),
            ],
            'initialSupplier' => $initialSupplier,
        ]);
    }

    /**
     * View supplier details by redirecting to the index modal view.
     */
    public function show(int $supplier)
    {
        $profile = SupplierProfile::find($supplier)
            ?? SupplierProfile::where('user_id', $supplier)->firstOrFail();

        return redirect()->route('admin.suppliers.index', ['view' => $profile->id]);
    }

    /**
     * Approve supplier.
     */
    public function approve(Request $request, SupplierProfile $supplier)
    {
        $supplier->update([
            'status' => 'approved',
            'rejection_reason' => null,
        ]);

        if ($supplier->user) {
            NotificationService::notifySupplierAdminDecision($supplier->user, true);
        }

        $businessName = $supplier->business_name ?: ($supplier->user?->name ?? 'Event Partner');

        ActivityLogService::log(
            activityType: 'supplier_approved',
            description: "Approved Event Partner '{$businessName}' (User ID: {$supplier->user_id}).",
            user: $request->user(),
            request: $request,
            metadata: [
                'supplier_profile_id' => $supplier->id,
                'supplier_user_id' => $supplier->user_id,
            ]
        );

        return back()->with(
            'success',
            'Event partner approved successfully.'
        );
    }

    /**
     * Reject supplier.
     */
    public function reject(Request $request, SupplierProfile $supplier)
    {
        $validated = $request->validate([
            'rejection_reason' => 'nullable|string|max:1000',
        ]);

        $supplier->update([
            'status' => 'rejected',
            'rejection_reason' => $validated['rejection_reason'] ?? null,
        ]);

        if ($supplier->user) {
            NotificationService::notifySupplierAdminDecision(
                $supplier->user,
                false,
                $validated['rejection_reason'] ?? null
            );
        }

        $businessName = $supplier->business_name ?: ($supplier->user?->name ?? 'Event Partner');

        ActivityLogService::log(
            activityType: 'supplier_rejected',
            description: "Rejected Event Partner '{$businessName}' (User ID: {$supplier->user_id}).",
            user: $request->user(),
            request: $request,
            metadata: [
                'supplier_profile_id' => $supplier->id,
                'supplier_user_id' => $supplier->user_id,
                'rejection_reason' => $validated['rejection_reason'] ?? null,
            ]
        );

        return back()->with(
            'success',
            'Event partner rejected successfully.'
        );
    }
}
