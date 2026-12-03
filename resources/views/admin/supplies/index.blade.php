@php
    $user = auth()->user();
    $isAdmin = $user->isAdmin();
    // IT Support can add, edit and adjust stock. Deleting stays admin-only. Staff just view.
    $canManage = $isAdmin || $user->isItSupport();
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center gap-3">
            <div class="min-w-0">
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">IT Supplies</h2>
                <p class="text-xs text-gray-400 mt-0.5 hidden sm:block">Ink, batteries, mice, keyboards, USB drives and other consumables</p>
            </div>
            <div class="flex items-center gap-2 shrink-0">
                <a href="{{ route('supplies.requests') }}" class="btn btn-secondary">
                    {{ $canManage ? 'Requests' : 'My requests' }}
                    @if($openRequests > 0)
                        <span class="inline-flex h-5 min-w-[1.25rem] items-center justify-center rounded-full bg-sky-100 px-1.5 text-[11px] font-semibold text-sky-700">{{ $openRequests }}</span>
                    @endif
                </a>
                @if($canManage)
                    <a href="{{ route('supplies.create') }}" class="btn btn-primary">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.25"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                        New Item
                    </a>
                @endif
            </div>
        </div>
    </x-slot>

    <link rel="stylesheet" href="{{ asset('css/supplies.css') }}">
    <style>
        [x-cloak] { display: none !important; }

        /* Filter bar: highlight any control that is currently narrowing the list. */
        .filter-active { border-color: #1a6b3c !important; background-color: #f0f9f3 !important; }
        .filter-chip { display: inline-flex; align-items: center; gap: .375rem; padding: .25rem .5rem .25rem .75rem;
            border-radius: 9999px; background: #ecf7f0; color: #14532d; font-size: .75rem; font-weight: 500;
            box-shadow: inset 0 0 0 1px #bfe3cc; transition: background-color .15s ease; }
        .filter-chip:hover { background: #d8f0e1; }
        /* the browser adds its own x to type=search inputs; we already have one, so hide it */
        .supply-search input[type="search"]::-webkit-search-cancel-button,
        .supply-search input[type="search"]::-webkit-search-decoration { -webkit-appearance: none; appearance: none; display: none; }
        .filter-chip svg { width: .875rem; height: .875rem; opacity: .7; }

        /* ---- Search + filter toolbar ---- */
        .sp-tb { padding: 14px 16px; }
        .sp-tb__row { display: flex; flex-wrap: wrap; align-items: stretch; gap: 10px; }
        .sp-tb__search { position: relative; flex: 1 1 280px; min-width: 0; }
        .sp-tb__icon { position: absolute; left: 14px; top: 50%; width: 18px; height: 18px; transform: translateY(-50%); color: #9ca3af; pointer-events: none; }
        .sp-tb__input { display: block; width: 100%; height: 48px; padding: 0 42px 0 42px; border: 1px solid #d1d5db; border-radius: 12px; background: #fff; font-size: .875rem; color: #111827; }
        .sp-tb__input::placeholder { color: #9ca3af; }
        .sp-tb__input:focus { border-color: #1a6b3c; outline: 3px solid rgba(26, 107, 60, .15); outline-offset: 0; box-shadow: none; }
        .sp-tb__clear { position: absolute; right: 8px; top: 50%; display: inline-flex; align-items: center; justify-content: center; width: 30px; height: 30px; transform: translateY(-50%); border-radius: 9999px; color: #9ca3af; }
        .sp-tb__clear:hover { background: #f3f4f6; color: #374151; }
        .sp-tb__clear svg { width: 15px; height: 15px; }
        .sp-tb__filters { display: flex; flex-wrap: wrap; gap: 10px; }
        .sp-sel { position: relative; width: 204px; }
        .sp-sel label { position: absolute; left: 13px; top: 7px; z-index: 1; font-size: 10.5px; font-weight: 600; letter-spacing: .02em; color: #6b7280; pointer-events: none; }
        .sp-sel select { display: block; width: 100%; height: 48px; padding: 18px 32px 0 13px; border: 1px solid #d1d5db; border-radius: 12px; background-color: #fff; font-size: .875rem; font-weight: 500; color: #111827; cursor: pointer; text-overflow: ellipsis; }
        .sp-sel select:focus { border-color: #1a6b3c; outline: 3px solid rgba(26, 107, 60, .15); outline-offset: 0; box-shadow: none; }
        .sp-sel.is-on select { border-color: #1a6b3c; background-color: #f0f9f3; }
        .sp-sel.is-on label { color: #1a6b3c; }
        .sp-tb__toggle { display: none; align-items: center; justify-content: center; gap: 8px; height: 48px; padding: 0 16px; border: 1px solid #d1d5db; border-radius: 12px; background: #fff; font: inherit; font-size: .875rem; font-weight: 600; color: #374151; cursor: pointer; }
        .sp-tb__toggle svg { width: 17px; height: 17px; }
        .sp-tb__toggle b { display: inline-flex; align-items: center; justify-content: center; min-width: 20px; height: 20px; padding: 0 6px; border-radius: 9999px; background: #1a6b3c; color: #fff; font-size: 11px; font-weight: 700; }
        .sp-tb__toggle.is-open { border-color: #1a6b3c; background: #f0f9f3; color: #14532d; }
        .sp-tb__hint { display: none; margin: 8px 2px 0; font-size: 11.5px; color: #6b7280; }
        .sp-tb:focus-within .sp-tb__hint { display: block; }
        @media (max-width: 719px) {
            .sp-tb__search { flex: 1 1 0; }
            .sp-tb__toggle { display: inline-flex; }
            .sp-tb__filters { display: none; flex: 1 1 100%; flex-direction: column; }
            .sp-tb__filters.is-open { display: flex; }
            .sp-sel { width: 100%; }
        }
        html.dark .sp-tb__input, html.dark .sp-sel select, html.dark .sp-tb__toggle { background-color: #1b232c; border-color: #2f3d4d; color: #f6f8fb; }
        html.dark .sp-tb__input::placeholder { color: #8493a5; }
        html.dark .sp-tb__input.filter-active { background-color: #12261b; border-color: #34c782; }
        html.dark .sp-sel label { color: #a7b3c1; }
        html.dark .sp-sel.is-on select { background-color: #12261b; border-color: #34c782; }
        html.dark .sp-sel.is-on label { color: #7ee2ae; }
        html.dark .sp-tb__toggle.is-open { background: #12261b; border-color: #34c782; color: #d1fae5; }
        html.dark .sp-tb__hint { color: #a7b3c1; }
        html.dark .sp-tb__clear:hover { background: #212c38; color: #fff; }
        .soft-green { background: #ecf7f0; color: #1a6b3c; }
        .soft-green:hover { background: #d8f0e1; }
    </style>

    <div class="py-8 sp-page mx-auto px-4 sm:px-6 lg:px-8 space-y-5">

        @if(session('status'))
            <div class="p-3 bg-green-50 text-green-800 text-sm rounded-lg border border-green-100">{{ session('status') }}</div>
        @endif
        @if(session('error'))
            <div class="p-3 bg-red-50 text-red-700 text-sm rounded-lg border border-red-100">{{ session('error') }}</div>
        @endif

        @php
            // Click-to-filter links: keeps the current search/branch, swaps one filter,
            // and clicking an active one again turns it off.
            $toggle = function (string $key, ?string $value) {
                $params = request()->except('page');
                if ($value === null || request($key) === $value) {
                    unset($params[$key]);
                } else {
                    $params[$key] = $value;
                }
                return route('supplies.index', array_filter($params, fn ($v) => $v !== null && $v !== ''));
            };
            $resetFacets = route('supplies.index', array_filter(request()->only('search', 'location')));

            $totalForPct = max($summary['total'], 1);
            $pct = fn (int $n) => (int) round($n / $totalForPct * 100);
            $scoped = request()->filled('search') || $location !== '';

            $statCards = [
                ['tone' => 'hero',  'label' => 'Total items',  'value' => $summary['total'], 'href' => $resetFacets,
                 'on' => ! request()->hasAny(['category', 'status']),
                 'sub' => $scoped ? 'In this view' : 'Across all branches', 'pct' => null,
                 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M21 7.5l-9-5.25L3 7.5m18 0l-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9" />'],
                ['tone' => 'green', 'label' => 'In stock',     'value' => $summary['ok'],  'href' => $toggle('status', 'ok'),  'on' => request('status') === 'ok',
                 'sub' => 'Comfortably stocked · '.$pct($summary['ok']).'%', 'pct' => $pct($summary['ok']),
                 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />'],
                ['tone' => 'gold',  'label' => 'Low stock',    'value' => $summary['low'], 'href' => $toggle('status', 'low'), 'on' => request('status') === 'low',
                 'sub' => 'Running low — plan a reorder', 'pct' => $pct($summary['low']),
                 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />'],
                ['tone' => 'orange', 'label' => 'Critical',    'value' => $summary['critical'], 'href' => $toggle('status', 'critical'), 'on' => request('status') === 'critical',
                 'sub' => 'Critically low — reorder now', 'pct' => $pct($summary['critical']),
                 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3.75 13.5l10.5-11.25L12 10.5h8.25L9.75 21.75 12 13.5H3.75z" />'],
                ['tone' => 'rose',  'label' => 'Out of stock', 'value' => $summary['out'], 'href' => $toggle('status', 'out'), 'on' => request('status') === 'out',
                 'sub' => 'Needs restocking now', 'pct' => $pct($summary['out']),
                 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" />'],
            ];
        @endphp

        {{-- At-a-glance overview: five numbers in one card, then the categories as a single row of chips --}}
        @php
            $kpiSub = ['hero' => $scoped ? 'In this view' : 'Across all branches', 'green' => 'Comfortably stocked', 'gold' => 'Plan a reorder', 'orange' => 'Reorder now', 'rose' => 'Needs restocking'];
        @endphp
        <div id="supply-overview" data-live-list class="space-y-4">
            {{-- Heads-up for the people who restock: anything critical or out is urgent. --}}
            @if($canManage && ($summary['critical'] + $summary['out']) > 0)
                <a href="{{ $toggle('status', $summary['critical'] > 0 ? 'critical' : 'out') }}" class="sp-alert">
                    <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" /></svg>
                    <p class="min-w-0">
                        <b>{{ $summary['critical'] + $summary['out'] }} item{{ $summary['critical'] + $summary['out'] === 1 ? '' : 's' }} to reorder now</b>
                        <span class="opacity-80">({{ $summary['critical'] }} critical, {{ $summary['out'] }} out of stock)</span>
                    </p>
                    <span class="sp-alert__go">Review →</span>
                </a>
            @endif

            <nav class="sp-kpis" aria-label="Stock overview">
                @foreach($statCards as $card)
                    <a href="{{ $card['href'] }}" class="sp-kpi sp-kpi--{{ $card['tone'] }} {{ $card['on'] ? 'is-on' : '' }}" @if($card['on']) aria-current="true" @endif>
                        <span class="sp-kpi__label">{{ $card['label'] }}</span>
                        <span class="sp-kpi__value">{{ number_format($card['value']) }}@if($card['pct'] !== null)<small>{{ $card['pct'] }}%</small>@endif</span>
                        <span class="sp-kpi__sub">{{ $kpiSub[$card['tone']] ?? $card['sub'] }}</span>
                        @if($card['pct'] !== null)
                            <span class="sp-kpi__bar" aria-hidden="true"><i style="width: {{ $card['pct'] }}%"></i></span>
                        @endif
                    </a>
                @endforeach
            </nav>

            <div class="sp-cats" role="list" aria-label="Filter by category">
                <a href="{{ $toggle('category', null) }}" role="listitem" class="sp-cat sp-cat--all {{ request('category') ? '' : 'is-on' }}">All items</a>
                @foreach($summary['byCategory'] as $code => $row)
                    @php
                        $active = request('category') === $code;
                        $attention = $row['low'] + $row['critical'] + $row['out'];
                    @endphp
                    <a href="{{ $toggle('category', $code) }}" role="listitem"
                       class="sp-cat {{ $active ? 'is-on' : '' }} {{ $row['total'] === 0 && ! $active ? 'is-empty' : '' }}"
                       @if($attention > 0) title="{{ $attention }} need{{ $attention === 1 ? 's' : '' }} restocking" @endif>
                        <span class="sp-cat__ico"><x-supply-icon :category="$code" /></span>
                        <span>{{ $row['label'] }}</span>
                        <span class="sp-cat__n">{{ number_format($row['total']) }}</span>
                        @if($attention > 0 && ! $active)<span class="sp-cat__dot" aria-hidden="true"></span>@endif
                    </a>
                @endforeach
            </div>
        </div>

        {{-- Search + filters --}}
        @php
            $filterFields = [
                ['name' => 'category', 'label' => 'Category', 'all' => 'All categories', 'options' => \App\Models\Supply::CATEGORIES],
                ['name' => 'location', 'label' => 'Branch',   'all' => 'All branches',   'options' => $branches, 'allValue' => 'all'],
                ['name' => 'status',   'label' => 'Stock',    'all' => 'All stock levels', 'options' => \App\Models\Supply::STOCK_STATUSES],
            ];

            // One removable chip per active filter (same validity rules as the controller).
            $chips = [];
            if (filled(request('search'))) {
                $chips[] = ['key' => 'search', 'label' => 'Search: "'.request('search').'"'];
            }
            // The branch shown may be the default (nothing in the URL), so read it from the controller.
            $fieldValue = fn (array $f) => $f['name'] === 'location' ? $location : (string) request($f['name'], '');
            $allBranchesUrl = route('supplies.index', array_merge(array_filter(request()->except('page', 'location')), ['location' => 'all']));

            foreach ($filterFields as $f) {
                $current = $fieldValue($f);
                if ($current !== '' && array_key_exists($current, $f['options'])) {
                    $chips[] = [
                        'key' => $f['name'],
                        'label' => $f['label'].': '.$f['options'][$current],
                        // Removing the branch chip means "show every branch" (an empty URL would bring the default back).
                        'href' => $f['name'] === 'location' ? $allBranchesUrl : null,
                    ];
                }
            }
        @endphp

        @php $activeFilters = count($chips) - (filled(request('search')) ? 1 : 0); @endphp
        <form method="GET" action="{{ route('supplies.index') }}" data-live-filter class="sp-card sp-tb"
              x-data="{ filters: {{ (count($chips) - (filled(request('search')) ? 1 : 0) - (! empty($locationIsDefault) ? 1 : 0)) > 0 ? 'true' : 'false' }} }">
            <div class="sp-tb__row">
                <div class="sp-tb__search supply-search">
                    <svg class="sp-tb__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 10.5a6.5 6.5 0 11-13 0 6.5 6.5 0 0113 0z" /></svg>
                    <input type="search" name="search" value="{{ request('search') }}" placeholder="Search supplies" autocomplete="off" enterkeyhint="search"
                           aria-label="Search supplies by name, brand, model or item code"
                           class="sp-tb__input {{ filled(request('search')) ? 'filter-active' : '' }}">
                    @if(filled(request('search')))
                        <a href="{{ $toggle('search', null) }}" title="Clear search" aria-label="Clear search" class="sp-tb__clear">
                            <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                        </a>
                    @endif
                </div>

                {{-- Phones only: the dropdowns tuck away behind this button so the list stays in view. --}}
                <button type="button" class="sp-tb__toggle" @click="filters = ! filters" :aria-expanded="filters" aria-controls="supply-filter-fields" :class="filters && 'is-open'">
                    <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 4.5h18M6 12h12m-9 7.5h6" /></svg>
                    <span>Filters</span>
                    @if($activeFilters > 0)<b>{{ $activeFilters }}</b>@endif
                </button>

                <div id="supply-filter-fields" class="sp-tb__filters" :class="filters && 'is-open'">
                    @foreach($filterFields as $f)
                        @php $isOn = $fieldValue($f) !== '' && array_key_exists($fieldValue($f), $f['options']); @endphp
                        <div class="sp-sel {{ $isOn ? 'is-on' : '' }}">
                            <label for="filter-{{ $f['name'] }}">{{ $f['label'] }}</label>
                            <select id="filter-{{ $f['name'] }}" name="{{ $f['name'] }}">
                                <option value="{{ $f['allValue'] ?? '' }}" @selected($fieldValue($f) === '')>{{ $f['all'] }}</option>
                                @foreach($f['options'] as $value => $label)
                                    <option value="{{ $value }}" @selected($fieldValue($f) === (string) $value)>
                                        {{ $label }}@if($f['name'] === 'location' && (string) $value === (string) auth()->user()->location) — your branch @elseif($f['name'] === 'location' && (string) $value === (string) config('supplies.main_branch')) — main stock @endif
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                </div>
            </div>
            <p class="sp-tb__hint">Tip: type any mix of name, brand, model or item code (SUP-0042). Every word must match, so more words means a narrower result.</p>

            <div id="supply-chips" data-live-list style="margin-top:0">
                @if($locationIsDefault)
                    <p class="pt-3 text-xs text-gray-500" style="margin-top:.75rem">
                        Showing items kept in <span class="font-semibold text-gray-700">{{ $branches[$location] ?? $location }}</span>
                        @if($location === (string) auth()->user()->location) — your branch @else — the main stock you can request from @endif.
                        <a href="{{ $allBranchesUrl }}" class="font-medium text-green-700 hover:underline">Show all branches</a>
                    </p>
                @endif
                @if($hasFilters)
                    <div class="flex flex-wrap items-center gap-2 pt-3 border-t border-gray-100" style="margin-top:1rem">
                        <span class="text-xs text-gray-500 mr-1">
                            <span class="font-semibold text-gray-700">{{ number_format($supplies->total()) }}</span> matching item{{ $supplies->total() === 1 ? '' : 's' }}
                        </span>
                        @foreach($chips as $chip)
                            <a href="{{ $chip['href'] ?? $toggle($chip['key'], null) }}" class="filter-chip" title="Remove this filter">
                                <span>{{ $chip['label'] }}</span>
                                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                            </a>
                        @endforeach
                        <a href="{{ route('supplies.index') }}" class="ml-auto text-xs font-medium text-gray-500 hover:text-gray-800 underline">Clear all</a>
                    </div>
                @endif
            </div>
        </form>

        <div id="supply-results" data-live-list data-live-scroll class="space-y-4">
            {{-- Item + Stock always show; everything else folds in progressively so the table never scrolls sideways. --}}
            <div>
                @if($supplies->isEmpty())
                    <div class="flex flex-col items-center justify-center rounded-2xl border border-gray-100 bg-white px-6 py-14 text-center shadow-sm md:rounded-none md:border-0 md:shadow-none">
                        @if($hasFilters)
                            @if(filled(request('search')))
                                <p class="text-gray-700 font-medium">No supplies match “{{ request('search') }}”</p>
                                <p class="text-gray-400 text-sm mt-1 max-w-sm">Try fewer words, only the model number, or check the spelling. Active filters may also be hiding items.</p>
                            @else
                                <p class="text-gray-700 font-medium">No supplies match your filters</p>
                                <p class="text-gray-400 text-sm mt-1">Try a different filter, or look at every branch.</p>
                            @endif
                            <a href="{{ $allBranchesUrl }}" class="btn btn-primary mt-4">Show all branches</a>
                        @else
                            <p class="text-gray-700 font-medium">No supplies yet</p>
                            <p class="text-gray-400 text-sm mt-1">{{ $canManage ? 'Add your first item to start tracking stock.' : 'Nothing has been logged yet.' }}</p>
                            @if($canManage)
                                <a href="{{ route('supplies.create') }}" class="btn btn-primary mt-4">Add first item</a>
                            @endif
                        @endif
                    </div>
                @else
                    {{-- Phones: one card per item --}}
                    <div class="space-y-3 md:hidden">
                        @foreach($supplies as $supply)
                            @php
                                $qtyColor = ['ok' => 'text-gray-900', 'low' => 'text-amber-700', 'critical' => 'text-orange-600', 'out' => 'text-rose-600'][$supply->stock_status];
                                $reserved = $supply->reserved_quantity;
                                $canRequest = $supply->available_quantity > 0 && $supply->canBeRequestedBy($user);
                                $alreadyAsked = in_array($supply->id, $requestedIds, true);
                                $detail = collect([$supply->brand, $supply->model_no])->filter()->implode(' · ');
                            @endphp
                            <x-m-card :href="route('supplies.show', $supply)" :label="'View '.$supply->name">
                                <x-slot name="lead"><x-supply-image :supply="$supply" size="md" /></x-slot>
                                <x-slot name="title">{!! \App\Support\SearchHighlight::apply($supply->name, request('search')) !!}</x-slot>
                                <x-slot name="sub">
                                    <span class="font-mono">{{ $supply->code }}</span>@if($detail) · {!! \App\Support\SearchHighlight::apply($detail, request('search')) !!}@endif
                                    <span class="mt-1.5 block"><x-supply-status-badge :status="$supply->stock_status" /></span>
                                </x-slot>

                                <x-m-meta label="In stock">
                                    <span class="font-semibold tabular-nums {{ $qtyColor }}">{{ number_format($supply->quantity) }}</span>
                                    <span class="text-xs text-gray-400">{{ $supply->unit }}</span>
                                    @if($reserved > 0)
                                        <span class="block text-[11px] text-sky-600">{{ number_format($reserved) }} reserved</span>
                                    @elseif($canManage)
                                        <span class="block text-[11px] text-gray-400">Reorder at {{ number_format($supply->reorder_level) }}</span>
                                    @endif
                                </x-m-meta>
                                <x-m-meta label="Branch">{{ $supply->branch_name ?? '—' }}</x-m-meta>
                                <x-m-meta label="Category" wide>{{ $supply->category_label }}</x-m-meta>

                                <x-slot name="actions">
                                    @if($canRequest && ! $alreadyAsked)
                                        <div x-data class="flex-1 flex">
                                            <button type="button" class="btn btn-primary btn-sm w-full" x-show="! $store.basket.has({{ $supply->id }})" @click="$store.basket.add(@js($supply->basketPayload()))">Add to request</button>
                                            <div class="sp-step w-full justify-between" x-show="$store.basket.has({{ $supply->id }})" x-cloak>
                                                <button type="button" @click="$store.basket.dec({{ $supply->id }})" aria-label="One fewer">&minus;</button>
                                                <output x-text="$store.basket.qty({{ $supply->id }}) + ' in request'"></output>
                                                <button type="button" @click="$store.basket.inc({{ $supply->id }})" :disabled="$store.basket.qty({{ $supply->id }}) >= {{ $supply->available_quantity }}" aria-label="One more">+</button>
                                            </div>
                                        </div>
                                    @elseif($alreadyAsked)
                                        <span class="sp-tag flex-1 justify-center">Already requested</span>
                                    @endif
                                    <a href="{{ route('supplies.show', $supply) }}" class="btn btn-secondary btn-sm flex-1">View</a>
                                    @if($canManage)
                                        <a href="{{ route('supplies.edit', $supply) }}" class="btn btn-soft btn-sm flex-1">Edit</a>
                                    @endif
                                    @if($isAdmin)
                                        <x-confirm-action-modal
                                            id="delete-supply-m-{{ $supply->id }}"
                                            action="{{ route('admin.supplies.destroy', $supply) }}"
                                            title="Delete this item?"
                                            message="Remove {{ $supply->name }} ({{ $supply->code }}) and its stock history? This can't be undone."
                                            confirm-label="Delete Item"
                                            trigger-label="Delete"
                                            trigger-class="btn btn-danger btn-sm flex-1"
                                        />
                                    @endif
                                </x-slot>
                            </x-m-card>
                        @endforeach
                    </div>

                    {{-- Tablets and up: the table --}}
                    <div class="sp-card hidden md:block">
                        <table class="sp-table">
                            <thead>
                                <tr>
                                    <th>Item</th>
                                    <th class="hidden lg:table-cell">Category</th>
                                    <th class="hidden md:table-cell">Branch</th>
                                    <th>In stock</th>
                                    <th class="hidden sm:table-cell">Status</th>
                                    <th class="sp-th-actions"><span class="sr-only">Actions</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($supplies as $supply)
                                    @php
                                        $reserved = $supply->reserved_quantity;
                                        // Anyone can ask for it when some is free and it's kept at their own branch (or the main stock).
                                        $canRequest = $supply->available_quantity > 0 && $supply->canBeRequestedBy($user);
                                        $alreadyAsked = in_array($supply->id, $requestedIds, true);
                                        $detail = collect([$supply->brand, $supply->model_no])->filter()->implode(' · ');
                                        $meterPct = $supply->reorder_level > 0
                                            ? min(100, (int) round($supply->quantity / ($supply->reorder_level * 2) * 100))
                                            : ($supply->quantity > 0 ? 100 : 0);
                                    @endphp
                                    <tr class="sp-row">
                                        <td class="max-w-0 w-full">
                                            <div class="sp-item">
                                                <a href="{{ route('supplies.show', $supply) }}" tabindex="-1" aria-hidden="true" class="shrink-0"><x-supply-image :supply="$supply" size="sm" /></a>
                                                <div class="min-w-0">
                                                    <a href="{{ route('supplies.show', $supply) }}" class="sp-item__name">{!! \App\Support\SearchHighlight::apply($supply->name, request('search')) !!}</a>
                                                    <p class="sp-item__sub"><span class="font-mono">{{ $supply->code }}</span>@if($detail) · {!! \App\Support\SearchHighlight::apply($detail, request('search')) !!}@endif</p>
                                                    <p class="sp-item__fold lg:hidden">{{ $supply->category_label }}<span class="md:hidden"> · {{ $supply->branch_name ?? '—' }}</span></p>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="hidden lg:table-cell whitespace-nowrap text-gray-600">{{ $supply->category_label }}</td>
                                        <td class="hidden md:table-cell whitespace-nowrap text-gray-600">{{ $supply->branch_name ?? '—' }}</td>
                                        <td class="sp-stock">
                                            <p class="sp-stock__n sp-qty--{{ $supply->stock_status }}">{{ number_format($supply->quantity) }} <small>{{ $supply->unit }}</small></p>
                                            <span class="sp-meter sp-meter--{{ $supply->stock_status }}" title="Reorder level: {{ number_format($supply->reorder_level) }}"><i style="width: {{ $meterPct }}%"></i></span>
                                            @if($reserved > 0)
                                                <p class="sp-stock__note sp-stock__note--reserved">{{ number_format($reserved) }} reserved</p>
                                            @elseif($canManage)
                                                <p class="sp-stock__note">Reorder at {{ number_format($supply->reorder_level) }}</p>
                                            @endif
                                        </td>
                                        <td class="hidden sm:table-cell whitespace-nowrap"><x-supply-status-badge :status="$supply->stock_status" /></td>
                                        <td class="sp-td-actions">
                                            <div class="sp-actions">
                                                @if($canRequest && ! $alreadyAsked)
                                                    <div x-data class="sp-reqctl">
                                                        <button type="button" class="btn btn-primary btn-sm" x-show="! $store.basket.has({{ $supply->id }})"
                                                                @click="$store.basket.add(@js($supply->basketPayload()))">
                                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14" /></svg>
                                                            Add
                                                        </button>
                                                        <div class="sp-step" x-show="$store.basket.has({{ $supply->id }})" x-cloak>
                                                            <button type="button" @click="$store.basket.dec({{ $supply->id }})" aria-label="One fewer {{ $supply->name }}">&minus;</button>
                                                            <output x-text="$store.basket.qty({{ $supply->id }})" aria-live="polite"></output>
                                                            <button type="button" @click="$store.basket.inc({{ $supply->id }})" :disabled="$store.basket.qty({{ $supply->id }}) >= {{ $supply->available_quantity }}" aria-label="One more {{ $supply->name }}">+</button>
                                                        </div>
                                                    </div>
                                                @elseif($alreadyAsked)
                                                    <span class="sp-tag" title="You already have a request for this item in progress">Requested</span>
                                                @endif

                                                @if($canManage)
                                                    <div class="um-menu" x-data="{ open: false, up: false }"
                                                         @keydown.escape.window="open = false" @click.outside="open = false" @open-modal.window="open = false">
                                                        <button type="button" class="um-kebab" aria-haspopup="menu" :aria-expanded="open" aria-label="More actions for {{ $supply->name }}"
                                                                @click="up = ($el.getBoundingClientRect().bottom + 220 > window.innerHeight); open = ! open">
                                                            <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="12" cy="5" r="1.7"/><circle cx="12" cy="12" r="1.7"/><circle cx="12" cy="19" r="1.7"/></svg>
                                                        </button>
                                                        <div class="um-panel" :class="up && 'um-panel--up'" x-show="open" x-cloak role="menu">
                                                            <a role="menuitem" href="{{ route('supplies.show', $supply) }}" class="um-item um-i-view">View item</a>
                                                            <a role="menuitem" href="{{ route('supplies.edit', $supply) }}" class="um-item um-i-edit">Edit item</a>
                                                            @if($isAdmin)
                                                                <div class="um-sep" role="separator"></div>
                                                                <x-confirm-action-modal
                                                                    id="delete-supply-{{ $supply->id }}"
                                                                    action="{{ route('admin.supplies.destroy', $supply) }}"
                                                                    title="Delete this item?"
                                                                    message="Remove {{ $supply->name }} ({{ $supply->code }}) and its stock history? This can't be undone."
                                                                    confirm-label="Delete Item"
                                                                    trigger-label="Delete item"
                                                                    trigger-class="um-item um-i-delete um-item--danger"
                                                                />
                                                            @endif
                                                        </div>
                                                    </div>
                                                @else
                                                    <a href="{{ route('supplies.show', $supply) }}" class="btn btn-light btn-sm">Details</a>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            <div class="bg-white border border-gray-200 rounded-xl px-4 py-3.5">{{ $supplies->links() }}</div>
        </div>
    </div>

    {{-- The request basket: add several items, send one request --}}
    @include('admin.supplies._basket', ['onIndex' => true])
</x-app-layout>
