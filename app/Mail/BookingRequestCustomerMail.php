<?php

namespace App\Mail;

use App\Models\Booking;
use App\Models\BookingItem;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BookingRequestCustomerMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Create a new message instance.
     */
    public function __construct(
        public Booking $booking,
        public ?BookingItem $bookingItem = null,
    ) {
        $this->booking->loadMissing([
            'customer',
            'items.supplier.supplierProfile',
            'team.coordinator.supplierProfile',
        ]);
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Booking Request Confirmation: {$this->booking->event_name} [{$this->booking->booking_reference}]",
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.new-booking',
            with: [
                'booking' => $this->booking,
                'bookingItem' => $this->bookingItem ?? $this->booking->items->first(),
                'supplierItems' => $this->booking->items,
                'recipientType' => 'customer',
                'recipientName' => $this->booking->customer?->name ?? 'Valued Customer',
                'actionUrl' => route('customer.bookings.show', ['booking' => $this->booking->id]),
                'subject' => $this->envelope()->subject,
            ],
        );
    }
}
