<?php

namespace App\Mail;

use App\Models\Booking;
use App\Models\BookingItem;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

class NewBookingSupplierMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Create a new message instance.
     *
     * @param  Collection<int, BookingItem>  $supplierItems
     */
    public function __construct(
        public Booking $booking,
        public ?BookingItem $bookingItem = null,
        public Collection $supplierItems = new Collection,
        public string $recipientName = '',
        public bool $isCoordinator = false,
    ) {
        $this->booking->loadMissing([
            'customer',
            'items.supplier.supplierProfile',
            'team.coordinator.supplierProfile',
        ]);

        if ($this->supplierItems->isEmpty() && $this->bookingItem) {
            $this->supplierItems = collect([$this->bookingItem]);
        }
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        $subject = $this->isCoordinator
            ? "New Team Package Booking: {$this->booking->event_name} [{$this->booking->booking_reference}]"
            : "New Booking Request: {$this->booking->event_name} [{$this->booking->booking_reference}]";

        return new Envelope(
            subject: $subject,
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
                'bookingItem' => $this->bookingItem ?? $this->supplierItems->first(),
                'supplierItems' => $this->supplierItems,
                'recipientType' => $this->isCoordinator ? 'coordinator' : 'supplier',
                'recipientName' => $this->recipientName ?: 'Event Partner',
                'actionUrl' => route('supplier.bookings.index'),
                'subject' => $this->envelope()->subject,
            ],
        );
    }
}
