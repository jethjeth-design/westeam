<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        $query = User::where('role', 'customer')
            ->withCount(['bookings', 'reviewsGiven'])
            ->withSum([
                'bookings as total_spent' => fn ($q) => $q->whereIn('overall_status', ['accepted', 'confirmed', 'completed']),
            ], 'total_amount')
            ->with([
                'bookings' => fn ($q) => $q
                    ->with('payments:id,booking_id,amount,status')
                    ->latest()
                    ->limit(5),
            ]);

        if ($search = trim((string) $request->input('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $bookingFilter = $request->input('booking_filter', 'all');
        match ($bookingFilter) {
            'with_bookings' => $query->whereHas('bookings'),
            'no_bookings' => $query->whereDoesntHave('bookings'),
            'verified' => $query->whereNotNull('email_verified_at'),
            default => null,
        };

        $customers = $query->latest()->paginate(15)->withQueryString();

        return Inertia::render('Admin/Customers/Index', [
            'customers' => $customers,
            'filters' => [
                'search' => $request->input('search', ''),
                'booking_filter' => $bookingFilter ?: 'all',
            ],
            'stats' => [
                'total' => User::where('role', 'customer')->count(),
                'with_bookings' => User::where('role', 'customer')->whereHas('bookings')->count(),
                'verified' => User::where('role', 'customer')->whereNotNull('email_verified_at')->count(),
                'total_bookings' => Booking::count(),
            ],
        ]);
    }
}
