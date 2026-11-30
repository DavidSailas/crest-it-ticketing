<?php

namespace App\Support;

use App\Models\Meeting;
use App\Models\MeetingSpace;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Decides which meeting slots can be booked. One place for the rules, so the calendar
 * (what people SEE) and the save step (what is ENFORCED) can never disagree.
 *
 * A slot in a space (Zoom or a room) is bookable when:
 *   - it falls on a working day, inside the bookable hours, and not across the break;
 *   - it starts on the slot grid (every 30 minutes by default);
 *   - it is far enough ahead (min notice) but not too far (max advance);
 *   - the space is not already full at that time (a room holds 1 meeting; Zoom holds as many
 *     as the company has Zoom accounts, see MeetingSpace::$concurrent);
 *   - the requester is not already in another meeting.
 */
class MeetingScheduler
{
    public static function tz(): string
    {
        return config('app.timezone', 'UTC');
    }

    private static function at(Carbon $date, string $hhmm): Carbon
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm));

        return $date->copy()->setTime($h, $m, 0);
    }

    /** [open, close, breakStart, breakEnd] for that day, or null when it is not a working day. */
    public static function dayWindow(Carbon $date): ?array
    {
        if (! in_array((int) $date->isoWeekday(), config('meetings.days', [1, 2, 3, 4, 5, 6]), true)) {
            return null;
        }

        $open = self::at($date, config('meetings.day_start', '06:00'));
        $hasBreak = filled(config('meetings.break_start')) && filled(config('meetings.break_end'));

        return [
            $open,
            self::at($date, config('meetings.day_end', '22:00')),
            // No break set: a zero-length break at opening time blocks nothing.
            $hasBreak ? self::at($date, config('meetings.break_start')) : $open->copy(),
            $hasBreak ? self::at($date, config('meetings.break_end')) : $open->copy(),
        ];
    }

    /** Working hours, break, grid and notice rules — everything except "is the space free?". */
    public static function isBookableWindow(Carbon $start, Carbon $end): bool
    {
        $window = self::dayWindow($start);
        if (! $window || ! $start->isSameDay($end)) {
            return false;
        }

        [$open, $close, $breakStart, $breakEnd] = $window;

        if ($start->lt($open) || $end->gt($close)) {
            return false;
        }
        if ($start->lt($breakEnd) && $end->gt($breakStart)) {
            return false;
        }
        if (((int) round($open->diffInMinutes($start))) % max(1, (int) config('meetings.slot_minutes', 30)) !== 0) {
            return false;
        }
        if ($start->lt(now(self::tz())->addMinutes((int) config('meetings.min_notice_minutes', 30)))) {
            return false;
        }
        if ($start->gt(now(self::tz())->addDays((int) config('meetings.max_advance_days', 60))->endOfDay())) {
            return false;
        }

        return true;
    }

    /**
     * Would one more meeting fit in the window, given the meetings already there?
     *
     * Every meeting holds its own time PLUS the space's gap (buffer) after it, so an overrunning meeting
     * never collides with the next one. With one seat (a room, or a single Zoom account) any overlap means
     * "full". With several seats we check the busiest moment inside the window.
     *
     * @param  Collection<int, Meeting>  $meetings  active meetings of the space near the window
     */
    private static function fits(Collection $meetings, int $concurrent, int $buffer, Carbon $start, Carbon $end): bool
    {
        $newEnd = $end->copy()->addMinutes($buffer);

        $inWindow = $meetings->filter(
            fn (Meeting $m) => $m->starts_at->lt($newEnd) && $m->ends_at->copy()->addMinutes($buffer)->gt($start)
        );
        if ($inWindow->isEmpty()) {
            return true;
        }
        if ($concurrent <= 1) {
            return false;
        }

        $instants = $inWindow->map(fn (Meeting $m) => $m->starts_at->gt($start) ? $m->starts_at : $start)->push($start);
        foreach ($instants as $t) {
            $running = $inWindow->filter(
                fn (Meeting $m) => $m->starts_at->lte($t) && $m->ends_at->copy()->addMinutes($buffer)->gt($t)
            )->count();
            if ($running >= $concurrent) {
                return false;
            }
        }

        return true;
    }

    /**
     * Meetings that use a Zoom account: Zoom-only meetings, and room meetings that have Zoom added.
     * Zoom accounts are shared by every branch, so all of these compete for the same licences.
     */
    private static function zoomMeetings(Carbon $from, Carbon $to, ?int $excludeMeetingId = null): Collection
    {
        return Meeting::active()
            ->where(fn ($q) => $q->where('with_zoom', true)->orWhereHas('space', fn ($s) => $s->where('type', 'zoom')))
            ->overlapping($from, $to)
            ->when($excludeMeetingId, fn ($q) => $q->where('id', '!=', $excludeMeetingId))
            ->get();
    }

    /** Is there a free Zoom account for this window? */
    private static function zoomIsFree(Carbon $start, Carbon $end, ?int $excludeMeetingId = null): bool
    {
        $zoom = MeetingSpace::zoom();
        if (! $zoom) {
            return false;
        }
        $buffer = $zoom->bufferMinutes();
        $meetings = self::zoomMeetings($start->copy()->subMinutes($buffer), $end->copy()->addMinutes($buffer), $excludeMeetingId);

        return self::fits($meetings, max(1, (int) $zoom->concurrent), $buffer, $start, $end);
    }

    /** Is the space free for the window? A room booked WITH Zoom also needs a free Zoom account. */
    public static function spaceIsFree(MeetingSpace $space, Carbon $start, Carbon $end, ?int $excludeMeetingId = null, bool $withZoom = false): bool
    {
        if ($space->isVirtual()) {
            return self::zoomIsFree($start, $end, $excludeMeetingId);
        }

        $buffer = $space->bufferMinutes();

        $meetings = Meeting::active()
            ->where('space_id', $space->id)
            ->overlapping($start->copy()->subMinutes($buffer), $end->copy()->addMinutes($buffer))
            ->when($excludeMeetingId, fn ($q) => $q->where('id', '!=', $excludeMeetingId))
            ->get();

        if (! self::fits($meetings, max(1, (int) $space->concurrent), $buffer, $start, $end)) {
            return false;
        }

        return ! $withZoom || self::zoomIsFree($start, $end, $excludeMeetingId);
    }

    /** Is the requester already in another meeting at that time? */
    public static function requesterBusy(int $requesterId, Carbon $start, Carbon $end, ?int $excludeMeetingId = null): bool
    {
        return Meeting::active()
            ->where('user_id', $requesterId)
            ->overlapping($start, $end)
            ->when($excludeMeetingId, fn ($q) => $q->where('id', '!=', $excludeMeetingId))
            ->exists();
    }

    /**
     * Every possible START time of one day in one space, each marked available or not (with the reason),
     * so the calendar can show clashes as crossed-out times instead of hiding them. For an available start,
     * "max_minutes" is the longest meeting that fits from that start, so the page can offer the END times.
     *
     * @return array<int, array{time:string,label:string,available:bool,reason:?string,max_minutes:int}>
     */
    public static function slots(Carbon $date, MeetingSpace $space, int $requesterId, ?int $excludeMeetingId = null, bool $withZoom = false): array
    {
        $window = self::dayWindow($date);
        if (! $window) {
            return [];
        }

        [$open, $close, $breakStart, $breakEnd] = $window;
        $step = max(5, (int) config('meetings.slot_minutes', 30));
        $shortest = max($step, (int) config('meetings.min_minutes', 30));
        $longest = $space->longestBooking();
        $concurrent = max(1, (int) $space->concurrent);
        $buffer = $space->bufferMinutes();

        // One query for the whole day instead of one per slot.
        // Zoom is shared by every branch, so a Zoom space is "busy" whenever its accounts are all in use,
        // including by room meetings that have Zoom added.
        $dayMeetings = $space->isVirtual()
            ? self::zoomMeetings($open->copy()->subMinutes($buffer), $close->copy()->addMinutes($buffer), $excludeMeetingId)
            : Meeting::active()
                ->where('space_id', $space->id)
                ->overlapping($open->copy()->subMinutes($buffer), $close->copy()->addMinutes($buffer))
                ->when($excludeMeetingId, fn ($q) => $q->where('id', '!=', $excludeMeetingId))
                ->get();

        // A room booked with Zoom added also needs a free Zoom account.
        $zoom = ($withZoom && ! $space->isVirtual()) ? MeetingSpace::zoom() : null;
        $needsZoom = $withZoom && ! $space->isVirtual();
        $zoomBuffer = $zoom ? $zoom->bufferMinutes() : 0;
        $zoomDay = $zoom
            ? self::zoomMeetings($open->copy()->subMinutes($zoomBuffer), $close->copy()->addMinutes($zoomBuffer), $excludeMeetingId)
            : collect();
        $mine = Meeting::active()
            ->where('user_id', $requesterId)
            ->overlapping($open, $close)
            ->when($excludeMeetingId, fn ($q) => $q->where('id', '!=', $excludeMeetingId))
            ->get();

        $out = [];

        for ($start = $open->copy(); $start->copy()->addMinutes($shortest)->lte($close); $start->addMinutes($step)) {
            // A start inside the lunch break is not offered at all (it is not a clash, just not a bookable time).
            if ($start->gte($breakStart) && $start->lt($breakEnd)) {
                continue;
            }

            // Grow the meeting one step at a time until something stops it: the end of the day, the break,
            // the space being taken, or the requester's own meeting.
            $max = 0;
            $reason = null;
            $stop = null;   // what ended the stretch: time | you | room | zoom
            for ($len = $shortest; $len <= $longest; $len += $step) {
                $end = $start->copy()->addMinutes($len);

                if ($end->gt($close) || ($start->lt($breakEnd) && $end->gt($breakStart))) {
                    $reason = $reason ?: ($max === 0 ? 'Not enough time before the break or closing time' : null);
                    $stop = 'time';
                    break;
                }
                if (! self::isBookableWindow($start, $end)) {
                    $now = now(self::tz());
                    $reason = $reason ?: ($start->lt($now)
                        ? 'This time has already passed'
                        : 'Too soon: needs '.(int) config('meetings.min_notice_minutes', 30).' minutes notice');
                    $stop = 'time';
                    break;
                }
                if ($mine->contains(fn (Meeting $m) => $m->starts_at->lt($end) && $m->ends_at->gt($start))) {
                    $reason = $reason ?: 'You already have a meeting then';
                    $stop = 'you';
                    break;
                }
                if (! self::fits($dayMeetings, $concurrent, $buffer, $start, $end)) {
                    $reason = $reason ?: $space->fullName().' is already booked';
                    $stop = 'room';
                    break;
                }
                if ($needsZoom && (! $zoom || ! self::fits($zoomDay, max(1, (int) $zoom->concurrent), $zoomBuffer, $start, $end))) {
                    $reason = $reason ?: ($zoom ? 'Every Zoom account is in use then' : 'Zoom is not available');
                    $stop = 'zoom';
                    break;
                }

                $max = $len;
            }

            $out[] = [
                'time' => $start->format('H:i'),
                'label' => $start->format('g:i A'),
                'available' => $max >= $shortest,
                'reason' => $max >= $shortest ? null : $reason,
                // Why it is not free ("room", "zoom", "you", "time"), or, when it is free, what limits how long it can run.
                'blocker' => $max >= $shortest ? null : $stop,
                'limit' => ($max >= $shortest && in_array($stop, ['room', 'zoom', 'you'], true)) ? $stop : null,
                'max_minutes' => $max,
            ];
        }

        return $out;
    }

    /**
     * The next day (after $after) with a free start time in this space, and the first free time on it.
     * Looks up to three weeks ahead. Null when nothing is free in that time.
     *
     * @return array{date:string,time:string,label:string,day_label:string}|null
     */
    public static function nextFree(Carbon $after, MeetingSpace $space, int $requesterId, ?int $excludeMeetingId = null, int $days = 21, bool $withZoom = false): ?array
    {
        $maxDate = now(self::tz())->addDays((int) config('meetings.max_advance_days', 60))->endOfDay();

        for ($i = 1; $i <= $days; $i++) {
            $day = $after->copy()->startOfDay()->addDays($i);
            if ($day->gt($maxDate)) {
                break;
            }

            foreach (self::slots($day, $space, $requesterId, $excludeMeetingId, $withZoom) as $slot) {
                if ($slot['available']) {
                    return [
                        'date' => $day->toDateString(),
                        'time' => $slot['time'],
                        'label' => $slot['label'],
                        'day_label' => $day->format('D, M j'),
                    ];
                }
            }
        }

        return null;
    }

    /**
     * Other spaces that DO have a free time that day, so a full Zoom day can point
     * people to a room or a second online space instead of a dead end.
     *
     * @return array<int, array{id:int,name:string,color:string}>
     */
    public static function alternatives(Carbon $date, MeetingSpace $except, int $requesterId, bool $withZoom = false): array
    {
        // Other rooms in the same branch. (Nobody is offered a room in a branch they are not booking in.)
        if ($except->isVirtual()) {
            return [];
        }

        return MeetingSpace::active()->ordered()->roomsIn($except->branch)->where('id', '!=', $except->id)->get()
            ->filter(fn (MeetingSpace $other) => collect(self::slots($date, $other, $requesterId, null, $withZoom))->contains('available', true))
            ->map(fn (MeetingSpace $other) => ['id' => $other->id, 'name' => $other->name, 'color' => $other->color ?: '#1a6b3c'])
            ->values()
            ->all();
    }

    /**
     * Who has the space that day, as plain time ranges. Managers also get the name of the person.
     *
     * @return array<int, array{label:string,who:?string}>
     */
    public static function busyBlocks(Carbon $date, MeetingSpace $space, bool $withNames, ?int $excludeMeetingId = null): array
    {
        $query = $space->isVirtual()
            ? Meeting::active()->where(fn ($q) => $q->where('with_zoom', true)->orWhereHas('space', fn ($s) => $s->where('type', 'zoom')))
            : Meeting::active()->where('space_id', $space->id);

        return $query
            ->with('requester')
            ->whereDate('starts_at', $date->toDateString())
            ->when($excludeMeetingId, fn ($q) => $q->where('id', '!=', $excludeMeetingId))
            ->orderBy('starts_at')
            ->get()
            ->map(fn (Meeting $m) => [
                'label' => $m->starts_at->format('g:i').' – '.$m->ends_at->format('g:i A'),
                'who' => $withNames ? $m->requester?->name : null,
            ])
            ->values()
            ->all();
    }
}
