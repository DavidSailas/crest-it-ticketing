<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\MeetingSpace;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admin → Meeting spaces: Zoom and the rooms staff can book. Add a room here and it shows up on the
 * Meetings calendar straight away: no code change needed.
 */
class MeetingSpaceController extends Controller
{
    private function rules(?MeetingSpace $space = null): array
    {
        return [
            // The same room name may exist in two branches ("Board Room" in Cebu and in Manila).
            'name' => ['required', 'string', 'max:80', Rule::unique('meeting_spaces', 'name')
                ->where(fn ($q) => request('type') === 'room' ? $q->where('branch', request('branch')) : $q->whereNull('branch'))
                ->ignore($space?->id)],
            'type' => ['required', Rule::in(array_keys(MeetingSpace::TYPES))],
            // A room belongs to a branch. Zoom is shared by every branch, so it has none.
            'branch' => ['nullable', 'required_if:type,room', Rule::in(array_keys(Branch::options()))],
            // Who may book the room: staff of its own branch (default), or every branch.
            'bookable_by' => ['nullable', Rule::in(array_keys(MeetingSpace::BOOKABLE_BY))],
            'capacity' => 'nullable|integer|min:1|max:1000',
            'concurrent' => 'required|integer|min:1|max:50',
            'max_minutes' => 'nullable|integer|min:15|max:480',
            'buffer_minutes' => 'required|integer|min:0|max:60',
            'location' => 'nullable|string|max:120',
            'description' => 'nullable|string|max:255',
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ];
    }

    private function messages(): array
    {
        return [
            'name.unique' => 'That branch already has a space with that name.',
            'branch.required_if' => 'Choose the branch this room is in.',
            'branch.in' => 'Choose one of the branches from the list.',
            'concurrent.required' => 'Say how many meetings can run at the same time (1 for a room).',
            'buffer_minutes.required' => 'Enter the gap to keep after each meeting (0 for none).',
            'max_minutes.min' => 'The longest booking must be at least 15 minutes (or leave it empty).',
            'color.regex' => 'Pick a colour from the colour box.',
        ];
    }

    public function index()
    {
        $spaces = MeetingSpace::withCount('meetings')->ordered()->get();
        $branches = Branch::options();

        return view('admin.meeting-spaces.index', compact('spaces', 'branches'));
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules(), $this->messages());
        if ($data['type'] !== 'room') {
            $data['branch'] = null;
        }
        $data['bookable_by'] = $data['bookable_by'] ?? 'branch';

        MeetingSpace::create($data + [
            'is_active' => true,
            'sort_order' => (int) MeetingSpace::max('sort_order') + 1,
        ]);

        return back()->with('status', "\"{$data['name']}\" added. Staff can book it now.");
    }

    public function update(Request $request, MeetingSpace $meetingSpace)
    {
        $data = $request->validate($this->rules($meetingSpace), $this->messages());
        if ($data['type'] !== 'room') {
            $data['branch'] = null;
        }
        $data['bookable_by'] = $data['bookable_by'] ?? 'branch';
        $data['is_active'] = $request->boolean('is_active');

        $meetingSpace->update($data);

        return back()->with('status', 'Space updated.');
    }

    /** One-click Switch on / Switch off from the space card. */
    public function toggle(MeetingSpace $meetingSpace)
    {
        $meetingSpace->update(['is_active' => ! $meetingSpace->is_active]);

        return back()->with('status', $meetingSpace->is_active
            ? "\"{$meetingSpace->name}\" is open for booking again."
            : "\"{$meetingSpace->name}\" switched off. Staff can no longer book it; past bookings are kept.");
    }

    public function destroy(MeetingSpace $meetingSpace)
    {
        // Meetings keep their history, so a space that was ever booked is switched off instead of deleted.
        if ($meetingSpace->meetings()->exists()) {
            $meetingSpace->update(['is_active' => false]);

            return back()->with('status', "\"{$meetingSpace->name}\" has past bookings, so it was switched off instead of deleted. Staff can no longer book it.");
        }

        $meetingSpace->delete();

        return back()->with('status', 'Space deleted.');
    }
}
