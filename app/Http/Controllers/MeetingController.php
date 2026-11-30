<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Meeting;
use App\Models\Branch;
use App\Models\MeetingSpace;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\MeetingRequestedNotification;
use App\Notifications\MeetingUpdatedNotification;
use App\Support\MeetingScheduler;
use App\Support\MeetingTicketSync;
use App\Support\Notifier;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Meeting booking. Staff pick a space (Zoom or a room) and a free time on a calendar.
 * Every booking is also a TICKET, so IT Support accepts it the way they accept any other request.
 * Everyone sees their own meetings; IT Support and admins see the team schedule.
 */
class MeetingController extends Controller
{
    private function isManager(User $user): bool
    {
        return $user->isAdmin() || $user->isItSupport();
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $manager = $this->isManager($user);
        $tz = MeetingScheduler::tz();

        // One window of meetings is enough: the calendar only lets people browse a few months either way.
        $query = Meeting::with(['requester', 'host', 'ticket', 'space'])
            ->where('starts_at', '>=', now($tz)->subDays(100))
            ->where('starts_at', '<=', now($tz)->addDays(100))
            ->orderBy('starts_at');

        // Staff see their own meetings in full, and everybody else's only as "Booked",
        // so they can tell whether a time in Zoom or a room is free.
        $usable = collect();
        $zoom = MeetingSpace::zoom();
        if (! $manager) {
            $usable = MeetingSpace::active()->bookableBy($user)->pluck('id');
            // Zoom accounts are shared by every branch, so a meeting in ANY room that has Zoom added also has to
            // show as "Zoom in use", even when staff cannot book that room themselves.
            $query->where(fn ($q) => $q->where('user_id', $user->id)
                ->orWhere(fn ($other) => $other->whereIn('status', Meeting::ACTIVE)->whereIn('space_id', $usable))
                ->orWhere(fn ($z) => $z->whereIn('status', Meeting::ACTIVE)->where('with_zoom', true)));
        }

        $meetings = $query->get()
            ->map(function (Meeting $m) use ($manager, $user, $usable, $zoom) {
                if ($manager || $m->user_id === $user->id) {
                    return $m->toCalendarArray($user);
                }
                $anon = $m->toAnonArray($user);
                // A room this person cannot book: show only that Zoom is taken, never which room or who.
                if ($zoom && ! $usable->contains($m->space_id)) {
                    $anon['space_id'] = $zoom->id;
                    $anon['space_color'] = $zoom->color ?: '#1a6b3c';
                    $anon['platform_label'] = 'Zoom';
                }

                return $anon;
            })
            ->values();

        $config = [
            'meetings' => $meetings,
            'manager' => $manager,
            'isAdmin' => $user->isAdmin(),
            'today' => now($tz)->toDateString(),
            'minDate' => now($tz)->subMonths(3)->startOfMonth()->toDateString(),
            'maxDate' => now($tz)->addDays((int) config('meetings.max_advance_days', 60))->toDateString(),
            'maxDays' => (int) config('meetings.max_advance_days', 60),
            'step' => (int) config('meetings.slot_minutes', 30),
            'minMinutes' => (int) config('meetings.min_minutes', 30),
            // Staff are only offered the spaces they may book: the rooms of their own branch (plus any room an admin
            // shared with every branch). IT Support and admins see everything.
            'spaces' => MeetingSpace::active()->bookableBy($user)->ordered()->get()->map(fn (MeetingSpace $s) => $s->toPickerArray())->values(),
            // Branches that have at least one room this person may book.
            'branches' => MeetingSpace::active()->bookableBy($user)->where('type', 'room')->whereNotNull('branch')->pluck('branch')->unique()
                ->map(fn ($code) => ['code' => $code, 'name' => Branch::nameForCode($code)])
                ->sortBy('name')->values(),
            'myBranch' => $user->location,
            'myBranchName' => Branch::nameForCode($user->location),
            'hasZoom' => MeetingSpace::zoom() !== null,
            'workDays' => config('meetings.days', [1, 2, 3, 4, 5, 6]),
            'dayStart' => config('meetings.day_start', '06:00'),
            'dayEnd' => config('meetings.day_end', '22:00'),
            'minNotice' => (int) config('meetings.min_notice_minutes', 30),
            'regularStart' => config('meetings.regular_start', '08:00'),
            'regularEnd' => config('meetings.regular_end', '17:00'),
            'openBook' => $request->boolean('book'),
            'urls' => [
                'slots' => route('meetings.slots'),
                'store' => route('meetings.store'),
                'reschedule' => url('/meetings/__ID__/reschedule'),
                'cancel' => url('/meetings/__ID__/cancel'),
                'decide' => url('/meetings/__ID__/decide'),
                'finish' => url('/meetings/__ID__/finish'),
            ],
        ];

        return view('meetings.index', compact('config'));
    }

