<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\Meeting;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\MeetingUpdatedNotification;

/**
 * A meeting and its ticket are two views of one request, and must never disagree:
 *
 *   IT accepts / is assigned the ticket   ->  the meeting is confirmed
 *   IT confirms the meeting on the calendar ->  the ticket is accepted (assigned, In Progress)
 *   IT declines the meeting               ->  the ticket is cancelled with the reason
 *   the requester cancels the meeting     ->  the ticket is cancelled
 *   the ticket is cancelled               ->  the meeting is cancelled
 *
 * Every method is safe to call twice (it only acts while the meeting is still active), so the
 * back-and-forth between the two sides can never loop or double-notify.
 */
class MeetingTicketSync
{
    public const CATEGORY = 'Meeting Request';

    /** The text of the ticket: everything IT needs without opening the calendar. */
    public static function describe(Meeting $meeting): string
    {
        $meeting->loadMissing('space');
        $space = $meeting->space;

        $where = $meeting->platformLabel();
        if ($space && filled($space->location) && ! $space->isVirtual()) {
            $where .= ' ('.$space->location.')';
        }

        return collect([
            'Meeting request booked on the calendar.',
            '',
            'Subject: '.$meeting->subject,
            'When: '.$meeting->whenLabel(),
            'Where: '.$where,
            $meeting->attendees ? 'Attendees: '.$meeting->attendees : null,
            filled($meeting->notes) ? 'Notes: '.$meeting->notes : null,
            '',
            $meeting->joinsClientMeeting()
                ? 'Online: staff join the client\'s own meeting from the room'.(filled($meeting->join_url) ? ' ('.$meeting->join_url.')' : '').'. No company Zoom is needed.'
                : ($meeting->usesZoom() ? 'Online: our company Zoom is added on top of the room.' : 'Online: none, the room only.'),
            '',
            $meeting->usesZoom()
                ? 'Accepting this ticket confirms the room. Add the Zoom link from the Meetings page: '.route('meetings.index')
                : 'Accepting this ticket confirms the meeting and the room.',
        ])->filter(fn ($line) => $line !== null)->implode("\n");
    }

    /** Who should hear about a change: the host once there is one, the whole IT team before that. */
    public static function itAudience(Meeting $meeting)
    {
        return $meeting->host ? collect([$meeting->host]) : User::itTeam();
    }

    /** The ticket was accepted / assigned: the meeting is now confirmed with that person as host. */
    public static function confirmFromTicket(Meeting $meeting, int $hostId): void
    {
        if ($meeting->status !== 'pending' || $meeting->hasEnded()) {
            return;
        }

        $host = User::find($hostId);
        $meeting->update([
            'status' => 'confirmed',
            'host_id' => $hostId,
            'decided_by' => $hostId,
            'decided_at' => now(),
        ]);

        $meeting->load(['requester', 'host', 'space']);
        Notifier::send($meeting->requester, new MeetingUpdatedNotification($meeting, 'confirmed', $host?->name ?? 'IT Support'));
    }

    /** IT confirmed the meeting on the calendar: accept the ticket too. */
    public static function confirmFromMeeting(Meeting $meeting, User $by, ?string $joinUrl): void
    {
        $meeting->update([
            'status' => 'confirmed',
            'host_id' => $by->id,
            'join_url' => $meeting->usesZoom() ? $joinUrl : null,
            'decided_by' => $by->id,
            'decided_at' => now(),
        ]);

        $ticket = $meeting->ticket;
        if ($ticket && ! $ticket->isFinished() && ! $ticket->assigned_to) {
            $ticket->update(['assigned_to' => $by->id, 'status' => $ticket->status === 'open' ? 'in_progress' : $ticket->status]);
            ActivityLog::record('ticket_accepted', "Accepted ticket {$ticket->ticket_number} (meeting confirmed)", ['ticket_id' => $ticket->id]);
        }

        $meeting->load(['requester', 'host', 'space']);
        Notifier::send($meeting->requester, new MeetingUpdatedNotification($meeting, 'confirmed', $by->name));
    }

    /** Close the ticket behind a meeting that will not happen, and leave a note in its thread. */
    public static function cancelTicket(Meeting $meeting, User $by, ?string $reason, string $note): void
    {
        $ticket = $meeting->ticket;
        if (! $ticket || $ticket->isFinished()) {
            return;
        }

        // Same conditional-update style the ticket screens use: it can only cancel a ticket that is still open.
        Ticket::whereKey($ticket->id)
            ->whereNotIn('status', ['closed', 'cancelled', 'resolved'])
            ->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancelled_by' => $by->id,
                'cancel_reason' => filled($reason) ? $reason : null,
            ]);

        $ticket->comments()->create([
            'user_id' => $by->id,
            'body' => $note.(filled($reason) ? "\nReason: {$reason}" : ''),
        ]);
    }

    /** The requester moved the meeting: refresh the ticket text and say so in its thread. */
    public static function rescheduled(Meeting $meeting, User $by): void
    {
        $ticket = $meeting->ticket;
        if (! $ticket || $ticket->isFinished()) {
            return;
        }

        $meeting->loadMissing('space');
        $ticket->update(['description' => self::describe($meeting)]);
        $ticket->comments()->create([
            'user_id' => $by->id,
            'body' => 'Meeting moved to '.$meeting->whenLabel().'.',
        ]);
    }

    /** The ticket itself was cancelled (by the requester, IT or an admin): the meeting goes with it. */
    public static function ticketCancelled(Ticket $ticket, User $by, ?string $reason): void
    {
        $meeting = Meeting::active()->where('ticket_id', $ticket->id)->first();
        if (! $meeting) {
            return;
        }

        $meeting->update([
            'status' => 'cancelled',
            'cancelled_at' => now(),
            'decision_note' => $reason,
            'decided_by' => $by->id,
            'decided_at' => now(),
        ]);

        // When the requester withdrew it, IT should hear (the ticket screens only tell the requester).
        if ($ticket->user_id === $by->id) {
            $meeting->load(['requester', 'host', 'space']);
            Notifier::send(self::itAudience($meeting), new MeetingUpdatedNotification($meeting, 'cancelled', $by->name, $reason));
        }
    }
}
