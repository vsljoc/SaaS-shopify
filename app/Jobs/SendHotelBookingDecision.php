<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Mail\HotelBookingDecisionMail;
use App\Models\HotelBooking;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantScope;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class SendHotelBookingDecision implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;
    public array $backoff = [10, 60, 300];

    public function __construct(public readonly string $tenantId, public readonly int $bookingId) {}

    public function handle(): void
    {
        $site = Tenant::query()->findOrFail($this->tenantId);
        $owner = User::query()->findOrFail($site->owner_id);
        TenantScope::run($site, function () use ($site, $owner): void {
            $booking = HotelBooking::query()->with('room.location')->findOrFail($this->bookingId);
            if (! in_array($booking->status, ['approved', 'rejected'], true) || $booking->decision_notified_at !== null) {
                return;
            }
            // The SMTP provider must authorize this owner address (or its domain) as a sender.
            if (app(\App\Services\SiteMailService::class)->send($site, $booking->guest_email,
                new HotelBookingDecisionMail($booking, $site->store_name, $owner->email))) {
                $booking->forceFill(['decision_notified_at' => now()])->save();
            }
        });
    }
}