    /** The start times of one day in one space (each with the longest meeting that fits), plus who already has it. */
    public function slots(Request $request)
    {
        $data = $request->validate([
            'date' => 'required|date_format:Y-m-d',
            'space' => 'required|integer',
            'exclude' => 'nullable|integer',
            'zoom' => 'nullable|boolean',
        ]);

        $space = MeetingSpace::active()->find($data['space']);
        if (! $space) {
            return response()->json(['working_day' => true, 'slots' => [], 'busy' => [], 'error' => 'This space is no longer available.']);
        }

        $user = $request->user();
        // Moving a meeting you already have is always allowed; starting a new booking needs access to the room.
        if (empty($data['exclude']) && ! $space->canBeBookedBy($user)) {
            return response()->json(['working_day' => true, 'slots' => [], 'busy' => [], 'error' => "{$space->fullName()} can only be booked by staff of that branch."]);
        }
        $date = Carbon::createFromFormat('Y-m-d', $data['date'], MeetingScheduler::tz())->startOfDay();
        $exclude = ! empty($data['exclude']) ? (int) $data['exclude'] : null;

        $withZoom = $request->boolean('zoom') && ! $space->isVirtual();
        $slots = MeetingScheduler::slots($date, $space, $user->id, $exclude, $withZoom);
        $anyFree = collect($slots)->contains('available', true);

        return response()->json([
            'working_day' => MeetingScheduler::dayWindow($date) !== null,
            'slots' => $slots,
            'busy' => MeetingScheduler::busyBlocks($date, $space, $this->isManager($user), $exclude),
            // When Zoom is added, who has it that day (room meetings with Zoom count too), so a clash is explained.
            'zoom_busy' => ($withZoom && MeetingSpace::zoom()) ? MeetingScheduler::busyBlocks($date, MeetingSpace::zoom(), $this->isManager($user), $exclude) : [],
            // Only worked out when this day is full: where else / when else can they go?
            'next_free' => ($slots && ! $anyFree) ? MeetingScheduler::nextFree($date, $space, $user->id, $exclude, 21, $withZoom) : null,
            'alternatives' => ($slots && ! $anyFree && ! $exclude) ? MeetingScheduler::alternatives($date, $space, $user->id, $withZoom) : [],
        ]);
    }

