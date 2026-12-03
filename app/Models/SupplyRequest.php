<?php

namespace App\Models;

use App\Http\Requests\StoreTicketRequest;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * A staff request for a supply item. It first waits for a department head:
 *   for_approval -> waiting for a department head; no ticket yet and no stock reserved
 *   declined     -> a department head said no (the reason is kept); no ticket is made
 * Once approved it becomes a ticket and lives there:
 *   pending   -> waiting for IT Support; the quantity is reserved
 *   issued    -> ticket was Resolved and the stock was taken out automatically
 *   short     -> ticket was Resolved but there wasn't enough stock to deduct (needs a manual fix)
 * A request whose ticket gets cancelled is shown as "cancelled" and stops reserving stock.
 */
class SupplyRequest extends Model
{
    public const STATUS_LABELS = [
        'for_approval' => 'Waiting for approval',
        'declined' => 'Declined',
        'pending' => 'Pending',
        'issued' => 'Issued',
        'short' => 'Needs attention',
        'cancelled' => 'Cancelled',
    ];

    protected $fillable = [
        'batch_id',
        'supply_id',
        'ticket_id',
        'user_id',
        'quantity',
        'purpose',
        'urgency',
        'status',
        'issued_at',
        'issued_by',
        'approved_by',
        'approved_at',
        'declined_by',
        'declined_at',
        'decline_reason',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'issued_at' => 'datetime',
            'approved_at' => 'datetime',
            'declined_at' => 'datetime',
        ];
    }

    public function supply()
    {
        return $this->belongsTo(Supply::class);
    }

    /**
     * Every item of the request this row belongs to (this row included), when the request asked for
     * several items at once. Rows of the same request share `batch_id`.
     */
    public function batchItems()
    {
        return $this->hasMany(self::class, 'batch_id', 'batch_id')->orderBy('id');
    }

    /** All items of this request, in order — a single row for an ordinary one-item request. */
    public function lines(): \Illuminate\Support\Collection
    {
        if (! $this->batch_id) {
            return collect([$this]);
        }

        $lines = $this->relationLoaded('batchItems') ? $this->batchItems : $this->batchItems()->with('supply')->get();

        return $lines->isEmpty() ? collect([$this]) : $lines->values();
    }

    public function isBatch(): bool
    {
        return $this->lines()->count() > 1;
    }

    /** "1 × Black ink, 2 × Cyan ink and 2 more" — a short description for messages and logs. */
    public function lineSummary(int $limit = 3): string
    {
        $parts = $this->lines()->map(fn (self $l) => number_format($l->quantity).' × '.($l->supply?->name ?? 'a removed item'));

        if ($parts->count() <= $limit) {
            return $parts->implode(', ');
        }

        return $parts->take($limit)->implode(', ').' and '.($parts->count() - $limit).' more';
    }

    /** One row per request in lists: the first item of a batch stands for the whole batch. */
    public function scopeLeaders(Builder $query): Builder
    {
        return $query->where(function ($q) {
            $q->whereNull('supply_requests.batch_id')
                ->orWhereIn('supply_requests.id', DB::table('supply_requests as sr_first')
                    ->selectRaw('MIN(sr_first.id)')
                    ->whereNotNull('sr_first.batch_id')
                    ->groupBy('sr_first.batch_id'));
        });
    }

    public function ticket()
    {
        return $this->belongsTo(Ticket::class);
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function issuer()
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function decliner()
    {
        return $this->belongsTo(User::class, 'declined_by');
    }

    /** Waiting for a department head — it has no ticket yet and reserves nothing. */
    public function scopeAwaitingApproval(Builder $query): Builder
    {
        return $query->where('supply_requests.status', 'for_approval');
    }

    /**
     * The requests waiting for this particular person: those routed to them (see User::approversFor),
     * or all of them for an admin. Never their own.
     */
    public static function awaitingFor(User $approver): Builder
    {
        $ids = static::query()->awaitingApproval()
            ->where('user_id', '!=', $approver->id)
            ->with('requester')
            ->get()
            ->filter(fn (self $r) => $r->requester && $approver->isApproverFor($r->requester))
            ->pluck('id');

        return static::query()->leaders()->whereIn('supply_requests.id', $ids);
    }

    /** Anything not finished yet from the requester's point of view: awaiting approval, or approved and waiting for IT. */
    public function scopeInProgress(Builder $query): Builder
    {
        return $query->where(function ($q) {
            $q->where('supply_requests.status', 'for_approval')
                ->orWhere(fn ($p) => $p->active());
        });
    }

    /** Still waiting for IT, and its ticket hasn't been cancelled — i.e. it reserves stock. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('supply_requests.status', 'pending')
            ->whereHas('ticket', fn ($t) => $t->where('status', '!=', 'cancelled'));
    }

    /** What to show people: a pending request on a cancelled ticket is simply cancelled. */
    public function getDisplayStatusAttribute(): string
    {
        if ($this->status === 'pending' && $this->ticket?->status === 'cancelled') {
            return 'cancelled';
        }

        return $this->status;
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->display_status] ?? ucfirst($this->display_status);
    }

    public function isAwaitingApproval(): bool
    {
        return $this->status === 'for_approval';
    }

    /**
     * The rows that are decided together: every item of this request. A batch is all or nothing.
     * Locked so two people cannot decide the same request at the same time.
     */
    private function lockedGroup(): \Illuminate\Support\Collection
    {
        $query = static::query()->lockForUpdate();
        $query = $this->batch_id ? $query->where('batch_id', $this->batch_id) : $query->whereKey($this->getKey());

        return $query->orderBy('id')->get();
    }

    /**
     * A department head approves: re-check the stock of every item, then create ONE ticket for IT Support.
     * Stock is only reserved from this moment (the items become "pending"). Safe against two heads
     * clicking at once — the rows are locked and only a request still awaiting approval is acted on.
     *
     * @throws DomainException when it was already handled or there isn't enough stock of an item any more
     */
    public function approveBy(User $head): Ticket
    {
        return DB::transaction(function () use ($head) {
            $rows = $this->lockedGroup();

            if ($rows->isEmpty() || $rows->contains(fn (self $r) => $r->status !== 'for_approval')) {
                throw new DomainException('This request was already handled by another department head.');
            }

            $requester = $rows->first()->requester;

            if (! $requester) {
                throw new DomainException('The person who made this request no longer has an account.');
            }

            if (blank($requester->department?->name) || blank($requester->location)) {
                throw new DomainException("{$requester->name}'s profile has no department or branch set, so a ticket can't be created. Ask an administrator to complete it.");
            }

            // Lock the items in a fixed order (no deadlocks) and check every one before changing anything.
            $supplies = Supply::query()->whereIn('id', $rows->pluck('supply_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $problems = [];

            foreach ($rows as $row) {
                $supply = $supplies->get($row->supply_id);
                $available = $supply?->available_quantity ?? 0;

                if (! $supply || $available < $row->quantity) {
                    $name = $supply?->name ?? 'a removed item';
                    $problems[] = $available > 0
                        ? "Only {$available} {$supply->unit} of {$name} are available now — less than the {$row->quantity} requested."
                        : "{$name} is out of stock or fully reserved right now.";
                }
            }

            if ($problems) {
                throw new DomainException(implode(' ', $problems).' You can decline and ask the requester to send a smaller request.');
            }

            $first = $rows->first();
            $lines = $rows->map(function (self $row) use ($supplies) {
                $supply = $supplies->get($row->supply_id);

                return "{$row->quantity} {$supply->unit} × {$supply->name} ({$supply->code})";
            });

            $shipFrom = $rows->map(fn (self $row) => $supplies->get($row->supply_id))
                ->filter(fn (Supply $supply) => $supply->location !== $requester->location)
                ->map(fn (Supply $supply) => $supply->branch_name)
                ->unique()
                ->values();

            $shipNote = $shipFrom->isNotEmpty()
                ? "\nStock is at {$shipFrom->implode(' and ')}; deliver to {$requester->branch_name}."
                : '';

            $what = $rows->count() === 1
                ? "Supply request: {$lines->first()}\n"
                : 'Supply request: '.$rows->count()." items\n".$lines->map(fn ($l) => "  • {$l}")->implode("\n")."\n";

            $ticket = Ticket::create([
                'user_id' => $requester->id,
                'department' => $requester->department->name,
                'location' => trim($requester->branch_name.' Office'),
                'category' => StoreTicketRequest::SUPPLY_CATEGORY,
                'subcategory' => $rows->count() === 1 ? $supplies->get($first->supply_id)->name : $rows->count().' items',
                'title' => StoreTicketRequest::SUPPLY_CATEGORY,
                'priority' => $first->urgency === 'urgent' ? 'high' : 'medium',
                'status' => 'open',
                'description' => $what
                    ."Needed for: {$first->purpose}\n"
                    ."Approved by: {$head->name}".($head->position?->name ? " ({$head->position->name})" : '').' on '.now()->format('M j, Y g:i A').$shipNote,
            ]);

            foreach ($rows as $row) {
                $row->update([
                    'ticket_id' => $ticket->id,
                    'status' => 'pending',
                    'approved_by' => $head->id,
                    'approved_at' => now(),
                ]);
            }

            $this->setRawAttributes($rows->firstWhere('id', $this->getKey())?->getAttributes() ?? $first->getAttributes(), true);
            $this->unsetRelation('batchItems');

            return $ticket;
        });
    }

    /** A department head says no (to the whole request). Nothing was reserved, so there is nothing to give back. */
    public function declineBy(User $head, string $reason): void
    {
        DB::transaction(function () use ($head, $reason) {
            $rows = $this->lockedGroup();

            if ($rows->isEmpty() || $rows->contains(fn (self $r) => $r->status !== 'for_approval')) {
                throw new DomainException('This request was already handled by another department head.');
            }

            foreach ($rows as $row) {
                $row->update([
                    'status' => 'declined',
                    'declined_by' => $head->id,
                    'declined_at' => now(),
                    'decline_reason' => $reason,
                ]);
            }

            $this->setRawAttributes($rows->firstWhere('id', $this->getKey())?->getAttributes() ?? $rows->first()->getAttributes(), true);
            $this->unsetRelation('batchItems');
        });
    }

    /** The requester changes their mind while it is still waiting for approval (the whole request is cancelled). */
    public function cancelWhileWaiting(): void
    {
        DB::transaction(function () {
            $rows = $this->lockedGroup();

            if ($rows->isEmpty() || $rows->contains(fn (self $r) => $r->status !== 'for_approval')) {
                throw new DomainException('This request can no longer be cancelled — it was already handled.');
            }

            foreach ($rows as $row) {
                $row->update(['status' => 'cancelled']);
            }

            $this->setRawAttributes($rows->firstWhere('id', $this->getKey())?->getAttributes() ?? $rows->first()->getAttributes(), true);
            $this->unsetRelation('batchItems');
        });
    }

    /**
     * Take the requested quantity out of stock. Called when the ticket is Resolved/Closed.
     * Safe to call twice — only a pending request is acted on, and under a lock.
     */
    public function fulfil(?int $userId = null): void
    {
        DB::transaction(function () use ($userId) {
            $request = static::query()->whereKey($this->getKey())->lockForUpdate()->first();

            if (! $request || $request->status !== 'pending') {
                return;
            }

            $supply = $request->supply;
            $ticketNumber = $request->ticket?->ticket_number ?? "#{$request->ticket_id}";

            try {
                $movement = $supply->applyMovement(
                    'out',
                    $request->quantity,
                    "Request {$ticketNumber} · {$request->requester?->name}",
                    $userId,
                    usesReservation: true
                );

                $request->update([
                    'status' => 'issued',
                    'issued_at' => now(),
                    'issued_by' => $userId,
                    'note' => null,
                ]);

                $this->syncFrom($request);
                $this->afterFulfil($request, "Supply issued: {$request->quantity} {$supply->unit} of {$supply->name}. Stock updated ({$movement->balance_after} left).", $userId);
            } catch (DomainException $e) {
                // Not enough physically in stock any more (e.g. a stock-take lowered the count).
                $request->update(['status' => 'short', 'note' => $e->getMessage()]);

                $this->syncFrom($request);
                $this->afterFulfil($request, "Supply NOT deducted: {$e->getMessage()} Record it with Stock Out once the item is handed over.", $userId);
            }
        });
    }

    private function syncFrom(self $fresh): void
    {
        $this->setRawAttributes($fresh->getAttributes(), true);
    }

    private function afterFulfil(self $request, string $message, ?int $userId): void
    {
        ActivityLog::record(
            $request->status === 'issued' ? 'supply_issued' : 'supply_short',
            $message,
            ['supply_id' => $request->supply_id, 'ticket_id' => $request->ticket_id],
            $userId ?? $request->user_id
        );

        // Leave a note in the ticket thread so the history explains the stock change.
        $request->ticket?->comments()->create([
            'user_id' => $userId ?? $request->ticket->assigned_to ?? $request->user_id,
            'body' => $message,
        ]);
    }
}
