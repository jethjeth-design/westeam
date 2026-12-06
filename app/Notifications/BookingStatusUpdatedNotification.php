<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Models\BookingItem;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BookingStatusUpdatedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Booking $booking,
        public BookingItem $bookingItem,
        public string $status, // 'accepted', 'rejected', 'completed', 'cancelled'
        public ?string $rejectionReason = null,
        public ?string $responseNotes = null
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $statusUpper = strtoupper($this->status);
        $subject = match ($this->status) {
            'accepted' => "✓ Booking Accepted: {$this->booking->event_name} - {$this->bookingItem->item_name}",
            'rejected' => "Booking Request Declined: {$this->booking->event_name} - {$this->bookingItem->item_name}",
            'cancelled' => "Booking Cancelled: {$this->booking->event_name} [{$this->booking->booking_reference}]",
            default => "Booking Status Update [{$statusUpper}]: {$this->booking->event_name}",
        };

        $view = match ($this->status) {
            'accepted' => 'emails.booking-accepted',
            'rejected' => 'emails.booking-rejected',
            'cancelled' => 'emails.booking-cancelled',
            default => 'emails.booking-accepted',
        };

        $actionUrl = route('customer.bookings.show', ['booking' => $this->booking->id ?? 1]);

        $paymentSetting = $this->bookingItem->supplier?->paymentSetting;
        $downpaymentPercentage = (int) ($paymentSetting?->downpayment_percentage ?? 20);
        $payableAmount = (float) ($this->bookingItem->unit_price > 0
            ? $this->bookingItem->unit_price
            : ($this->booking->total_amount ?? 0));
        $requiredDownpayment = $downpaymentPercentage > 0 && $payableAmount > 0
            ? round($payableAmount * ($downpaymentPercentage / 100), 2)
            : 0.0;

        return (new MailMessage)
            ->subject($subject)
            ->view($view, [
                'booking' => $this->booking,
                'bookingItem' => $this->bookingItem,
                'status' => $this->status,
                'requiredDownpayment' => $requiredDownpayment,
                'downpaymentPercentage' => $downpaymentPercentage,
                'paymentSetting' => $paymentSetting,
                'rejectionReason' => $this->rejectionReason,
                'responseNotes' => $this->responseNotes,
                'recipientName' => $notifiable->name,
                'actionUrl' => $actionUrl,
                'subject' => $subject,
            ]);
    }

    public function toArray(object $notifiable): array
    {
        $statusLabel = ucfirst($this->status);
        $icon = match ($this->status) {
            'accepted' => '✅',
            'rejected' => '❌',
            'completed' => '🎉',
            'cancelled' => '🚫',
            default => '📅',
        };

        $supplierName = $this->bookingItem->supplier?->supplierProfile?->business_name ?? ($this->bookingItem->supplier?->name ?? 'Event Partner');
        $message = match ($this->status) {
            'accepted' => "{$supplierName} accepted '{$this->bookingItem->item_name}' for '{$this->booking->event_name}'.",
            'rejected' => "{$supplierName} declined '{$this->bookingItem->item_name}'".($this->rejectionReason ? ": {$this->rejectionReason}" : '.'),
            'completed' => "{$supplierName} marked '{$this->bookingItem->item_name}' as completed.",
            'cancelled' => "Booking '{$this->booking->event_name}' [{$this->booking->booking_reference}] has been cancelled.",
            default => "Booking status for '{$this->bookingItem->item_name}' is now {$this->status}.",
        };

        $actionUrl = ($notifiable->role ?? null) === 'supplier'
            ? route('supplier.bookings.index')
            : route('customer.bookings.show', $this->booking->id);

        return [
            'title' => "Booking {$statusLabel}: {$this->bookingItem->item_name}",
            'message' => $message,
            'action_url' => $actionUrl,
            'category' => 'booking',
            'type' => 'booking_'.$this->status,
            'icon' => $icon,
            'role' => $notifiable->role ?? null,
            'meta' => [
                'booking_id' => $this->booking->id,
                'booking_reference' => $this->booking->booking_reference,
                'booking_item_id' => $this->bookingItem->id,
                'item_name' => $this->bookingItem->item_name,
                'status' => $this->status,
                'rejection_reason' => $this->rejectionReason,
            ],
            // Backward-compatibility keys
            'booking_id' => $this->booking->id,
            'booking_reference' => $this->booking->booking_reference,
            'booking_item_id' => $this->bookingItem->id,
            'item_name' => $this->bookingItem->item_name,
            'status' => $this->status,
            'rejection_reason' => $this->rejectionReason,
        ];
    }
}
