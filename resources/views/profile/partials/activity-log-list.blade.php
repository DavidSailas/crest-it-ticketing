@php
    $icons = [
        'login' => 'M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15M12 9l-3 3m0 0l3 3m-3-3h12.75',
        'logout' => 'M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15m3 0l3-3m0 0l-3-3m3 3H9',
        'ticket' => 'M16.5 6v.75m0 3v.75m0 3v.75m0 3V18m-9-5.25h5.25M7.5 15h3M3.375 5.25c-.621 0-1.125.504-1.125 1.125v3.026a2.999 2.999 0 010 5.198v3.026c0 .621.504 1.125 1.125 1.125h17.25c.621 0 1.125-.504 1.125-1.125v-3.026a2.999 2.999 0 010-5.198V6.375c0-.621-.504-1.125-1.125-1.125H3.375z',
        'assign' => 'M18 7.5v3m0 0v3m0-3h3m-3 0h-3m-2.25-4.125a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zM3 19.235v-.11a6.375 6.375 0 0112.75 0v.109A12.318 12.318 0 019.374 21c-2.331 0-4.512-.645-6.374-1.766z',
        'refresh' => 'M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99',
        'chat' => 'M2.25 12.76c0 1.6 1.123 2.994 2.707 3.227 1.087.16 2.185.283 3.293.369V21l4.184-4.183a1.14 1.14 0 01.778-.332 48.294 48.294 0 005.83-.498c1.585-.233 2.708-1.626 2.708-3.228V6.741c0-1.602-1.123-2.995-2.707-3.228A48.394 48.394 0 0012 3c-2.392 0-4.744.175-7.043.513C3.373 3.746 2.25 5.14 2.25 6.741v6.018z',
        'check' => 'M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
        'calendar' => 'M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5',
        'box' => 'M21 7.5l-9-5.25L3 7.5m18 0l-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9',
        'user' => 'M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z',
        'alert' => 'M12 9v3.75m0-10.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.75c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.623 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285zM12 15.75h.008v.008H12v-.008z',
        'ban' => 'M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636',
    ];

    $chips = [
        'all' => 'All',
        'tickets' => 'Tickets',
        'signins' => 'Sign-ins',
        'meetings' => 'Meetings',
        'account' => 'Account',
    ];
    $activeType = $activityType ?? 'all';

    $dayLabel = function ($date) {
        if ($date->isToday()) return 'Today';
        if ($date->isYesterday()) return 'Yesterday';
        return $date->format($date->isCurrentYear() ? 'l, M j' : 'l, M j, Y');
    };

    $groups = $activityLogs->getCollection()->groupBy(fn ($log) => $log->created_at->toDateString());
@endphp

<div class="al">
    {{-- Filter chips: load in place, like the pager below --}}
    <div class="al-filters" role="tablist" aria-label="Filter activity">
        @foreach ($chips as $key => $label)
            <a href="{{ route('profile.edit', $key === 'all' ? [] : ['type' => $key]) }}#activity-log-panel"
               data-activity-link
               role="tab"
               aria-selected="{{ $activeType === $key ? 'true' : 'false' }}"
               class="al-chip-btn {{ $activeType === $key ? 'is-active' : '' }}">{{ $label }}</a>
        @endforeach
    </div>

    @if ($activityLogs->isEmpty())
        <div class="al-empty">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            <p class="al-empty-title">{{ $activeType === 'all' ? 'No activity yet' : 'Nothing in this view' }}</p>
            <p class="al-empty-sub">{{ $activeType === 'all' ? 'Your sign-ins and ticket activity will show up here.' : 'Try another filter, or choose All.' }}</p>
        </div>
    @else
        @foreach ($groups as $day => $logs)
            <h4 class="al-day">{{ $dayLabel($logs->first()->created_at) }}</h4>
            <ul class="al-list">
                @foreach ($logs as $log)
                    @php [$iconKey, $tone] = $log->visual; @endphp
                    <li class="al-item">
                        <span class="al-icon al-tone-{{ $tone }}" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $icons[$iconKey] ?? $icons['user'] }}"/></svg>
                        </span>
                        <div class="al-body">
                            <p class="al-text">{!! $log->formatted_description !!}</p>
                            <p class="al-meta">
                                <span title="{{ $log->created_at->format('M j, Y g:i:s A') }}">{{ $log->created_at->diffForHumans() }}</span>
                                @if ($log->ip_address)
                                    <span class="al-dot">&middot;</span>
                                    <span class="al-ip" title="IP address">{{ $log->ip_address }}</span>
                                @endif
                            </p>
                        </div>
                        <time class="al-time" datetime="{{ $log->created_at->toIso8601String() }}">{{ $log->created_at->format('g:i A') }}</time>
                    </li>
                @endforeach
            </ul>
        @endforeach

        <div class="al-pager">{{ $activityLogs->links('vendor.pagination.activity') }}</div>
    @endif
</div>
