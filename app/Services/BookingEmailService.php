<?php

namespace App\Services;

use App\Mail\BookingAcceptedMail;
use App\Mail\BookingCancelledMail;
use App\Mail\BookingRejectedMail;
use App\Mail\BookingRequestCustomerMail;
use App\Mail\NewBookingSupplierMail;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class BookingEmailService
{
    /**
     * Send new booking emails to each unique supplier/coordinator and the customer
     * after the booking has been persisted.
     */
    public function sendBookingCreatedEmails(Booking $booking): void
    {
        if (! $booking->exists) {
            return;
        }

        $booking->loadMissing([
            'customer',
            'items.supplier.supplierProfile',
            'team.coordinator.supplierProfile',
        ]);

        $notifiedSupplierIds = [];
        $coordinatorId = $booking->booking_type === 'team_package' ? $booking->team?->coordinator?->id : null;

        // Deduplicate by supplier_id so a multi-item booking for one supplier sends only one email.
        $itemsBySupplier = $booking->items->groupBy('supplier_id');

        foreach ($itemsBySupplier as $supplierId => $supplierItems) {
            $supplier = $supplierItems->first()?->supplier ?? User::find($supplierId);
            if (! $supplier) {
                continue;
            }

            $isCoordinator = $coordinatorId !== null && (int) $supplier->id === (int) $coordinatorId;
            $sent = $this->sendMailable(
                recipient: $supplier,
                mailable: new NewBookingSupplierMail(
                    booking: $booking,
                    bookingItem: $supplierItems->first(),
                    supplierItems: $supplierItems,
                    recipientName: $supplier->supplierProfile?->business_name ?? $supplier->name,
                    isCoordinator: $isCoordinator,
                ),
                context: [
                    'event' => 'booking_created_supplier',
                    'booking_id' => $booking->id,
                    'booking_reference' => $booking->booking_reference,
                ],
            );

            if ($sent) {
                $notifiedSupplierIds[] = (int) $supplier->id;
            }
        }

        // Notify the team coordinator if they were not already notified as an item supplier.
        if (
            $booking->booking_type === 'team_package'
            && $booking->team?->coordinator
            && $booking->team->coordinator->id !== $booking->customer_id
            && ! in_array((int) $booking->team->coordinator->id, $notifiedSupplierIds, true)
        ) {
            $coordinator = $booking->team->coordinator;
            $this->sendMailable(
                recipient: $coordinator,
                mailable: new NewBookingSupplierMail(
                    booking: $booking,
                    bookingItem: $booking->items->first(),
                    supplierItems: $booking->items,
                    recipientName: $coordinator->supplierProfile?->business_name ?? $coordinator->name,
                    isCoordinator: true,
                ),
                context: [
                    'event' => 'booking_created_coordinator',
                    'booking_id' => $booking->id,
                    'booking_reference' => $booking->booking_reference,
                ],
            );
        }

        // Send booking request confirmation email to the customer (never an acceptance email while pending).
        if ($booking->customer) {
            $this->sendMailable(
                recipient: $booking->customer,
                mailable: new BookingRequestCustomerMail(
                    booking: $booking,
                    bookingItem: $booking->items->first(),
                ),
                context: [
                    'event' => 'booking_created_customer',
                    'booking_id' => $booking->id,
                    'booking_reference' => $booking->booking_reference,
                ],
            );
        }
    }

    /**
     * Send acceptance email to the customer only after the booking item is accepted.
     */
    public function sendBookingAcceptedEmail(Booking $booking, BookingItem $item, ?string $responseNotes = null): void
    {
        $item->refresh();
        if (! in_array($item->status, ['accepted', 'confirmed'], true)) {
            return;
        }

        $booking->loadMissing([
            'customer',
            'items.supplier.supplierProfile',
            'team.coordinator.supplierProfile',
            'team.coordinator.paymentSetting',
        ]);
        $item->loadMissing([
            'supplier.supplierProfile',
            'supplier.paymentSetting',
            'service',
            'package',
        ]);

        if (! $booking->customer) {
            return;
        }

        $downpaymentInfo = $this->calculateDownpayment($booking, $item, false);

        $this->sendMailable(
            recipient: $booking->customer,
            mailable: new BookingAcceptedMail(
                booking: $booking,
                bookingItem: $item,
                requiredDownpayment: $downpaymentInfo['amount'],
                downpaymentPercentage: $downpaymentInfo['percentage'],
                responseNotes: $responseNotes ?? $item->response_notes,
                isTeamBooking: false,
            ),
            context: [
                'event' => 'booking_accepted_customer',
                'booking_id' => $booking->id,
                'booking_reference' => $booking->booking_reference,
                'booking_item_id' => $item->id,
            ],
        );
    }

    /**
     * Send a single acceptance email to the customer when a team booking is accepted.
     */
    public function sendTeamBookingAcceptedEmail(Booking $booking, ?string $responseNotes = null): void
    {
        $booking->refresh();
        if (! in_array($booking->overall_status, ['accepted', 'confirmed'], true)) {
            return;
        }

        $booking->loadMissing([
            'customer',
            'items.supplier.supplierProfile',
            'team.coordinator.supplierProfile',
            'team.coordinator.paymentSetting',
        ]);

        $primaryItem = $booking->items->first();
        if (! $booking->customer || ! $primaryItem) {
            return;
        }

        $downpaymentInfo = $this->calculateDownpayment($booking, $primaryItem, true);

        $this->sendMailable(
            recipient: $booking->customer,
            mailable: new BookingAcceptedMail(
                booking: $booking,
                bookingItem: $primaryItem,
                requiredDownpayment: $downpaymentInfo['amount'],
                downpaymentPercentage: $downpaymentInfo['percentage'],
                responseNotes: $responseNotes,
                isTeamBooking: true,
            ),
            context: [
                'event' => 'team_booking_accepted_customer',
                'booking_id' => $booking->id,
                'booking_reference' => $booking->booking_reference,
            ],
        );
    }

    /**
     * Send rejection email to the customer after a booking item is rejected.
     */
    public function sendBookingRejectedEmail(Booking $booking, BookingItem $item, ?string $rejectionReason = null): void
    {
        $item->refresh();
        if ($item->status !== 'rejected') {
            return;
        }

        $booking->loadMissing(['customer', 'items.supplier.supplierProfile']);
        $item->loadMissing(['supplier.supplierProfile']);

        if (! $booking->customer) {
            return;
        }

        $this->sendMailable(
            recipient: $booking->customer,
            mailable: new BookingRejectedMail(
                booking: $booking,
                bookingItem: $item,
                rejectionReason: $rejectionReason ?? $item->rejection_reason,
                isTeamBooking: false,
            ),
            context: [
                'event' => 'booking_rejected_customer',
                'booking_id' => $booking->id,
                'booking_reference' => $booking->booking_reference,
                'booking_item_id' => $item->id,
            ],
        );
    }

    /**
     * Send a single rejection email to the customer when a team booking is rejected.
     */
    public function sendTeamBookingRejectedEmail(Booking $booking, ?string $rejectionReason = null): void
    {
        $booking->refresh();
        if ($booking->overall_status !== 'rejected') {
            return;
        }

        $booking->loadMissing([
            'customer',
            'items.supplier.supplierProfile',
            'team.coordinator.supplierProfile',
        ]);

        $primaryItem = $booking->items->first();
        if (! $booking->customer || ! $primaryItem) {
            return;
        }

        $this->sendMailable(
            recipient: $booking->customer,
            mailable: new BookingRejectedMail(
                booking: $booking,
                bookingItem: $primaryItem,
                rejectionReason: $rejectionReason ?? $primaryItem->rejection_reason,
                isTeamBooking: true,
            ),
            context: [
                'event' => 'team_booking_rejected_customer',
                'booking_id' => $booking->id,
                'booking_reference' => $booking->booking_reference,
            ],
        );
    }

    /**
     * Send cancellation email once per distinct supplier on the booking.
     */
    public function sendBookingCancelledEmails(Booking $booking): void
    {
        $booking->loadMissing(['customer', 'items.supplier.supplierProfile']);

        foreach ($booking->items->groupBy('supplier_id') as $supplierItems) {
            $firstItem = $supplierItems->first();
            $supplier = $firstItem?->supplier;
            if (! $supplier || ! $firstItem) {
                continue;
            }

            $this->sendMailable(
                recipient: $supplier,
                mailable: new BookingCancelledMail(
                    booking: $booking,
                    bookingItem: $firstItem,
                    recipientName: $supplier->supplierProfile?->business_name ?? $supplier->name,
                ),
                context: [
                    'event' => 'booking_cancelled_supplier',
                    'booking_id' => $booking->id,
                    'booking_reference' => $booking->booking_reference,
                ],
            );
        }
    }

    /**
     * Calculate required downpayment amount and percentage for an accepted booking/item.
     *
     * @return array{amount: float, percentage: int}
     */
    public function calculateDownpayment(Booking $booking, ?BookingItem $item = null, bool $isTeamBooking = false): array
    {
        $payableAmount = $isTeamBooking
            ? (float) $booking->total_amount
            : (float) ($item && (float) $item->unit_price > 0
                ? $item->unit_price
                : ($item?->package?->price ?? $item?->service?->price ?? $booking->total_amount ?? 0));

        $paymentSetting = $isTeamBooking
            ? ($booking->team?->coordinator?->paymentSetting ?? $item?->supplier?->paymentSetting)
            : $item?->supplier?->paymentSetting;

        $percentage = (int) ($paymentSetting?->downpayment_percentage ?? 20);
        $amount = $percentage > 0 && $payableAmount > 0
            ? round($payableAmount * ($percentage / 100), 2)
            : 0.0;

        return [
            'amount' => $amount,
            'percentage' => $percentage,
        ];
    }

    /**
     * Send a mailable safely with email validation and structured error logging.
     *
     * @param  array<string, mixed>  $context
     */
    protected function sendMailable(User $recipient, Mailable $mailable, array $context = []): bool
    {
        $email = trim((string) $recipient->email);
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Log::warning('Skipping booking email: recipient has an invalid or missing email address.', array_merge($context, [
                'recipient_id' => $recipient->id,
                'recipient_email' => $recipient->email,
                'mailable' => $mailable::class,
            ]));

            return false;
        }

        try {
            Mail::to($email, $recipient->name)->send($mailable);

            return true;
        } catch (\Throwable $e) {
            Log::error('Booking email delivery failed: '.$e->getMessage(), array_merge($context, [
                'recipient_id' => $recipient->id,
                'recipient_email' => $email,
                'mailable' => $mailable::class,
                'exception' => $e::class,
            ]));

            return false;
        }
    }
}
