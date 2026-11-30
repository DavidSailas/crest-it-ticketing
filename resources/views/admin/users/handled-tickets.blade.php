<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center gap-3">
            <a href="{{ $backUrl }}" class="text-gray-400 hover:text-gray-600" aria-label="Back to profile">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" /></svg>
            </a>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Ticket history</h2>
        </div>
    </x-slot>

    @php
        // Wrap what the person searched for in <mark>, after escaping the text, so it is always safe to print.
        $words = $q === '' ? [] : array_slice(preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY), 0, 6);
        $pattern = $words ? '/('.implode('|', array_map(fn ($w) => preg_quote(e($w), '/'), $words)).')/iu' : null;
        $hl = function (?string $text) use ($pattern) {
            $safe = e((string) $text);
            return $pattern ? preg_replace($pattern, '<mark>$1</mark>', $safe) : $safe;
        };
        $nice = function (float $min): string {
            if ($min < 60) return max(1, (int) round($min)).' min';
            if ($min < 1440) return rtrim(rtrim(number_format($min / 60, 1), '0'), '.').' hr';
            return rtrim(rtrim(number_format($min / 1440, 1), '0'), '.').' days';
        };
        $keep = request()->except('page');
        $tabUrl = fn (string $key) => request()->url().'?'.http_build_query(array_merge($keep, ['status' => $key]));
        $total = $tickets->total();
        $roleLabel = $user->role === 'admin' ? 'System Administrator' : 'IT Support';
        $accent = ['resolved' => '#16a34a', 'closed' => '#16a34a', 'in_progress' => '#2563eb', 'open' => '#d97706',
                   'pending' => '#7c3aed', 'pending_backend' => '#0d9488', 'pending_vendor' => '#ea580c'];
        $tiles = [
            'all' => ['Handled', 'all'], 'solved' => ['Solved', 'solved'],
            'in_progress' => ['In progress', 'in_progress'], 'pending' => ['Pending', 'pending'],
        ];
    @endphp

    <style>
        .hx { --b:#e5e7eb; --bg:#fff; --soft:#f6f8fa; --tx:#111827; --mut:#6b7280; --acc:#1a6b3c; --accbg:#ecfdf3; color:var(--tx); }
        html.dark .hx { --b:#2a323c; --bg:#161b22; --soft:#1b222b; --tx:#f1f5f9; --mut:#94a3b8; --acc:#34c782; --accbg:#12261b; color-scheme:dark; }
        .hx * { box-sizing:border-box; }
        .hx-card { background:var(--bg); border:1px solid var(--b); border-radius:16px; }

        /* engineer header */
        .hx-who { display:flex; flex-wrap:wrap; align-items:center; gap:16px 18px; padding:20px 22px; }
        .hx-who__info { flex:1 1 14rem; min-width:0; }
        .hx-who h1 { margin:0; font-size:20px; font-weight:800; line-height:1.2; }
        .hx-who p { margin:3px 0 0; font-size:13px; color:var(--mut); }
        .hx-role { display:inline-block; margin-left:6px; padding:2px 10px; border-radius:999px; background:var(--accbg); color:var(--acc); font-size:11.5px; font-weight:700; vertical-align:middle; }
        .hx-tiles { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:10px; flex:1 1 100%; }
        .hx-tile { display:block; padding:12px 14px; border-radius:12px; border:1px solid var(--b); background:var(--soft); text-decoration:none; color:inherit; transition:border-color .15s, transform .15s; }
        .hx-tile:hover { border-color:var(--acc); }
        .hx-tile b { display:block; font-size:24px; line-height:1.1; font-weight:800; }
        .hx-tile span { display:block; margin-top:2px; font-size:12px; font-weight:600; color:var(--mut); }
        .hx-tile.is-on { background:var(--accbg); border-color:var(--acc); }
        .hx-tile.is-on b, .hx-tile.is-on span { color:var(--acc); }

        /* search + filters */
        .hx-find { padding:18px 20px; display:grid; gap:12px; }
        .hx-search { display:flex; gap:8px; }
        .hx-search__box { position:relative; flex:1; }
        .hx-search__box svg { position:absolute; left:14px; top:50%; transform:translateY(-50%); color:var(--mut); pointer-events:none; }
        .hx-field { display:block; width:100%; height:42px; border:1px solid var(--b); background-color:var(--bg); color:var(--tx); border-radius:10px; padding:0 12px; font-size:14px; }
        .hx-search__box .hx-field { height:48px; padding-left:42px; font-size:15px; border-radius:12px; }
        .hx-field:focus { outline:2px solid var(--acc); outline-offset:0; border-color:var(--acc); box-shadow:none; }
        /* One clean chevron. (A "background" shorthand here used to repeat the app's arrow across the box.) */
        .hx .hx-select { appearance:none; -webkit-appearance:none; padding-right:38px; cursor:pointer; text-overflow:ellipsis;
            background-image:url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%236b7280' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.6' d='M6 8l4 4 4-4'/%3e%3c/svg%3e");
            background-repeat:no-repeat; background-position:right 12px center; background-size:16px 16px; }
        html.dark .hx .hx-select { background-image:url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%239aa3ad' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.6' d='M6 8l4 4 4-4'/%3e%3c/svg%3e"); }
        .hx-btn { display:inline-flex; align-items:center; justify-content:center; padding:0 24px; border-radius:12px; border:0; background:var(--acc); color:#fff; font-weight:700; font-size:14.5px; cursor:pointer; }
        .hx-btn:hover { filter:brightness(1.08); }
        html.dark .hx-btn { color:#06210f; }
        .hx-filters { display:grid; grid-template-columns:repeat(auto-fit,minmax(160px,1fr)); gap:10px 12px; align-items:end; }
        .hx-filters label { display:block; margin-bottom:4px; font-size:11px; font-weight:700; letter-spacing:.05em; text-transform:uppercase; color:var(--mut); }
        .hx-clear { display:inline-block; font-size:13px; color:var(--acc); font-weight:700; text-decoration:none; padding:10px 0; }
        .hx-clear:hover { text-decoration:underline; }
        .hx-count { font-size:13px; color:var(--mut); padding:2px 2px 0; }
        .hx-count b { color:var(--tx); }

        /* results */
        .hx-list { display:grid; gap:12px; }
        .hx-item { position:relative; padding:16px 20px 14px 22px; display:grid; gap:10px; overflow:hidden; transition:box-shadow .15s, border-color .15s; }
        .hx-item::before { content:""; position:absolute; inset:0 auto 0 0; width:4px; background:var(--st, var(--b)); }
        .hx-item:hover { box-shadow:0 4px 18px rgba(0,0,0,.08); border-color:color-mix(in srgb,var(--st, var(--b)) 55%,var(--b)); }
        .hx-item__head { display:flex; flex-wrap:wrap; gap:8px 12px; align-items:flex-start; justify-content:space-between; }
        .hx-title { margin:0; font-size:16px; font-weight:700; line-height:1.35; overflow-wrap:anywhere; flex:1 1 16rem; }
        .hx-title a { color:inherit; text-decoration:none; }
        .hx-title a:hover { color:var(--acc); }
        .hx-num { display:block; font-family:ui-monospace,Menlo,Consolas,monospace; font-size:11.5px; color:var(--mut); font-weight:600; margin-bottom:2px; letter-spacing:.02em; }
        .hx-badges { display:flex; flex-wrap:wrap; gap:6px; }
        .hx-meta { display:flex; flex-wrap:wrap; align-items:center; gap:6px 14px; font-size:13px; color:var(--mut); }
        .hx-meta b { color:var(--tx); font-weight:600; }
        .hx-cat { display:inline-block; padding:2px 10px; border-radius:999px; background:var(--soft); border:1px solid var(--b); font-size:12px; font-weight:600; color:var(--tx); }
        .hx-sol { border-radius:12px; background:var(--accbg); border:1px solid color-mix(in srgb,var(--acc) 22%,var(--b)); padding:12px 15px; }
        .hx-sol__label { display:flex; align-items:center; gap:6px; margin:0 0 4px; font-size:11px; font-weight:800; letter-spacing:.06em; text-transform:uppercase; color:var(--acc); }
        .hx-sol p.hx-sol__text { margin:0; font-size:14px; line-height:1.6; white-space:pre-line; overflow-wrap:anywhere; }
        .hx-sol details summary { cursor:pointer; margin-top:8px; font-size:12.5px; font-weight:700; color:var(--acc); list-style:none; }
        .hx-sol details summary::-webkit-details-marker { display:none; }
        .hx-sol details[open] summary { margin-bottom:6px; }
        .hx-sol details[open] summary + p { margin:0; }
        .hx-sol--none { background:var(--soft); border-style:dashed; border-color:var(--b); }
        .hx-sol--none .hx-sol__label { color:var(--mut); }
        .hx-wait { margin:0; font-size:13px; color:var(--mut); font-style:italic; }
        .hx-foot { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:6px 12px; padding-top:10px; border-top:1px solid var(--b); font-size:12.5px; color:var(--mut); }
        .hx-open { font-size:13px; font-weight:700; color:var(--acc); text-decoration:none; }
        .hx-open:hover { text-decoration:underline; }
        .hx mark { background:#fde68a; color:#111827; padding:0 2px; border-radius:3px; }
        .hx-empty { padding:48px 20px; text-align:center; color:var(--mut); font-size:14px; }
        .hx-empty b { display:block; color:var(--tx); font-size:16px; margin-bottom:4px; }
        .hx-pages { padding:10px 14px; }
        @media (max-width:640px) { .hx-tiles { grid-template-columns:repeat(2,minmax(0,1fr)); } .hx-search { flex-direction:column; } .hx-btn { height:44px; } }
    </style>

    <div class="hx py-8 max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">

        {{-- Who + the numbers (the numbers are also the status filters) --}}
        <section class="hx-card hx-who">
            <x-avatar :user="$user" size="lg" />
            <div class="hx-who__info">
                <h1>{{ $user->name }} <span class="hx-role">{{ $roleLabel }}</span></h1>
                <p>{{ collect([$user->position->name ?? null, $user->department->name ?? null, $user->branch_name ?? null])->filter()->implode(' · ') ?: 'Ticket history' }}</p>
                <p>Search what {{ explode(' ', trim($user->name))[0] }} has handled and read how each problem was solved.</p>
            </div>
            <div class="hx-tiles">
                @foreach($tiles as $key => [$label, $tab])
                    <a href="{{ $tabUrl($tab) }}" class="hx-tile {{ $group === $key ? 'is-on' : '' }}"><b>{{ $tabCounts[$key] }}</b><span>{{ $label }}</span></a>
                @endforeach
            </div>
        </section>

        {{-- Search + filters --}}
        <form method="GET" action="{{ route('users.directory.tickets', $user) }}" class="hx-card hx-find">
            <input type="hidden" name="status" value="{{ $group }}">
            <div class="hx-search">
                <div class="hx-search__box">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
                    <input class="hx-field" type="search" name="q" value="{{ $q }}" placeholder="Search the problem, device, error message or INC number" autocomplete="off" @if($q === '') autofocus @endif>
                </div>
                <button type="submit" class="hx-btn">Search</button>
            </div>
            <div class="hx-filters">
                <div><label for="hx-cat">Category</label>
                    <select id="hx-cat" class="hx-field hx-select" name="category" onchange="this.form.submit()">
                        <option value="">All categories</option>
                        @foreach($categoryCounts as $cat => $n)
                            <option value="{{ $cat }}" @selected($category === $cat)>{{ $cat }} ({{ $n }})</option>
                        @endforeach
                    </select></div>
                <div><label for="hx-pri">Priority</label>
                    <select id="hx-pri" class="hx-field hx-select" name="priority" onchange="this.form.submit()">
                        <option value="">Any priority</option>
                        @foreach(['critical' => 'P1 Critical', 'high' => 'P2 High', 'medium' => 'P3 Medium', 'low' => 'P4 Low'] as $key => $label)
                            <option value="{{ $key }}" @selected($priority === $key)>{{ $label }}</option>
                        @endforeach
                    </select></div>
                <div><label for="hx-from">Opened from</label><input id="hx-from" class="hx-field" type="date" name="from" value="{{ $from }}" onchange="this.form.submit()"></div>
                <div><label for="hx-to">Opened to</label><input id="hx-to" class="hx-field" type="date" name="to" value="{{ $to }}" onchange="this.form.submit()"></div>
                <div><label for="hx-sort">Sort by</label>
                    <select id="hx-sort" class="hx-field hx-select" name="sort" onchange="this.form.submit()">
                        <option value="newest" @selected($sort === 'newest')>Newest first</option>
                        <option value="oldest" @selected($sort === 'oldest')>Oldest first</option>
                    </select></div>
                @if($filtersOn)
                    <div><a class="hx-clear" href="{{ route('users.directory.tickets', $user) }}">Clear filters</a></div>
                @endif
            </div>
        </form>

        <p class="hx-count">
            @if($total === 0) No tickets found
            @else Showing <b>{{ $tickets->firstItem() }}–{{ $tickets->lastItem() }}</b> of <b>{{ $total }}</b> {{ $total === 1 ? 'ticket' : 'tickets' }}
            @endif
            @if($q !== '') matching <b>“{{ $q }}”</b>@endif
        </p>

        {{-- Results --}}
        @if($tickets->isEmpty())
            <div class="hx-card hx-empty">
                @if($tabCounts['all'] === 0)
                    <b>No tickets yet</b>Nothing has been assigned to {{ $user->name }} so far.
                @else
                    <b>No tickets match</b>Try fewer words or a different spelling, or
                    <a class="hx-clear" href="{{ route('users.directory.tickets', $user) }}">clear the filters</a>.
                @endif
            </div>
        @else
            <div class="hx-list">
                @foreach($tickets as $t)
                    @php
                        $done = in_array($t->status, ['resolved', 'closed'], true);
                        $sol = trim((string) $t->solution);
                    @endphp
                    <article class="hx-card hx-item" style="--st: {{ $accent[$t->status] ?? '#9ca3af' }}">
                        <div class="hx-item__head">
                            <h3 class="hx-title"><a href="{{ route('tickets.show', $t) }}"><span class="hx-num">{{ $t->ticket_number }}</span>{!! $hl($t->title) !!}</a></h3>
                            <div class="hx-badges"><x-status-badge :status="$t->status" /><x-priority-badge :priority="$t->priority" /></div>
                        </div>

                        <div class="hx-meta">
                            <span class="hx-cat">{!! $hl($t->category) !!}@if($t->subcategory) › {!! $hl($t->subcategory) !!}@endif</span>
                            <span>Requested by <b>{!! $hl($t->creator->name ?? '—') !!}</b>@if($t->department) · {!! $hl($t->department) !!}@endif</span>
                        </div>

                        @if($sol !== '')
                            <div class="hx-sol">
                                <p class="hx-sol__label">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg>
                                    How it was resolved
                                </p>
                                <p class="hx-sol__text">{!! $hl(\Illuminate\Support\Str::limit($sol, 260)) !!}</p>
                                @if(mb_strlen($sol) > 260)
                                    <details><summary>Read the full solution</summary><p class="hx-sol__text">{!! $hl($sol) !!}</p></details>
                                @endif
                            </div>
                        @elseif($done)
                            <div class="hx-sol hx-sol--none"><p class="hx-sol__label">How it was resolved</p><p class="hx-sol__text">No solution note was written. Open the ticket to read the conversation.</p></div>
                        @else
                            <p class="hx-wait">Still being worked on. The solution will appear here once it is resolved.</p>
                        @endif

                        <div class="hx-foot">
                            <span>
                                Opened {{ $t->created_at->format('M j, Y') }}
                                @if($done && $t->resolved_at) · Solved in {{ $nice($t->resolutionMinutes()) }}
                                @else · Updated {{ $t->updated_at->diffForHumans() }}
                                @endif
                            </span>
                            <a class="hx-open" href="{{ route('tickets.show', $t) }}">Open ticket →</a>
                        </div>
                    </article>
                @endforeach
            </div>

            @if($tickets->hasPages())
                <div class="hx-card hx-pages">{{ $tickets->links() }}</div>
            @endif
        @endif
    </div>
</x-app-layout>
