<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Ticket extends Model
{
    use HasFactory;

    /**
     * How each status is shown to people. The stored value for "Pending User" stays `pending`
     * (so nothing in the database or the filters changes) — only its label does.
     * "Pending Backend" (`pending_backend`) is for tickets whose fix happens on the server
     * side (spam filtering, cPanel, mail or hosting settings) — IT owns it, the user isn't being waited on.
     * Always use Ticket::statusLabel() instead of formatting the raw value.
     */
    public const STATUS_LABELS = [
        'open' => 'Open',
        'in_progress' => 'In Progress',
        'pending' => 'Pending User',
        'pending_backend' => 'Pending Backend',
        'pending_vendor' => 'Awaiting Vendor',
        'resolved' => 'Resolved',
        'closed' => 'Closed',
        'cancelled' => 'Cancelled',
    ];

    /**
     * While a ticket sits in one of these statuses the resolution clock is stopped:
     * it is waiting on the user, on a server-side fix, or on a vendor — not on IT's own work.
     */
    public const PAUSED_STATUSES = ['pending', 'pending_backend', 'pending_vendor'];

    public static function statusLabel(?string $status): string
    {
        return self::STATUS_LABELS[$status] ?? ucfirst(str_replace('_', ' ', (string) $status));
    }

    protected $fillable = [
        'user_id',
        'on_behalf_of_user_id',
        'on_behalf_of_name',
        'assigned_to',
        'department',
        'location',
        'title',
        'description',
        'attachment_path',
        'attachment_name',
        'vendor_name',
        'vendor_reference',
        'vendor_expected_at',
        'vendor_sent_at',
        'vendor_returned_at',
        'asset_id',
        'asset_marked_repair',
        'category',
        'subcategory',
        'priority',
        'status',
        'resolved_at',
        'paused_at',
        'paused_seconds',
        'approved_at',
        'solution',
        'closed_at',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
    ];

    protected $casts = [
        'resolved_at' => 'datetime',
        'paused_at' => 'datetime',
        'paused_seconds' => 'integer',
        'approved_at' => 'datetime',
        'closed_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'vendor_expected_at' => 'date',
        'vendor_sent_at' => 'datetime',
        'vendor_returned_at' => 'datetime',
        'asset_marked_repair' => 'boolean',
    ];


    /** True while the resolution clock is stopped (Pending User / Pending Backend / Awaiting Vendor). */
    public function isClockPaused(): bool
    {
        return in_array($this->status, self::PAUSED_STATUSES, true);
    }

    /**
     * The column changes that start or stop the clock when the status moves from $old to $new.
     * Merge the result into the ticket update, however the status was changed:
     *   - running -> paused : remember when the pause began
     *   - paused  -> running (or resolved/closed) : add the pause to paused_seconds
     *   - paused  -> paused : nothing, the clock simply stays stopped
     */
    public function clockUpdates(string $old, string $new): array
    {
        $wasPaused = in_array($old, self::PAUSED_STATUSES, true);
        $nowPaused = in_array($new, self::PAUSED_STATUSES, true);

        if (! $wasPaused && $nowPaused) {
            return ['paused_at' => now()];
        }

        if ($wasPaused && ! $nowPaused) {
            $since = $this->paused_at ?? $this->updated_at ?? now();

            return [
                'paused_at' => null,
                'paused_seconds' => (int) $this->paused_seconds + max(0, (int) $since->diffInSeconds(now())),
            ];
        }

        return [];
    }

    /** Total seconds the clock has been stopped, including a pause that is still going on. */
    public function totalPausedSeconds(): int
    {
        $total = (int) $this->paused_seconds;

        if ($this->paused_at) {
            $total += max(0, (int) $this->paused_at->diffInSeconds($this->resolved_at ?? now()));
        }

        return $total;
    }

    /**
     * Working time on the ticket in minutes: created -> resolved (or now, if still open)
     * minus every period it spent paused. Never negative.
     */
    public function resolutionMinutes(): float
    {
        $end = $this->resolved_at ?? now();
        $seconds = $this->created_at->diffInSeconds($end) - $this->totalPausedSeconds();

        return max(0, $seconds) / 60;
    }

    /**
     * The colleague this ticket was raised for, when somebody else had to
     * submit it on their behalf (e.g. their machine wouldn't boot).
     */
    public function onBehalfOf()
    {
        return $this->belongsTo(User::class, 'on_behalf_of_user_id');
    }

    /**
     * Who the ticket is actually about — the colleague if it was raised on
     * someone's behalf, otherwise the person who submitted it.
     */
    public function affectedPersonName(): string
    {
        if ($this->on_behalf_of_user_id) {
            return $this->onBehalfOf?->name ?? $this->on_behalf_of_name ?? $this->creator->name;
        }

        return $this->on_behalf_of_name ?? $this->creator->name;
    }

    public function isOnBehalf(): bool
    {
        return $this->on_behalf_of_user_id !== null || filled($this->on_behalf_of_name);
    }

    /**
     * Closed is a terminal state — status, assignment, and comments all
     * lock once a ticket gets here. Used throughout the ticket page and
     * controller instead of repeating the raw string comparison.
     */
    public function isClosed(): bool
    {
        return $this->status === 'closed';
    }

    /**
     * Withdrawn before IT Support picked it up. Like Closed, this is final.
     */
    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    /**
     * What to show where a ticket's handler goes. A cancelled ticket was never
     * picked up, but it isn't waiting for anyone either — so it reads "N/A",
     * never "Unassigned".
     */
    public function assigneeLabel(): string
    {
        return $this->assignee->name ?? ($this->isCancelled() ? 'N/A' : 'Unassigned');
    }

    /** Closed or cancelled — nothing about the ticket can change any more. */
    public function isFinished(): bool
    {
        return $this->isClosed() || $this->isCancelled();
    }

    /**
     * A ticket can only be cancelled while nobody has accepted it: still
     * Open and not assigned to an agent.
     */
    public function canBeCancelled(): bool
    {
        return $this->status === 'open' && $this->assigned_to === null;
    }

    /**
     * The requester has confirmed that the resolved ticket is really fixed.
     */
    public function isApproved(): bool
    {
        return $this->approved_at !== null;
    }

    /**
     * IT Support marked it Resolved, but the requester hasn't approved yet.
     */
    public function isAwaitingApproval(): bool
    {
        return $this->status === 'resolved' && ! $this->isApproved();
    }

    /**
     * A ticket can only be closed once IT has marked it Resolved. The
     * requester's confirmation now happens off-platform (a call or message
     * from IT before closing), so it's a process step, not a system gate.
     */
    public function canBeClosed(): bool
    {
        return $this->status === 'resolved';
    }

    /**
     * Fingerprint of everything the ticket panel shows (status, owner,
     * approval, solution...). The live poll compares this with the one the
     * browser already has, and only sends new HTML when it differs.
     */
    public function liveHash(): string
    {
        return md5(implode('|', [
            $this->status,
            $this->priority,
            $this->assigned_to,
            $this->asset_id,
            $this->resolved_at?->timestamp,
            $this->approved_at?->timestamp,
            $this->closed_at?->timestamp,
            $this->cancelled_at?->timestamp,
            $this->updated_at?->timestamp,
            $this->solution,
        ]));
    }

    /**
     * Fingerprint of what decides the comment box: closed, assigned or not.
     */
    public function threadHash(): string
    {
        if ($this->isCancelled()) {
            return 'cancelled';
        }

        return $this->isClosed() ? 'closed' : ($this->assigned_to ? 'assigned' : 'unassigned');
    }

    /** The device this ticket is about (e.g. the printer at the vendor), if IT recorded one. */
    public function asset()
    {
        return $this->belongsTo(Asset::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function canceller()
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** The meeting behind a "Meeting Request" ticket, if this is one. */
    public function meeting()
    {
        return $this->hasOne(Meeting::class);
    }

    public function comments()
    {
        return $this->hasMany(TicketComment::class)->latest();
    }

    public function attachments()
    {
        return $this->hasMany(TicketAttachment::class)->orderBy('id');
    }

    public function getAttachmentUrlAttribute(): ?string
    {
        return $this->attachment_path ? \Illuminate\Support\Facades\Storage::url($this->attachment_path) : null;
    }

    /**
     * A professional, branded ticket reference (e.g. "INC00001") used anywhere
     * the ticket ID is shown to a user, instead of the raw database "#1".
     */
    public function getTicketNumberAttribute(): string
    {
        return 'INC'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }
}
