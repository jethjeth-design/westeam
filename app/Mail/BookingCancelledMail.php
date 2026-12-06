<?php

namespace App\Mail;

use App\Models\Booking;
use App\Models\BookingItem;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BookingCancelledMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Create a new message instance.
     */
    public function __construct(
        public Booking $booking,
        public BookingItem $bookingItem,
        public string $recipientName = '',
    ) {
        $this->booking->loadMissing([
            'customer',
            'items.supplier.supplierProfile',
        ]);
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Booking Cancelled: {$this->booking->event_name} [{$this->booking->booking_reference}]",
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.booking-cancelled',
            with: [
                'booking' => $this->booking,
                'bookingItem' => $this->bookingItem,
                'status' => 'cancelled',
                'recipientName' => $this->recipientName ?: 'Event Partner',
                'actionUrl' => route('supplier.bookings.index'),
                'subject' => $this->envelope()->subject,
            ],
        );
    }
}
