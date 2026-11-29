<?php

namespace App\Observers;

use App\Models\Meeting;
use App\Models\Ticket;
use App\Support\MeetingTicketSync;

/**
 * Keeps a meeting in step with its ticket without touching the ticket screens:
 * the moment IT accepts the ticket (or an admin assigns it), the meeting is confirmed.
 */
class TicketMeetingObserver
{
    public function updated(Ticket $ticket): void
    {
        if (! $ticket->wasChanged('assigned_to') || ! $ticket->assigned_to) {
            return;
        }

        $meeting = Meeting::where('ticket_id', $ticket->id)->where('status', 'pending')->first();

        if ($meeting) {
            MeetingTicketSync::confirmFromTicket($meeting, (int) $ticket->assigned_to);
        }
    }
}