    /** Validate the date / start / end fields shared by "book" and "reschedule". */
    private function windowFromRequest(Request $request, ?MeetingSpace $space = null): array
    {
        $time = ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'];
        $data = $request->validate([
            'date' => 'required|date_format:Y-m-d',
            'time' => $time,
            'end' => $time,
        ], [
            'date.required' => 'Please pick a date on the calendar.',
            'time.required' => 'Please pick a start time.',
            'end.required' => 'Please pick an end time.',
        ]);

        $start = Carbon::createFromFormat('Y-m-d H:i', $data['date'].' '.$data['time'], MeetingScheduler::tz());
        $end = Carbon::createFromFormat('Y-m-d H:i', $data['date'].' '.$data['end'], MeetingScheduler::tz());

        if ($end->lte($start)) {
            throw ValidationException::withMessages(['end' => 'The end time must be after the start time.']);
        }

        $minutes = (int) round($start->diffInMinutes($end));
        $step = max(1, (int) config('meetings.slot_minutes', 30));
        $longest = $space ? $space->longestBooking() : (int) config('meetings.max_minutes', 120);

        if ($minutes % $step !== 0 || $minutes < (int) config('meetings.min_minutes', 30)) {
            throw ValidationException::withMessages(['end' => 'Please pick an end time on the half hour, at least '.config('meetings.min_minutes', 30).' minutes after the start.']);
        }
        if ($minutes > $longest) {
            $name = $space?->name ?? 'A meeting';
            throw ValidationException::withMessages(['end' => "{$name} can be booked for up to {$longest} minutes at a time. For a longer meeting, book {$longest} minutes and say so in the notes."]);
        }

        if (! MeetingScheduler::isBookableWindow($start, $end)) {
            throw ValidationException::withMessages(['time' => 'That time can no longer be booked. Please choose another slot.']);
        }

        return [$start, $end];
    }

