<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Meeting booking
    |--------------------------------------------------------------------------
    | Staff book meetings with the IT team on a calendar instead of raising a
    | ticket. These settings decide which time slots can be booked.
    | Times are in the application timezone (APP_TIMEZONE, Asia/Manila).
    */

    // Regular office hours (24-hour HH:MM). Anything outside them is booked as OVERTIME (OT).
    'regular_start' => env('MEETING_REGULAR_START', '08:00'),
    'regular_end' => env('MEETING_REGULAR_END', '17:00'),

    // The full bookable window each working day, regular hours plus overtime.
    'day_start' => env('MEETING_DAY_START', '06:00'),
    'day_end' => env('MEETING_DAY_END', '22:00'),

    // Nobody can book across this break (leave both empty for no break).
    'break_start' => env('MEETING_BREAK_START', '12:00'),
    'break_end' => env('MEETING_BREAK_END', '13:00'),

    // Working days, ISO numbers: 1 = Monday ... 7 = Sunday. We work Monday to Saturday; Sunday is closed.
    'days' => [1, 2, 3, 4, 5, 6],

    // Start and end times snap to this many minutes (30 = 9:00, 9:30, 10:00 ...).
    'slot_minutes' => 30,

    // Shortest and longest a single booking can be (a space can set a lower maximum under Admin -> Meeting spaces).
    'min_minutes' => 30,
    'max_minutes' => 120,

    // How soon / how far ahead a meeting can be booked (notice is in minutes; 0 = right away).
    'min_notice_minutes' => (int) env('MEETING_MIN_NOTICE_MINUTES', 30),
    'max_advance_days' => (int) env('MEETING_MAX_ADVANCE_DAYS', 60),

];
