<?php

namespace App\Mail;

use App\Models\Booking;
use App\Models\BookingItem;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BookingRejectedMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Create a new message instance.
     */
    public function __construct(
        public Booking $booking,
        public BookingItem $bookingItem,
        public ?string $rejectionReason = null,
        public bool $isTeamBooking = false,
    ) {
        $this->booking->loadMissing([
            'customer',
            'items.supplier.supplierProfile',
            'team.coordinator.supplierProfile',
        ]);
        $this->bookingItem->loadMissing([
            'supplier.supplierProfile',
        ]);
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        $itemLabel = $this->isTeamBooking
            ? ($this->booking->team?->name ?? $this->bookingItem->item_name)
            : $this->bookingItem->item_name;

        return new Envelope(
            subject: "Booking Request Declined: {$this->booking->event_name} - {$itemLabel}",
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.booking-rejected',
            with: [
                'booking' => $this->booking,
                'bookingItem' => $this->bookingItem,
                'status' => 'rejected',
                'rejectionReason' => $this->rejectionReason,
                'isTeamBooking' => $this->isTeamBooking,
                'recipientName' => $this->booking->customer?->name ?? 'Valued Customer',
                'actionUrl' => route('customer.bookings.show', ['booking' => $this->booking->id]),
                'subject' => $this->envelope()->subject,
            ],
        );
    }
}
