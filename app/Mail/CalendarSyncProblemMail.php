<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Calendar\Connection;
use Illuminate\Mail\Mailable;

/** Sent once when a connected calendar stops working, so the host can connect it again. */
class CalendarSyncProblemMail extends Mailable
{
    public function __construct(public readonly Connection $connection) {}

    public function build(): self
    {
        return $this->subject('Reconnect your '.$this->connection->label())->view('emails.calendar-sync-problem', [
            'url' => route('calendar.availability', ['workspace' => $this->connection->workspace_id]).'#connected-calendars',
        ]);
    }
}
