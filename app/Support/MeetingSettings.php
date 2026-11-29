<?php

namespace App\Support;

use App\Models\MeetingSetting;
use Illuminate\Support\Facades\Cache;

/**
 * Booking rules that admins can change (Admin -> Meeting hours). Saved values are laid over
 * config/meetings.php at boot, so the rest of the code keeps reading config('meetings.*') and
 * never needs to know where a value came from.
 */
class MeetingSettings
{
    public const KEYS = [
        'days', 'regular_start', 'regular_end', 'day_start', 'day_end', 'break_start', 'break_end',
        'slot_minutes', 'min_minutes', 'max_minutes', 'min_notice_minutes', 'max_advance_days',
    ];

    private const CACHE_KEY = 'meeting_settings';

    /** @return array<string, mixed> only the values an admin has saved */
    public static function saved(): array
    {
        try {
            return Cache::rememberForever(self::CACHE_KEY, fn () => MeetingSetting::query()->pluck('value', 'key')
                ->map(fn ($v) => json_decode((string) $v, true))
                ->only(self::KEYS)
                ->all());
        } catch (\Throwable) {
            return []; // table not migrated yet, or no database: use config/meetings.php as it is
        }
    }

    /** Lay the saved values over the config. */
    public static function apply(): void
    {
        foreach (self::saved() as $key => $value) {
            config(['meetings.'.$key => $value]);
        }
    }

    /** @param array<string, mixed> $values */
    public static function save(array $values): void
    {
        foreach (array_intersect_key($values, array_flip(self::KEYS)) as $key => $value) {
            MeetingSetting::updateOrCreate(['key' => $key], ['value' => json_encode($value)]);
        }
        Cache::forget(self::CACHE_KEY);
    }

    /** Back to the defaults in config/meetings.php. */
    public static function reset(): void
    {
        MeetingSetting::query()->delete();
        Cache::forget(self::CACHE_KEY);
    }
}
