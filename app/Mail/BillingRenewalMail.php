<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;

/** Plan renewal from the wallet: a reminder to add money, a failed or stopped renewal, or a receipt. */
class BillingRenewalMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $kind, public readonly string $workspace, public readonly string $plan,
        public readonly string $amount, public readonly string $date, public readonly ?string $link,
    ) {}

    public function build(): self
    {
        $subject = match ($this->kind) {
            'reminder' => 'Add money to renew your '.$this->plan.' plan',
            'failed' => 'Your '.$this->plan.' plan could not renew',
            'stopped' => 'Your '.$this->plan.' plan will not renew',
            default => 'Receipt: '.$this->plan.' plan renewed',
        };

        return $this->subject($subject)->view('emails.billing-renewal');
    }
}
