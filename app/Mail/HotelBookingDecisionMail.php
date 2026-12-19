<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\HotelBooking;
use Illuminate\Mail\Mailable;

class HotelBookingDecisionMail extends Mailable
{
    public function __construct(
        public readonly HotelBooking $booking,
        public readonly string $hotelName,
        public readonly string $senderEmail,
    ) {}

    public function build(): self
    {
        return $this->from($this->senderEmail, $this->hotelName)
            ->subject($this->booking->status === 'approved' ? 'Your stay is confirmed' : 'Update on your stay request')
            ->view('emails.hotel-booking-decision');
    }
}
