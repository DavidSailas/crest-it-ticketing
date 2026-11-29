<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A place a meeting can happen: Zoom (online) or a room. Admins add, rename and switch these off
 * under Admin → Meeting spaces, so a new room never needs a code change.
 *
 * "concurrent" is how many meetings can run in it at the same time: 1 for a room; for Zoom it is
 * the number of Zoom accounts / licences the company can use at once.
 */
class MeetingSpace extends Model
{
    public const TYPES = [
        'zoom' => 'Zoom (online)',
        'room' => 'Room',
    ];

    /** Who may book a room. */
    public const BOOKABLE_BY = [
        'branch' => 'Staff of this branch only',
        'all' => 'Everyone, in every branch',
    ];

    protected $fillable = [
        'name', 'type', 'branch', 'bookable_by', 'capacity', 'concurrent', 'max_minutes', 'buffer_minutes', 'location', 'description', 'color', 'is_active', 'sort_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'capacity' => 'integer',
        'concurrent' => 'integer',
        'max_minutes' => 'integer',
        'buffer_minutes' => 'integer',
    ];

    public function meetings(): HasMany
    {
        return $this->hasMany(Meeting::class, 'space_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    /** Longest single booking (minutes) in this space: its own limit, never above the global one. */
    public function longestBooking(): int
    {
        $global = (int) config('meetings.max_minutes', 120);

        return $this->max_minutes ? min((int) $this->max_minutes, $global) : $global;
    }

    public function bufferMinutes(): int
    {
        return max(0, (int) $this->buffer_minutes);
    }

    public function isVirtual(): bool
    {
        return $this->type === 'zoom';
    }

    /** The Zoom account(s) shared by every branch: the first active Zoom space, or null if none is set up. */
    public static function zoom(): ?self
    {
        return static::active()->ordered()->where('type', 'zoom')->first();
    }

    /** Rooms of one branch (Zoom is not a room, so it is not returned). */
    public function scopeRoomsIn(Builder $query, ?string $branch): Builder
    {
        return $query->where('type', 'room')->where('branch', $branch);
    }

    /**
     * Can this person book the space? Zoom: everyone. A room: IT Support and admins always; staff only in their own
     * branch, unless the room is shared with every branch.
     */
    public function canBeBookedBy(User $user): bool
    {
        if ($this->isVirtual() || $user->isAdmin() || $user->isItSupport()) {
            return true;
        }

        return $this->bookable_by === 'all' || (filled($this->branch) && $this->branch === $user->location);
    }

    /** Only the spaces this person may book. */
    public function scopeBookableBy(Builder $query, User $user): Builder
    {
        if ($user->isAdmin() || $user->isItSupport()) {
            return $query;
        }

        return $query->where(fn ($q) => $q->where('type', 'zoom')
            ->orWhere('bookable_by', 'all')
            ->orWhere('branch', $user->location));
    }

    public function branchName(): ?string
    {
        return $this->branch ? Branch::nameForCode($this->branch) : null;
    }

    /** "Board Room (Cebu)" once more than one branch has rooms, plain "Board Room" while there is only one. */
    public function fullName(): string
    {
        static $multi = null;
        $multi ??= static::active()->where('type', 'room')->whereNotNull('branch')->distinct()->count('branch') > 1;

        return ($multi && ! $this->isVirtual() && $this->branch) ? $this->name.' ('.$this->branchName().')' : $this->name;
    }

    /** What the calendar page needs to draw the space picker. */
    public function toPickerArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'full_name' => $this->fullName(),
            'type' => $this->type,
            'branch' => $this->branch,
            'bookable_by' => $this->bookable_by ?: 'branch',
            'branch_name' => $this->branchName(),
            'virtual' => $this->isVirtual(),
            'color' => $this->color ?: '#1a6b3c',
            'capacity' => $this->capacity,
            'concurrent' => max(1, (int) $this->concurrent),
            'max_minutes' => $this->max_minutes,
            'buffer_minutes' => $this->bufferMinutes(),
            'longest' => $this->longestBooking(),
            'location' => $this->location,
            'description' => $this->description,
        ];
    }
}
