<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A meeting booked on the calendar (instead of raising a ticket for it).
 *
 * Life of a meeting:  pending  ->  confirmed  (IT accepts, adds the Zoom link)
 *                              ->  declined   (IT cannot make it, gives a reason)
 *                     pending / confirmed -> cancelled (by the requester, IT or an admin)
 * "Completed" is not stored: a confirmed meeting whose end time has passed simply shows as completed.
 *
 * Pending and confirmed meetings both HOLD their time slot, so two people can never
 * book the same host at the same time (see App\Support\MeetingScheduler).
 */
class Meeting extends Model
{
    public const STATUS_LABELS = [
        'pending' => 'Awaiting confirmation',
        'confirmed' => 'Confirmed',
        'declined' => 'Declined',
        'cancelled' => 'Cancelled',
        'completed' => 'Completed',
    ];

    public const PLATFORMS = [
        'zoom' => 'Zoom',
        'in_person' => 'In person',
    ];

    /** Statuses that still hold a time slot. */
    public const ACTIVE = ['pending', 'confirmed'];

    /**
     * Words that suggest someone is trying to raise a TICKET for a meeting. Used by the ticket form
     * (live notice) and by TicketController::store() (safety net). Both must match.
     * No "/" characters here: the same text is used in PHP and in JavaScript.
     */
    public const PLATFORM_PATTERN = '\b(zoom|google\s*meet|ms\s*teams|microsoft\s*teams|teams\s*(meeting|call)|webex|video\s*(call|conference|meeting))\b';
    public const INTENT_PATTERN = '\b(meeting|meet|schedule|scheduled|book|booking|set\s*up|setup|invite|host|hosting|webinar|appointment|conference|session|training|link|reserve)\b';

    protected $fillable = [
        'user_id', 'host_id', 'ticket_id', 'space_id', 'subject', 'notes', 'attendees', 'platform', 'with_zoom', 'online_type',
        'starts_at', 'ends_at', 'status', 'join_url', 'decision_note',
        'decided_by', 'decided_at', 'cancelled_at', 'finished_at', 'reschedule_count',
    ];

    protected $casts = [
        'with_zoom' => 'boolean',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'decided_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_id');
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function space(): BelongsTo
    {
        return $this->belongsTo(MeetingSpace::class, 'space_id');
    }