    public function store(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'subject' => 'required|string|max:120',
            'space_id' => 'required|integer',
            'attendees' => 'nullable|integer|min:1|max:500',
            'notes' => 'nullable|string|max:1000',
            'online' => 'nullable|in:none,zoom,client',
            'client_link' => 'nullable|url|max:500',
        ], [
            'subject.required' => 'Please tell IT what the meeting is about.',
            'space_id.required' => 'Please choose a room.',
            'client_link.url' => "The client's link must be a full web address, starting with https://",
        ]);

        $space = MeetingSpace::active()->find($data['space_id']);
        if (! $space) {
            throw ValidationException::withMessages(['space_id' => 'That space is no longer available. Please choose another.']);
        }
        if (! $space->isVirtual() && $space->capacity && ! empty($data['attendees']) && (int) $data['attendees'] > $space->capacity) {
            throw ValidationException::withMessages(['attendees' => "The {$space->name} seats up to {$space->capacity} people."]);
        }

        if (! $space->canBeBookedBy($user)) {
            throw ValidationException::withMessages(['space_id' => "{$space->fullName()} can only be booked by staff of ".($space->branchName() ?: 'that branch').'. Please choose a room in your own branch.']);
        }

        // A meeting is always held in a room. The online part is optional: our Zoom (a free account is needed),
        // or the client's own link (nothing of ours is used), or nothing.
        if ($space->isVirtual()) {
            throw ValidationException::withMessages(['space_id' => 'Please choose a room. Zoom is added on top of a room.']);
        }
        $online = $data['online'] ?? 'none';
        $withZoom = $online === 'zoom';
        if ($withZoom && ! MeetingSpace::zoom()) {
            throw ValidationException::withMessages(['online' => 'Our Zoom is not available right now. Choose "No online part" or the client\'s link.']);
        }

        [$start, $end] = $this->windowFromRequest($request, $space);

        $meeting = DB::transaction(function () use ($user, $data, $space, $start, $end, $withZoom, $online) {
            // Lock the space's row (and the Zoom account when it is added) so two people booking the same
            // slot at the same moment cannot both win.
            MeetingSpace::whereKey($space->id)->lockForUpdate()->first();
            if ($withZoom) {
                MeetingSpace::whereKey(MeetingSpace::zoom()->id)->lockForUpdate()->first();
            }

            if (MeetingScheduler::requesterBusy($user->id, $start, $end)) {
                throw ValidationException::withMessages(['time' => 'You already have a meeting at that time.']);
            }
            if (! MeetingScheduler::spaceIsFree($space, $start, $end, null, $withZoom)) {
                throw ValidationException::withMessages(['time' => $withZoom && MeetingScheduler::spaceIsFree($space, $start, $end)
                    ? 'Every Zoom account was just taken for that time. Please choose another slot, or untick Zoom.'
                    : "{$space->fullName()} was just booked for that time. Please choose another slot."]);
            }

            // The ticket IT will accept. Department / office come from the profile, like any ticket.
            $ticket = Ticket::create([
                'user_id' => $user->id,
                'department' => $user->department?->name,
                'location' => $user->location ? trim($user->branch_name.' Office') : null,
                'category' => MeetingTicketSync::CATEGORY,
                'title' => MeetingTicketSync::CATEGORY,
                'description' => 'Meeting request',
                'priority' => 'low',
                'status' => 'open',
            ]);

            $meeting = Meeting::create([
                'user_id' => $user->id,
                'host_id' => null,
                'ticket_id' => $ticket->id,
                'space_id' => $space->id,
                'subject' => $data['subject'],
                'notes' => $data['notes'] ?? null,
                'attendees' => $space->isVirtual() ? null : ($data['attendees'] ?? null),
                'platform' => $space->isVirtual() ? 'zoom' : 'in_person',
                'with_zoom' => $withZoom,
                'online_type' => $online,
                // For the client's meeting the staff member gives us the client's link right away.
                'join_url' => $online === 'client' ? ($data['client_link'] ?? null) : null,
                'starts_at' => $start,
                'ends_at' => $end,
                'status' => 'pending',
            ]);

            $ticket->update(['description' => MeetingTicketSync::describe($meeting->load('space'))]);

            return $meeting;
        });

        $ticket = $meeting->ticket;

        ActivityLog::record('meeting_requested', "Requested a meeting: {$meeting->subject} ({$meeting->whenLabel()}) as ticket {$ticket->ticket_number}", [
            'meeting_id' => $meeting->id, 'ticket_id' => $ticket->id,
        ]);

        // The usual "we received it" to the requester and a new-ticket alert to the IT team.
        Notifier::ticketCreated($ticket);

        return redirect()->route('meetings.index')
            ->with('status', "Request sent as ticket {$ticket->ticket_number}. {$space->name} is held for {$meeting->whenLabel()} until IT accepts it.");
    }

    public function reschedule(Request $request, Meeting $meeting)
    {
        $user = $request->user();
        $manager = $this->isManager($user);

        abort_unless($meeting->user_id === $user->id || $manager, 403);

        if (! $meeting->isActive() || $meeting->hasEnded()) {
            return back()->with('error', 'This meeting can no longer be moved.');
        }

        $space = $meeting->space;
        if (! $space) {
            return back()->with('error', 'The space for this meeting no longer exists. Please cancel it and book again.');
        }

        [$start, $end] = $this->windowFromRequest($request, $space);

        DB::transaction(function () use ($meeting, $space, $start, $end) {
            MeetingSpace::whereKey($space->id)->lockForUpdate()->first();
            if ($meeting->with_zoom && MeetingSpace::zoom()) {
                MeetingSpace::whereKey(MeetingSpace::zoom()->id)->lockForUpdate()->first();
            }

            if (MeetingScheduler::requesterBusy($meeting->user_id, $start, $end, $meeting->id)) {
                throw ValidationException::withMessages(['time' => 'The requester already has a meeting at that time.']);
            }
            if (! MeetingScheduler::spaceIsFree($space, $start, $end, $meeting->id, (bool) $meeting->with_zoom)) {
                throw ValidationException::withMessages(['time' => "{$space->fullName()}".($meeting->with_zoom ? ' (or Zoom)' : '').' is already booked at that time. Please choose another slot.']);
            }

            $meeting->starts_at = $start;
            $meeting->ends_at = $end;
            $meeting->reschedule_count = $meeting->reschedule_count + 1;
            $meeting->save();
        });

        $meeting->load(['requester', 'host', 'space', 'ticket']);
        $byRequester = $meeting->user_id === $user->id;
        $wasPending = $meeting->status === 'pending';

        if ($byRequester) {
            // The requester moved it: IT has to agree to the new time again.
            $meeting->update(['status' => 'pending', 'decided_by' => null, 'decided_at' => null]);
            Notifier::send(MeetingTicketSync::itAudience($meeting), new MeetingRequestedNotification($meeting, true));
            $message = 'Meeting moved. IT needs to confirm the new time.';
        } elseif ($wasPending) {
            // IT moved a request nobody had accepted yet: moving it counts as accepting it.
            MeetingTicketSync::confirmFromMeeting($meeting, $user, $meeting->join_url);
            $message = 'Meeting moved and confirmed. Its ticket was accepted and the requester was notified.';
        } else {
            // IT / admin moved a confirmed meeting: it stays confirmed and the requester is told.
            $meeting->update(['status' => 'confirmed', 'host_id' => $meeting->host_id ?: $user->id, 'decided_by' => $user->id, 'decided_at' => now()]);
            Notifier::send($meeting->requester, new MeetingUpdatedNotification($meeting, 'rescheduled', $user->name));
            $message = 'Meeting moved and the requester was notified.';
        }

        MeetingTicketSync::rescheduled($meeting, $user);

        ActivityLog::record('meeting_rescheduled', "Moved meeting: {$meeting->subject} to {$meeting->whenLabel()}", ['meeting_id' => $meeting->id]);

        return redirect()->route('meetings.index')->with('status', $message);
    }

    public function cancel(Request $request, Meeting $meeting)
    {
        $user = $request->user();
        $manager = $this->isManager($user);

        abort_unless($meeting->user_id === $user->id || $manager, 403);

        $data = $request->validate(['reason' => 'nullable|string|max:500']);
        $reason = trim((string) ($data['reason'] ?? '')) ?: null;

        if (! $meeting->isActive() || $meeting->hasEnded()) {
            return back()->with('error', 'This meeting can no longer be cancelled.');
        }

        $meeting->load(['requester', 'host', 'space', 'ticket']);
        $meeting->update([
            'status' => 'cancelled',
            'cancelled_at' => now(),
            'decision_note' => $reason,
            'decided_by' => $user->id,
            'decided_at' => now(),
        ]);

        // The ticket behind it is closed too.
        MeetingTicketSync::cancelTicket($meeting, $user, $reason, 'Meeting cancelled');

        // Tell the other side: IT when the requester cancelled, the requester when IT did.
        $recipients = $meeting->user_id === $user->id ? MeetingTicketSync::itAudience($meeting) : $meeting->requester;
        Notifier::send($recipients, new MeetingUpdatedNotification($meeting, 'cancelled', $user->name, $reason));

        ActivityLog::record('meeting_cancelled', "Cancelled meeting: {$meeting->subject} ({$meeting->whenLabel()})", ['meeting_id' => $meeting->id]);

        return redirect()->route('meetings.index')->with('status', 'Meeting cancelled.');
    }

    /**
     * "Finished early": the meeting is running and is over sooner than booked. The rest of its time goes
     * back to everybody else straight away (the space's gap after a meeting still applies).
     */
    public function finish(Request $request, Meeting $meeting)
    {
        $user = $request->user();

        abort_unless($meeting->user_id === $user->id || $this->isManager($user), 403);

        $now = now(MeetingScheduler::tz())->startOfMinute();

        if ($meeting->status !== 'confirmed' || $meeting->starts_at->gt($now) || $meeting->ends_at->lte($now)) {
            return back()->with('error', 'Only a meeting that is running right now can be finished early.');
        }

        $meeting->update(['ends_at' => $now, 'finished_at' => now()]);

        ActivityLog::record('meeting_finished', "Finished meeting early: {$meeting->subject}", ['meeting_id' => $meeting->id]);

        return redirect()->route('meetings.index')
            ->with('status', 'Meeting finished. The rest of the time is free for others to book.');
    }

    /** IT Support / admin: confirm or decline a request, or add the Zoom link to a confirmed one. */
    public function decide(Request $request, Meeting $meeting)
    {
        $user = $request->user();

        abort_unless($this->isManager($user), 403);

        $data = $request->validate([
            'action' => 'required|in:confirm,decline,link',
            'join_url' => 'nullable|url|max:500',
            'reason' => 'nullable|string|max:500',
        ], [
            'join_url.url' => 'The Zoom link must be a full web address, starting with https://',
        ]);

        $meeting->load(['requester', 'host', 'space', 'ticket']);

        if ($data['action'] === 'link') {
            if ($meeting->status !== 'confirmed' || ! ($meeting->usesZoom() || $meeting->joinsClientMeeting()) || $meeting->hasEnded()) {
                return back()->with('error', 'A Zoom link can only be added to an upcoming, confirmed Zoom meeting.');
            }
            $meeting->update(['join_url' => $data['join_url'] ?? null]);
            if (filled($meeting->join_url)) {
                Notifier::send($meeting->requester, new MeetingUpdatedNotification($meeting, 'link', $user->name));

                // Leave the link in the ticket thread too, so it is always where the requester is looking.
                $meeting->ticket?->comments()->create([
                    'user_id' => $user->id,
                    'body' => "Zoom link for the meeting on {$meeting->whenLabel()}:\n{$meeting->join_url}",
                ]);
            }

            return back()->with('status', 'Zoom link saved. The requester was notified.');
        }

        if ($meeting->status !== 'pending' || $meeting->hasEnded()) {
            return back()->with('error', 'This request was already answered or has passed.');
        }

        if ($data['action'] === 'confirm') {
            // Confirming on the calendar also accepts the ticket.
            MeetingTicketSync::confirmFromMeeting($meeting, $user, $data['join_url'] ?? null);
            $message = 'Meeting confirmed and its ticket accepted. The requester was notified.';
        } else {
            $reason = trim((string) ($data['reason'] ?? '')) ?: null;
            $meeting->update([
                'status' => 'declined',
                'decision_note' => $reason,
                'decided_by' => $user->id,
                'decided_at' => now(),
            ]);
            MeetingTicketSync::cancelTicket($meeting, $user, $reason, 'Meeting declined');
            Notifier::send($meeting->requester, new MeetingUpdatedNotification($meeting, 'declined', $user->name, $reason));
            $message = 'Meeting declined and its ticket closed. The requester was notified.';
        }

        ActivityLog::record('meeting_'.$data['action'], ($data['action'] === 'confirm' ? 'Confirmed' : 'Declined').' meeting: '.$meeting->subject, ['meeting_id' => $meeting->id]);

        return redirect()->route('meetings.index')->with('status', $message);
    }

    /** "Add to my calendar": a standard .ics file for a meeting the person owns (or any meeting, for IT). */
    public function ics(Request $request, Meeting $meeting)
    {
        $user = $request->user();
        abort_unless($this->isManager($user) || $meeting->user_id === $user->id, 403);
        abort_unless($meeting->status === 'confirmed', 404);

        $meeting->loadMissing(['space', 'host']);
        $esc = fn ($t) => str_replace(["\\", ';', ',', "\r\n", "\n"], ['\\\\', '\\;', '\\,', '\\n', '\\n'], (string) $t);
        $stamp = fn ($d) => $d->format('Ymd\THis');
        $where = filled($meeting->join_url) ? $meeting->join_url : $meeting->platformLabel();

        $body = implode("\r\n", [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//IT Support//Meetings//EN', 'BEGIN:VEVENT',
            'UID:meeting-'.$meeting->id.'@it-support',
            'DTSTAMP:'.gmdate('Ymd\THis').'Z',
            'DTSTART:'.$stamp($meeting->starts_at), 'DTEND:'.$stamp($meeting->ends_at),
            'SUMMARY:'.$esc($meeting->subject),
            'LOCATION:'.$esc($where),
            'DESCRIPTION:'.$esc((filled($meeting->join_url) ? 'Join Zoom: '.$meeting->join_url."\n" : '').($meeting->notes ?? '')),
            'END:VEVENT', 'END:VCALENDAR',
        ])."\r\n";

        return response($body, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="meeting-'.$meeting->id.'.ics"',
        ]);
    }
}
