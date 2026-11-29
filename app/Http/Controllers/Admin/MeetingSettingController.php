<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\MeetingSettings;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Admin -> Meeting hours: working days, office hours, overtime window, lunch break, notice and
 * meeting lengths. Saved here, they take effect on the Meetings calendar straight away.
 * (The rooms and Zoom accounts themselves are managed under Admin -> Meeting spaces.)
 */
class MeetingSettingController extends Controller
{
    private const DAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    public function edit()
    {
        $values = [
            'days' => array_map('intval', config('meetings.days', [1, 2, 3, 4, 5, 6])),
            'regular_start' => config('meetings.regular_start', '08:00'),
            'regular_end' => config('meetings.regular_end', '17:00'),
            'day_start' => config('meetings.day_start', '06:00'),
            'day_end' => config('meetings.day_end', '22:00'),
            'break_start' => config('meetings.break_start'),
            'break_end' => config('meetings.break_end'),
            'slot_minutes' => (int) config('meetings.slot_minutes', 30),
            'min_minutes' => (int) config('meetings.min_minutes', 30),
            'max_minutes' => (int) config('meetings.max_minutes', 120),
            'min_notice_minutes' => (int) config('meetings.min_notice_minutes', 30),
            'max_advance_days' => (int) config('meetings.max_advance_days', 60),
        ];

        return view('admin.meeting-settings.edit', ['v' => $values, 'days' => self::DAYS, 'customised' => MeetingSettings::saved() !== []]);
    }

    public function update(Request $request)
    {
        $time = ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'];
        $data = $request->validate([
            'days' => 'required|array|min:1',
            'days.*' => 'integer|between:1,7',
            'regular_start' => $time,
            'regular_end' => $time,
            'day_start' => $time,
            'day_end' => $time,
            'break_start' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'break_end' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'slot_minutes' => 'required|in:15,30,60',
            'min_minutes' => 'required|integer|min:15|max:480',
            'max_minutes' => 'required|integer|min:15|max:480',
            'min_notice_minutes' => 'required|integer|min:0|max:2880',
            'max_advance_days' => 'required|integer|min:1|max:365',
        ], [
            'days.required' => 'Tick at least one working day.',
            'days.min' => 'Tick at least one working day.',
        ]);

        $err = fn (string $field, string $msg) => throw ValidationException::withMessages([$field => $msg]);

        if ($data['regular_end'] <= $data['regular_start']) {
            $err('regular_end', 'Office hours must end after they start.');
        }
        if ($data['day_end'] <= $data['day_start']) {
            $err('day_end', 'The bookable hours must end after they start.');
        }
        if ($data['day_start'] > $data['regular_start'] || $data['day_end'] < $data['regular_end']) {
            $err('day_start', 'Bookable hours must cover the office hours (overtime is the time outside the office hours).');
        }

        $hasBreak = filled($data['break_start'] ?? null) || filled($data['break_end'] ?? null);
        if ($hasBreak) {
            if (blank($data['break_start'] ?? null) || blank($data['break_end'] ?? null)) {
                $err('break_end', 'Enter both a break start and a break end, or leave both empty for no break.');
            }
            if ($data['break_end'] <= $data['break_start']) {
                $err('break_end', 'The break must end after it starts.');
            }
            if ($data['break_start'] < $data['day_start'] || $data['break_end'] > $data['day_end']) {
                $err('break_start', 'The break must be inside the bookable hours.');
            }
        }

        $step = (int) $data['slot_minutes'];
        foreach (['min_minutes', 'max_minutes'] as $field) {
            if ((int) $data[$field] % $step !== 0) {
                $err($field, "Use a length in steps of {$step} minutes (for example ".($step * 2).').');
            }
        }
        if ((int) $data['max_minutes'] < (int) $data['min_minutes']) {
            $err('max_minutes', 'The longest meeting cannot be shorter than the shortest.');
        }

        MeetingSettings::save([
            'days' => array_values(array_unique(array_map('intval', $data['days']))),
            'regular_start' => $data['regular_start'],
            'regular_end' => $data['regular_end'],
            'day_start' => $data['day_start'],
            'day_end' => $data['day_end'],
            'break_start' => $hasBreak ? $data['break_start'] : null,
            'break_end' => $hasBreak ? $data['break_end'] : null,
            'slot_minutes' => $step,
            'min_minutes' => (int) $data['min_minutes'],
            'max_minutes' => (int) $data['max_minutes'],
            'min_notice_minutes' => (int) $data['min_notice_minutes'],
            'max_advance_days' => (int) $data['max_advance_days'],
        ]);

        return redirect()->route('admin.meeting-settings.edit')
            ->with('status', 'Meeting hours saved. The Meetings calendar uses them now. Meetings already booked are not moved.');
    }

    public function reset()
    {
        MeetingSettings::reset();

        return redirect()->route('admin.meeting-settings.edit')->with('status', 'Back to the standard meeting hours.');
    }
}