    /** Meetings that still hold their slot. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', self::ACTIVE);
    }

    /** Meetings that overlap the window [start, end) — touching end-to-start is NOT an overlap. */
    public function scopeOverlapping(Builder $query, Carbon $start, Carbon $end): Builder
    {
        return $query->where('starts_at', '<', $end)->where('ends_at', '>', $start);
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE, true);
    }

    public function hasEnded(): bool
    {
        return $this->ends_at->lte(now());
    }

    /** The status people see: a confirmed meeting that is over reads "completed". */
    public function displayStatus(): string
    {
        return ($this->status === 'confirmed' && $this->hasEnded()) ? 'completed' : $this->status;
    }

    /** Does this meeting need a Zoom link? True for Zoom-only meetings and for a room meeting with Zoom added. */
    public function usesZoom(): bool
    {
        return $this->platform === 'zoom' || (bool) $this->with_zoom;
    }

    /** Staff join the CLIENT's own Zoom / Google Meet / Teams from the room (no company Zoom account is used). */
    public function joinsClientMeeting(): bool
    {
        return $this->online_type === 'client';
    }

    /** Where it happens: the room (and branch), plus the online part when there is one. */
    public function platformLabel(): string
    {
        $label = $this->space?->fullName()
            ?? (self::PLATFORMS[$this->platform] ?? ucfirst(str_replace('_', ' ', (string) $this->platform)));

        if ($this->joinsClientMeeting()) {
            return $label." + client's online meeting";
        }

        return ($this->with_zoom && $this->platform !== 'zoom') ? $label.' + Zoom' : $label;
    }

    /** "Mon, Dec 1 · 9:00 – 9:30 AM" */
    public function whenLabel(): string
    {
        return $this->starts_at->format('D, M j').' · '.$this->starts_at->format('g:i').' – '.$this->ends_at->format('g:i A');
    }

    /** Does this text look like a request to set up a meeting on a video platform? */
    public static function looksLikeMeetingRequest(?string $text): bool
    {
        $text = (string) $text;

        return $text !== ''
            && preg_match('/'.self::PLATFORM_PATTERN.'/i', $text) === 1
            && preg_match('/'.self::INTENT_PATTERN.'/i', $text) === 1;
    }

    /**
     * The shape the calendar page uses. $viewer decides which buttons that person gets.
     */
    public function toCalendarArray(User $viewer): array
    {
        $manager = $viewer->isAdmin() || $viewer->isItSupport();
        $mine = $this->user_id === $viewer->id;
        $display = $this->displayStatus();
        $upcoming = $this->isActive() && ! $this->hasEnded();
        $canSee = $mine || $manager;

        return [
            'id' => $this->id,
            'subject' => $this->subject,
            'notes' => $this->notes,
            'attendees' => $this->attendees,
            'platform' => $this->platform,
            'with_zoom' => (bool) $this->with_zoom,
            'uses_zoom' => $this->usesZoom(),
            'online_type' => $this->online_type ?: ($this->usesZoom() ? 'zoom' : 'none'),
            'platform_label' => $this->platformLabel(),
            'space_id' => $this->space_id,
            'space_color' => $this->space?->color ?: '#1a6b3c',
            'status' => $display,
            'status_label' => self::STATUS_LABELS[$display] ?? ucfirst($display),
            'date' => $this->starts_at->toDateString(),
            'start' => $this->starts_at->format('Y-m-d\TH:i:s'),
            'end' => $this->ends_at->format('Y-m-d\TH:i:s'),
            'time_label' => $this->starts_at->format('g:i').' – '.$this->ends_at->format('g:i A'),
            'when_label' => $this->whenLabel(),
            'minutes' => (int) round($this->starts_at->diffInMinutes($this->ends_at)),
            'requester' => $this->requester?->name,
            'host' => $this->host?->name,
            'join_url' => $this->join_url,
            'decision_note' => $this->decision_note,
            'ticket' => $this->ticket ? ($this->ticket->ticket_number.' · '.$this->ticket->title) : null,
            'ticket_url' => ($this->ticket && $canSee) ? route('tickets.show', $this->ticket) : null,
            'mine' => $mine,
            'hosting' => $this->host_id !== null && $this->host_id === $viewer->id,
            'anon' => false,
            'upcoming' => $upcoming,
            'can_reschedule' => $upcoming && $canSee,
            'can_cancel' => $upcoming && $canSee,
            // Any IT Support / admin can answer a request: accepting it is the same as accepting its ticket.
            'can_decide' => $manager && $this->status === 'pending' && ! $this->hasEnded(),
            'can_link' => $manager && ($this->usesZoom() || $this->joinsClientMeeting()) && $this->status === 'confirmed' && $upcoming,
            // Running right now: whoever is in it can end it early and free the rest of the time.
            'can_finish' => $canSee && $this->status === 'confirmed' && $this->starts_at->lte(now()) && $this->ends_at->gt(now()),
            'finished_early' => $this->finished_at !== null,
        ];
    }

    /**
     * What OTHER people may see of a meeting: only that the slot is taken, so a time in Zoom or a room is
     * obviously not free. No title, no names, no notes.
     */
    public function toAnonArray(User $viewer): array
    {
        return array_merge($this->toCalendarArray($viewer), [
            'subject' => 'Booked',
            'notes' => null,
            'attendees' => null,
            'requester' => null,
            'host' => null,
            'join_url' => null,
            'decision_note' => null,
            'ticket' => null,
            'ticket_url' => null,
            'mine' => false,
            'hosting' => false,
            'anon' => true,
            'can_reschedule' => false,
            'can_cancel' => false,
            'can_decide' => false,
            'can_link' => false,
            'can_finish' => false,
        ]);
    }
}
