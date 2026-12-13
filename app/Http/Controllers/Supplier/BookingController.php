<?php

namespace App\Http\Controllers\Supplier;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Package;
use App\Notifications\ReviewReminderNotification;
use App\Services\ActivityLogService;
use App\Services\BookingEmailService;
use App\Services\GoogleCalendarService;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class BookingController extends Controller
{
    /**
     * Display bookings assigned to this supplier or teams they coordinate.
     */
    public function index(Request $request): Response
    {
        $supplier = $request->user();

        // Individual item requests for this supplier (strictly exclude all team_package bookings and team items)
        $items = BookingItem::with([
            'booking.customer',
            'booking.team.coordinator',
        ])
            ->where('supplier_id', $supplier->id)
            ->where('item_type', '!=', 'team_package')
            ->whereHas('booking', function ($q) {
                $q->where('booking_type', '!=', 'team_package')
                    ->whereNull('team_id');
            })
            ->latest()
            ->paginate(15);

        // Coordinated Team Bookings (where user is coordinator of the booked team or a participating supplier)
        $teamBookings = Booking::with([
            'customer',
            'team.coordinator.supplierProfile',
            'team.members.supplier.supplierProfile',
            'items.supplier.supplierProfile',
        ])
            ->where(function ($query) {
                $query->where('booking_type', 'team_package')
                    ->orWhereNotNull('team_id')
                    ->orWhereHas('items', function ($itemQ) {
                        $itemQ->where('item_type', 'team_package');
                    });
            })
            ->where(function ($query) use ($supplier) {
                $query->whereHas('team', function ($q) use ($supplier) {
                    $q->where('coordinator_id', $supplier->id);
                })
                    ->orWhereHas('items', function ($q) use ($supplier) {
                        $q->where('supplier_id', $supplier->id);
                    });
            })
            ->latest()
            ->get();

        return Inertia::render('Supplier/Bookings/Index', [
            'bookingItems' => $items,
            'teamBookings' => $teamBookings,
        ]);
    }

    /**
     * Supplier accepts a booking request item.
     */
    public function accept(Request $request, BookingItem $item): RedirectResponse
    {
        if ($item->supplier_id !== $request->user()->id) {
            abort(403, 'Unauthorized booking item access.');
        }

        if ($item->status !== 'pending') {
            return back()->with('error', 'Only pending bookings can be accepted.');
        }

        DB::transaction(function () use ($item) {
            $item->update([
                'status' => 'accepted',
                'responded_at' => now(),
            ]);

            $booking = $item->booking;
            $booking->recalculateStatus();
        });

        $item->refresh();
        $booking = $item->booking->loadMissing([
            'customer',
            'items.supplier.supplierProfile',
            'team.coordinator.supplierProfile',
            'team.coordinator.paymentSetting',
        ]);
        $item->loadMissing(['supplier.supplierProfile', 'supplier.paymentSetting', 'service', 'package']);

        // Send acceptance email separately after DB commit.
        $emailService = app(BookingEmailService::class);
        $emailService->sendBookingAcceptedEmail($booking, $item);

        // Separate in-app database notifications.
        $supplierName = $item->supplier?->supplierProfile?->business_name ?? ($item->supplier?->name ?? 'Event Partner');
        NotificationService::notifyCustomerBookingAccepted($booking, $supplierName, $item);

        $downpayment = $emailService->calculateDownpayment($booking, $item, false)['amount'];
        if ($downpayment > 0) {
            NotificationService::notifyCustomerDownpaymentRequired($booking, $downpayment);
        }

        NotificationService::notifyAdminBookingActivity(
            $booking,
            "Event Partner {$item->supplier->name} accepted '{$item->item_name}'"
        );

        // Sync with Google Calendar if connected
        try {
            app(GoogleCalendarService::class)->syncBookingItem($item);
        } catch (\Throwable $e) {
            logger()->error('Google Calendar sync upon accept failed: '.$e->getMessage());
        }

        ActivityLogService::log(
            activityType: 'booking_updated',
            description: "Accepted booking item '{$item->item_name}' for booking {$booking->booking_reference}.",
            user: $request->user(),
            request: $request,
            metadata: ['booking_id' => $booking->id, 'booking_item_id' => $item->id]
        );

        return back()->with('success', "You have accepted the booking for '{$item->item_name}'.");
    }

    /**
     * Supplier rejects a booking request item with a rejection reason.
     */
    public function reject(Request $request, BookingItem $item): RedirectResponse
    {
        if ($item->supplier_id !== $request->user()->id) {
            abort(403, 'Unauthorized booking item access.');
        }

        if ($item->status !== 'pending') {
            return back()->with('error', 'Only pending bookings can be declined.');
        }

        $validated = $request->validate([
            'rejection_reason' => 'required|string|max:500',
        ]);

        DB::transaction(function () use ($item, $validated) {
            $item->update([
                'status' => 'rejected',
                'rejection_reason' => $validated['rejection_reason'],
                'responded_at' => now(),
            ]);

            $booking = $item->booking;
            $booking->recalculateStatus();
        });

        $item->refresh();
        $booking = $item->booking->loadMissing(['customer', 'items.supplier.supplierProfile']);
        $item->loadMissing(['supplier.supplierProfile']);

        // Send rejection email separately after DB commit.
        app(BookingEmailService::class)->sendBookingRejectedEmail($booking, $item, $validated['rejection_reason']);

        // Separate in-app database notification.
        $supplierName = $item->supplier?->supplierProfile?->business_name ?? ($item->supplier?->name ?? 'Event Partner');
        NotificationService::notifyCustomerBookingRejected($booking, $supplierName, $validated['rejection_reason']);

        // Remove from Google Calendar if previously synced
        try {
            app(GoogleCalendarService::class)->removeBookingItem($item);
        } catch (\Throwable $e) {
            logger()->error('Google Calendar remove upon reject failed: '.$e->getMessage());
        }

        ActivityLogService::log(
            activityType: 'booking_updated',
            description: "Declined booking item '{$item->item_name}' for booking {$booking->booking_reference}.",
            user: $request->user(),
            request: $request,
            metadata: ['booking_id' => $booking->id, 'booking_item_id' => $item->id]
        );

        return back()->with('success', 'Booking request has been declined.');
    }

    /**
     * Mark booking item as completed.
     */
    public function complete(Request $request, BookingItem $item): RedirectResponse
    {
        if ($item->supplier_id !== $request->user()->id) {
            abort(403);
        }

        DB::transaction(function () use ($item) {
            $item->update([
                'status' => 'completed',
            ]);

            $booking = $item->booking;
            $booking->recalculateStatus();

            try {
                $booking->customer->notify(new ReviewReminderNotification($booking, $item));
            } catch (\Throwable $e) {
                logger()->error('Review reminder notification error: '.$e->getMessage());
            }

            if ($item->item_type === 'package' && $item->item_id) {
                Package::find($item->item_id)?->syncPerformanceAndTopStatus();
            }
        });

        ActivityLogService::log(
            activityType: 'booking_updated',
            description: "Marked booking item '{$item->item_name}' as completed.",
            user: $request->user(),
            request: $request,
            metadata: ['booking_id' => $item->booking_id, 'booking_item_id' => $item->id]
        );

        return back()->with('success', 'Service marked as completed!');
    }

    /**
     * Team Coordinator accepts the entire Team Package booking.
     */
    public function acceptTeamBooking(Request $request, Booking $booking): RedirectResponse
    {
        $supplier = $request->user();

        if (! $booking->team || $booking->team->coordinator_id !== $supplier->id) {
            abort(403, 'Only the designated Team Coordinator can manage this team package booking.');
        }

        if ($booking->overall_status !== 'pending') {
            return back()->with('error', 'Only pending team bookings can be accepted.');
        }

        DB::transaction(function () use ($booking) {
            $booking->update(['overall_status' => 'accepted']);
            $booking->items()->update([
                'status' => 'accepted',
                'responded_at' => now(),
            ]);
        });

        $booking->refresh();
        $booking->load([
            'customer',
            'items.supplier.supplierProfile',
            'team.coordinator.supplierProfile',
            'team.coordinator.paymentSetting',
        ]);

        // Send a single acceptance email to the customer after commit.
        $emailService = app(BookingEmailService::class);
        $emailService->sendTeamBookingAcceptedEmail($booking);

        // Separate in-app database notifications.
        $teamName = $booking->team?->name ?? ($supplier->supplierProfile?->business_name ?? $supplier->name);
        $primaryItem = $booking->items->first();
        NotificationService::notifyCustomerBookingAccepted($booking, $teamName, $primaryItem);

        $downpayment = $emailService->calculateDownpayment($booking, $primaryItem, true)['amount'];
        if ($downpayment > 0) {
            NotificationService::notifyCustomerDownpaymentRequired($booking, $downpayment);
        }

        NotificationService::notifyAdminBookingActivity(
            $booking,
            "Team Coordinator {$supplier->name} accepted team booking '{$booking->event_name}'"
        );

        foreach ($booking->items as $item) {
            try {
                app(GoogleCalendarService::class)->syncBookingItem($item);
            } catch (\Throwable $e) {
                logger()->error('Google Calendar sync coordinator accept failed: '.$e->getMessage());
            }
        }

        ActivityLogService::log(
            activityType: 'booking_updated',
            description: "Accepted team package booking {$booking->booking_reference} for '{$booking->event_name}'.",
            user: $supplier,
            request: $request,
            metadata: ['booking_id' => $booking->id]
        );

        return back()->with('success', "Team Package for '{$booking->event_name}' accepted on behalf of the entire team!");
    }

    /**
     * Team Coordinator rejects the entire Team Package booking with a reason.
     */
    public function rejectTeamBooking(Request $request, Booking $booking): RedirectResponse
    {
        $supplier = $request->user();

        if (! $booking->team || $booking->team->coordinator_id !== $supplier->id) {
            abort(403, 'Only the designated Team Coordinator can manage this team package booking.');
        }

        if ($booking->overall_status !== 'pending') {
            return back()->with('error', 'Only pending team bookings can be declined.');
        }

        $validated = $request->validate([
            'rejection_reason' => 'required|string|max:500',
        ]);

        DB::transaction(function () use ($booking, $validated) {
            $booking->update(['overall_status' => 'rejected']);
            $booking->items()->update([
                'status' => 'rejected',
                'rejection_reason' => $validated['rejection_reason'],
                'responded_at' => now(),
            ]);
        });

        $booking->refresh();
        $booking->load(['customer', 'items.supplier.supplierProfile', 'team.coordinator.supplierProfile']);

        // Send a single rejection email to the customer after commit.
        app(BookingEmailService::class)->sendTeamBookingRejectedEmail($booking, $validated['rejection_reason']);

        // Separate in-app database notification.
        $teamName = $booking->team?->name ?? ($supplier->supplierProfile?->business_name ?? $supplier->name);
        NotificationService::notifyCustomerBookingRejected($booking, $teamName, $validated['rejection_reason']);

        foreach ($booking->items as $item) {
            try {
                app(GoogleCalendarService::class)->removeBookingItem($item);
            } catch (\Throwable $e) {
                logger()->error('Google Calendar remove coordinator reject failed: '.$e->getMessage());
            }
        }

        ActivityLogService::log(
            activityType: 'booking_updated',
            description: "Declined team package booking {$booking->booking_reference} for '{$booking->event_name}'.",
            user: $supplier,
            request: $request,
            metadata: ['booking_id' => $booking->id]
        );

        return back()->with('success', 'Team package booking has been declined.');
    }
}
