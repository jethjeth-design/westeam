<?php

namespace App\Mail;

use App\Models\Booking;
use App\Models\BookingItem;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BookingAcceptedMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Create a new message instance.
     */
    public function __construct(
        public Booking $booking,
        public BookingItem $bookingItem,
        public float $requiredDownpayment = 0.0,
        public int $downpaymentPercentage = 0,
        public ?string $responseNotes = null,
        public bool $isTeamBooking = false,
    ) {
        $this->booking->loadMissing([
            'customer',
            'items.supplier.supplierProfile',
            'team.coordinator.supplierProfile',
            'team.coordinator.paymentSetting',
        ]);
        $this->bookingItem->loadMissing([
            'supplier.supplierProfile',
            'supplier.paymentSetting',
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
            subject: "✓ Booking Accepted: {$this->booking->event_name} - {$itemLabel}",
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        $paymentSetting = $this->isTeamBooking
            ? ($this->booking->team?->coordinator?->paymentSetting ?? $this->bookingItem->supplier?->paymentSetting)
            : $this->bookingItem->supplier?->paymentSetting;

        return new Content(
            view: 'emails.booking-accepted',
            with: [
                'booking' => $this->booking,
                'bookingItem' => $this->bookingItem,
                'status' => 'accepted',
                'requiredDownpayment' => $this->requiredDownpayment,
                'downpaymentPercentage' => $this->downpaymentPercentage,
                'paymentSetting' => $paymentSetting,
                'responseNotes' => $this->responseNotes,
                'isTeamBooking' => $this->isTeamBooking,
                'recipientName' => $this->booking->customer?->name ?? 'Valued Customer',
                'actionUrl' => route('customer.bookings.show', ['booking' => $this->booking->id]),
                'subject' => $this->envelope()->subject,
            ],
        );
    }
}
