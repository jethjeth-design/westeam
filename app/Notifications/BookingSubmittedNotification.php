<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Models\BookingItem;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BookingSubmittedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Booking $booking,
        public ?BookingItem $bookingItem = null,
        public string $recipientType = 'supplier' // 'supplier', 'coordinator', 'customer'
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $isCustomer = $this->recipientType === 'customer';

        $actionUrl = $isCustomer
            ? route('customer.bookings.show', ['booking' => $this->booking->id ?? 1])
            : route('supplier.bookings.index');

        $subject = match ($this->recipientType) {
            'customer' => "Booking Request Confirmation: {$this->booking->event_name} [{$this->booking->booking_reference}]",
            'coordinator' => "New Team Package Booking: {$this->booking->event_name} [{$this->booking->booking_reference}]",
            default => "New Booking Request: {$this->booking->event_name} [{$this->booking->booking_reference}]",
        };

        $supplierItems = $this->booking->items;
        if ($supplierItems->isEmpty() && $this->bookingItem) {
            $supplierItems = collect([$this->bookingItem]);
        }

        return (new MailMessage)
            ->subject($subject)
            ->view('emails.new-booking', [
                'booking' => $this->booking,
                'bookingItem' => $this->bookingItem ?? $supplierItems->first(),
                'supplierItems' => $supplierItems,
                'recipientType' => $this->recipientType,
                'recipientName' => $notifiable->name,
                'actionUrl' => $actionUrl,
                'subject' => $subject,
            ]);
    }

    public function toArray(object $notifiable): array
    {
        $actionUrl = $this->recipientType === 'customer'
            ? route('customer.bookings.show', $this->booking->id)
            : route('supplier.bookings.index');

        return [
            'title' => 'New Booking Request',
            'message' => "Booking request {$this->booking->booking_reference} for '{$this->booking->event_name}' received.",
            'action_url' => $actionUrl,
            'category' => 'booking',
            'type' => 'booking_request',
            'icon' => '📅',
            'role' => $notifiable->role ?? $this->recipientType,
            'meta' => [
                'booking_id' => $this->booking->id,
                'booking_reference' => $this->booking->booking_reference,
                'event_name' => $this->booking->event_name,
                'booking_type' => $this->booking->booking_type,
                'total_amount' => $this->booking->total_amount,
            ],
            // Backward-compatibility keys
            'booking_id' => $this->booking->id,
            'booking_reference' => $this->booking->booking_reference,
            'event_name' => $this->booking->event_name,
            'booking_type' => $this->booking->booking_type,
            'total_amount' => $this->booking->total_amount,
        ];
    }
}
