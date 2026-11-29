{{-- The meeting behind a "Meeting Request" ticket. Everything a person needs is here: when, where, who, the Join button,
     add-to-calendar, and what happens next. Nobody has to hunt through the Meetings page for the link. --}}
@php
    $viewer = auth()->user();
    $manager = $viewer->isAdmin() || $viewer->isItSupport();
    $display = $meeting->displayStatus();
    $upcoming = $meeting->isActive() && ! $meeting->hasEnded();
    $isZoom = $meeting->usesZoom();
    $isClient = $meeting->joinsClientMeeting();
    $hasLink = filled($meeting->join_url);
    $live = $meeting->status === 'confirmed' && $meeting->starts_at->lte(now()) && $meeting->ends_at->gt(now());
    $soon = $meeting->status === 'confirmed' && $meeting->starts_at->gt(now()) && $meeting->starts_at->lte(now()->addMinutes(15));
    $space = $meeting->space;
    $color = $space?->color ?: '#1a6b3c';
    $tone = ['pending' => 'amber', 'confirmed' => 'green', 'completed' => 'gray', 'declined' => 'red', 'cancelled' => 'gray'][$display] ?? 'gray';

    $mins = (int) round($meeting->starts_at->diffInMinutes($meeting->ends_at));
    $duration = $mins >= 60
        ? intdiv($mins, 60).' hr'.($mins % 60 ? ' '.($mins % 60).' min' : '')
        : $mins.' min';

    // The small line under the title: when it starts / ends
    if ($live) { $countdown = 'Happening now'; }
    elseif ($upcoming) { $countdown = 'Starts '.$meeting->starts_at->diffForHumans(); }
    else { $countdown = 'Ended '.$meeting->ends_at->diffForHumans(); }

    $people = filled($meeting->attendees)
        ? collect(preg_split('/[,;\n]+/', (string) $meeting->attendees, -1, PREG_SPLIT_NO_EMPTY))->map(fn ($p) => trim($p))->filter()->take(12)->values()
        : collect();

    $where = $meeting->platformLabel();
    $whereSub = ($space && filled($space->location) && ! $space->isVirtual()) ? $space->location : null;

    // Progress: Requested -> Confirmed -> Meeting. A declined / cancelled meeting ends in red instead.
    $steps = [['Requested', 'done']];
    if (in_array($display, ['declined', 'cancelled'], true)) {
        $steps[] = [$display === 'declined' ? 'Declined' : 'Cancelled', 'bad'];
    } elseif ($display === 'pending') {
        $steps[] = ['IT confirms', 'now'];
        $steps[] = ['Meeting', 'todo'];
    } elseif ($display === 'completed') {
        $steps[] = ['Confirmed', 'done'];
        $steps[] = ['Completed', 'done'];
    } else {
        $steps[] = ['Confirmed', 'done'];
        $steps[] = [$live ? 'In progress' : 'Meeting', $live ? 'now' : 'todo'];
    }
@endphp

<link rel="stylesheet" href="{{ asset('css/meetings.css') }}?v={{ @filemtime(public_path('css/meetings.css')) }}">
<style>
    .tm { --tm:{{ $color }}; background:#fff; border:1px solid #e5e7eb; border-radius:1rem; overflow:hidden; margin-bottom:1.5rem; box-shadow:0 1px 3px rgba(17,24,39,.06); }
    .tm__hero { position:relative; display:flex; flex-wrap:wrap; align-items:center; gap:1rem 1.25rem; padding:1.25rem 1.25rem 1.1rem 1.5rem; background:linear-gradient(135deg,color-mix(in srgb,var(--tm) 9%,#fff),#fff 70%); border-bottom:1px solid #f1f5f9; }
    .tm__hero::before { content:""; position:absolute; inset:0 auto 0 0; width:.35rem; background:var(--tm); }
    .tm__date { flex:none; width:4.25rem; border-radius:.9rem; overflow:hidden; text-align:center; background:#fff; border:1px solid #e5e7eb; box-shadow:0 1px 2px rgba(17,24,39,.06); line-height:1.1; }
    .tm__date small { display:block; padding:.25rem 0; font-size:.68rem; font-weight:700; letter-spacing:.08em; text-transform:uppercase; background:var(--tm); color:#fff; }
    .tm__date b { display:block; padding:.35rem 0 0; font-size:1.65rem; font-weight:800; color:#111827; }
    .tm__date span { display:block; padding:0 0 .4rem; font-size:.7rem; font-weight:600; color:#6b7280; }
    .tm__main { flex:1 1 15rem; min-width:0; }
    .tm__kicker { display:flex; flex-wrap:wrap; align-items:center; gap:.5rem; margin-bottom:.2rem; font-size:.7rem; font-weight:700; letter-spacing:.07em; text-transform:uppercase; color:#6b7280; }
    .tm__title { margin:0; font-size:1.2rem; font-weight:800; line-height:1.25; color:#111827; overflow-wrap:anywhere; }
    .tm__time { display:flex; flex-wrap:wrap; align-items:center; gap:.4rem .6rem; margin-top:.4rem; font-size:.9rem; color:#374151; }
    .tm__time b { font-weight:700; }
    .tm__pill { display:inline-flex; align-items:center; gap:.3rem; padding:.15rem .6rem; border-radius:9999px; background:#f3f4f6; font-size:.74rem; font-weight:600; color:#4b5563; }
    .tm__pill--live { background:#dcfce7; color:#15803d; }
    .tm__pill--live::before { content:""; width:.45rem; height:.45rem; border-radius:50%; background:#16a34a; animation:tmdot 1.4s ease-in-out infinite; }
    @keyframes tmdot { 0%,100% { opacity:1; } 50% { opacity:.3; } }
    .tm__badge { font-size:.72rem; font-weight:700; padding:.22rem .65rem; border-radius:9999px; border:1px solid; letter-spacing:0; text-transform:none; }
    .tm__badge--green { background:#ecfdf3; color:#15803d; border-color:#bbf7d0; }
    .tm__badge--amber { background:#fffbeb; color:#b45309; border-color:#fde68a; }
    .tm__badge--red { background:#fef2f2; color:#b91c1c; border-color:#fecaca; }
    .tm__badge--gray { background:#f3f4f6; color:#4b5563; border-color:#e5e7eb; }
    /* progress */
    .tm__steps { display:flex; gap:.5rem; padding:.9rem 1.25rem; border-bottom:1px solid #f1f5f9; background:#fcfcfd; }
    .tm__step { flex:1 1 0; min-width:0; }
    .tm__step i { display:block; height:.3rem; border-radius:9999px; background:#e5e7eb; }
    .tm__step span { display:block; margin-top:.35rem; font-size:.72rem; font-weight:600; color:#9ca3af; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .tm__step--done i { background:#16a34a; } .tm__step--done span { color:#374151; }
    .tm__step--now i { background:linear-gradient(90deg,#f59e0b,#fcd34d); } .tm__step--now span { color:#b45309; }
    .tm__step--bad i { background:#ef4444; } .tm__step--bad span { color:#b91c1c; }
    .tm__body { padding:1.1rem 1.25rem 1.25rem; display:grid; gap:1rem; }
    .tm__facts { display:grid; grid-template-columns:repeat(auto-fit,minmax(13rem,1fr)); gap:.75rem; margin:0; }
    .tm__fact { display:flex; gap:.7rem; align-items:flex-start; padding:.75rem .85rem; border:1px solid #eef0f3; border-radius:.75rem; background:#fafafa; }
    .tm__ico { flex:none; width:2rem; height:2rem; border-radius:.6rem; display:flex; align-items:center; justify-content:center; background:color-mix(in srgb,var(--tm) 12%,#fff); color:var(--tm); }
    .tm__fact dt { font-size:.66rem; font-weight:700; letter-spacing:.06em; text-transform:uppercase; color:#9ca3af; }
    .tm__fact dd { margin:.1rem 0 0; font-size:.88rem; font-weight:600; color:#1f2937; overflow-wrap:anywhere; }
    .tm__fact dd small { display:block; margin-top:.1rem; font-size:.76rem; font-weight:400; color:#6b7280; }
    .tm__chips { display:flex; flex-wrap:wrap; gap:.35rem; margin-top:.2rem; }
    .tm__chips span { padding:.12rem .55rem; border-radius:9999px; background:#eef2f7; font-size:.76rem; font-weight:600; color:#374151; }
    .tm__cta { display:flex; flex-wrap:wrap; align-items:center; gap:.6rem; padding:.95rem 1rem; border-radius:.85rem; background:#f0f9f3; border:1px solid #cfe8d8; }
    .tm__cta--wait { background:#fffbeb; border-color:#fde68a; }
    .tm__cta--off { background:#f9fafb; border-color:#e5e7eb; }
    .tm__msg { flex:1 1 14rem; font-size:.84rem; color:#374151; line-height:1.45; }
    .tm__msg b { display:block; color:#111827; font-size:.92rem; }
    .tm__join { display:inline-flex; align-items:center; gap:.45rem; padding:.65rem 1.2rem; border-radius:.6rem; background:#1a6b3c; color:#fff !important; font-weight:700; font-size:.9rem; text-decoration:none; border:0; cursor:pointer; }
    .tm__join:hover { background:#15572f; }
    .tm__join--live { animation:tmpulse 1.8s ease-in-out infinite; }
    @keyframes tmpulse { 0%,100% { box-shadow:0 0 0 0 rgba(26,107,60,.45); } 50% { box-shadow:0 0 0 7px rgba(26,107,60,0); } }
    .tm__sec { display:inline-flex; align-items:center; gap:.4rem; padding:.5rem .85rem; border-radius:.5rem; border:1px solid #d1d5db; background:#fff; color:#374151 !important; font-weight:600; font-size:.8rem; text-decoration:none; cursor:pointer; }
    .tm__sec:hover { background:#f3f4f6; }
    .tm__link { font-size:.78rem; color:#6b7280; overflow-wrap:anywhere; font-weight:400; }
    .tm__note { font-size:.84rem; color:#4b5563; padding:.65rem .85rem; background:#f9fafb; border-radius:.5rem; border:1px solid #f1f5f9; white-space:pre-line; }
    .tm__form { display:flex; flex-wrap:wrap; gap:.5rem; align-items:flex-end; padding:.85rem 1rem; border:1px dashed #d1d5db; border-radius:.75rem; }
    .tm__form label { flex:1 1 100%; font-size:.78rem; font-weight:700; color:#374151; }
    .tm__form input[type=url] { flex:1 1 16rem; border:1px solid #d1d5db; border-radius:.5rem; padding:.5rem .7rem; font-size:.85rem; background:#fff; color:#111827; }
    .tm__err { color:#b91c1c; font-size:.78rem; flex:1 1 100%; }
    .tm__actions { display:flex; flex-wrap:wrap; gap:.5rem; }
    @media (max-width:520px) { .tm__hero { padding-left:1.25rem; } .tm__date { width:3.75rem; } .tm__title { font-size:1.05rem; } }
    html.dark .tm { background:#161b22; border-color:#2a323c; }
    html.dark .tm__hero { background:linear-gradient(135deg,color-mix(in srgb,var(--tm) 18%,#161b22),#161b22 70%); border-color:#232a33; }
    html.dark .tm__date { background:#1b222b; border-color:#2a323c; } html.dark .tm__date b { color:#f1f5f9; } html.dark .tm__date span { color:#94a3b8; }
    html.dark .tm__steps { background:#12171d; border-color:#232a33; } html.dark .tm__step i { background:#2a323c; } html.dark .tm__step--done span { color:#e2e8f0; }
    html.dark .tm__title, html.dark .tm__fact dd, html.dark .tm__msg b { color:#f1f5f9; } html.dark .tm__time, html.dark .tm__msg, html.dark .tm__note { color:#cbd5e1; }
    html.dark .tm__pill, html.dark .tm__chips span { background:#232b35; color:#cbd5e1; } html.dark .tm__pill--live { background:#14351f; color:#86efac; }
    html.dark .tm__fact { background:#1b222b; border-color:#2a323c; } html.dark .tm__ico { background:color-mix(in srgb,var(--tm) 22%,#1b222b); }
    html.dark .tm__cta { background:#16241d; border-color:#27442f; } html.dark .tm__cta--wait { background:#2a2312; border-color:#5b4a14; }
    html.dark .tm__cta--off, html.dark .tm__note { background:#1b222b; border-color:#2a323c; }
    html.dark .tm__sec { background:#1b222b; border-color:#3a4450; color:#e2e8f0 !important; }
    html.dark .tm__form { border-color:#3a4450; } html.dark .tm__form label { color:#e2e8f0; }
    html.dark .tm__form input[type=url] { background:#0f1419; border-color:#3a4450; color:#f1f5f9; }
</style>

<section class="tm" aria-label="Meeting details">
    {{-- Hero: the date, the subject and when --}}
    <div class="tm__hero">
        <div class="tm__date" aria-hidden="true">
            <small>{{ $meeting->starts_at->format('M') }}</small>
            <b>{{ $meeting->starts_at->format('j') }}</b>
            <span>{{ $meeting->starts_at->format('D') }}</span>
        </div>
        <div class="tm__main">
            <div class="tm__kicker">
                Meeting request
                <span class="tm__badge tm__badge--{{ $tone }}">{{ \App\Models\Meeting::STATUS_LABELS[$display] ?? ucfirst($display) }}</span>
            </div>
            <h3 class="tm__title">{{ $meeting->subject }}</h3>
            <div class="tm__time">
                <b>{{ $meeting->starts_at->format('g:i A') }} – {{ $meeting->ends_at->format('g:i A') }}</b>
                <span class="tm__pill">{{ $duration }}</span>
                <span class="tm__pill {{ $live ? 'tm__pill--live' : '' }}">{{ $countdown }}</span>
            </div>
        </div>
    </div>

    {{-- Where this request is up to --}}
    <div class="tm__steps" aria-label="Progress">
        @foreach($steps as [$stepLabel, $stepState])
            <div class="tm__step tm__step--{{ $stepState }}"><i></i><span>{{ $stepLabel }}</span></div>
        @endforeach
    </div>

    <div class="tm__body">
        <dl class="tm__facts">
            <div class="tm__fact">
                <span class="tm__ico"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s7-6.2 7-12a7 7 0 10-14 0c0 5.8 7 12 7 12z"/><circle cx="12" cy="9" r="2.5"/></svg></span>
                <div><dt>Where</dt><dd>{{ $where }}@if($whereSub)<small>{{ $whereSub }}</small>@endif</dd></div>
            </div>
            <div class="tm__fact">
                <span class="tm__ico"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0116 0"/></svg></span>
                <div><dt>Host</dt><dd>{{ $meeting->host?->name ?? 'Assigned when IT accepts' }}</dd></div>
            </div>
            @if($manager && $meeting->requester)
                <div class="tm__fact">
                    <span class="tm__ico"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 11a4 4 0 10-8 0"/><path d="M3 21a9 9 0 0118 0"/></svg></span>
                    <div><dt>Requested by</dt><dd>{{ $meeting->requester->name }}</dd></div>
                </div>
            @endif
            @if($people->isNotEmpty())
                <div class="tm__fact">
                    <span class="tm__ico"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8" r="3.5"/><path d="M2 20a7 7 0 0114 0M16 4.5a3.5 3.5 0 010 7M22 20a7 7 0 00-4-6.3"/></svg></span>
                    <div><dt>People ({{ $people->count() }})</dt><dd><span class="tm__chips">@foreach($people as $p)<span>{{ $p }}</span>@endforeach</span></dd></div>
                </div>
            @endif
            @if($meeting->online_type || $meeting->with_zoom)
                <div class="tm__fact">
                    <span class="tm__ico"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="6" width="13" height="12" rx="2"/><path d="M15 10l6-3v10l-6-3z"/></svg></span>
                    <div><dt>Online part</dt><dd>{{ $isClient ? "Client's own meeting" : 'Company Zoom' }}<small>{{ $isClient ? 'Staff join the client\'s link from the room.' : 'Zoom is added on top of the room.' }}</small></dd></div>
                </div>
            @endif
        </dl>

        {{-- The one thing the person came for --}}
        @if($meeting->status === 'pending')
            <div class="tm__cta tm__cta--wait">
                <div class="tm__msg"><b>Waiting for IT to confirm</b>
                    {{ $manager ? 'Accept this ticket (or confirm it on the calendar) to confirm the meeting.' : 'Your time is held for you. You will be notified here and by email as soon as IT confirms.' }}</div>
            </div>
        @elseif($meeting->status === 'confirmed' && $upcoming)
            @if($isZoom && $hasLink)
                <div class="tm__cta">
                    <div class="tm__msg"><b>{{ $live ? 'The meeting is on now' : ($soon ? 'Starting in a few minutes' : 'Your Zoom link is ready') }}</b>
                        <span class="tm__link">{{ $meeting->join_url }}</span></div>
                    <a class="tm__join {{ $live || $soon ? 'tm__join--live' : '' }}" href="{{ $meeting->join_url }}" target="_blank" rel="noopener">Join Zoom meeting</a>
                    <button type="button" class="tm__sec" data-copy="{{ $meeting->join_url }}">Copy link</button>
                </div>
            @elseif($isZoom)
                <div class="tm__cta tm__cta--wait">
                    <div class="tm__msg"><b>Confirmed. The Zoom link is coming</b>
                        {{ $manager ? 'Add the link below. The requester is notified and it is posted in this ticket.' : 'IT will add the link here before the meeting and you will be notified.' }}</div>
                </div>
            @else
                <div class="tm__cta">
                    <div class="tm__msg"><b>Confirmed: {{ $meeting->platformLabel() }}</b>
                        {{ $whereSub ? $whereSub.'. ' : '' }}Just turn up at the time above.
                        @if($isClient && $hasLink)<span class="tm__link">Client's link: {{ $meeting->join_url }}</span>@endif</div>
                    @if($isClient && $hasLink)
                        <a class="tm__sec" href="{{ $meeting->join_url }}" target="_blank" rel="noopener">Open client's link</a>
                    @endif
                </div>
            @endif
        @elseif($display === 'declined')
            <div class="tm__cta tm__cta--off"><div class="tm__msg"><b>This meeting could not be scheduled</b> You are welcome to book another time.</div>
                <a class="tm__sec" href="{{ route('meetings.index', ['book' => 1]) }}">Book another time</a></div>
        @elseif($display === 'cancelled')
            <div class="tm__cta tm__cta--off"><div class="tm__msg"><b>This meeting was cancelled</b></div>
                <a class="tm__sec" href="{{ route('meetings.index', ['book' => 1]) }}">Book another time</a></div>
        @else
            <div class="tm__cta tm__cta--off"><div class="tm__msg"><b>This meeting is over</b></div></div>
        @endif

        @if(filled($meeting->notes))
            <div class="tm__note"><b>Notes from the requester:</b> {{ $meeting->notes }}</div>
        @endif
        @if($meeting->decision_note)
            <div class="tm__note"><b>Note from IT:</b> {{ $meeting->decision_note }}</div>
        @endif

        {{-- IT / admin: add or change the Zoom link right here, without leaving the ticket --}}
        @if($manager && $isZoom && $meeting->status === 'confirmed' && $upcoming)
            <form method="POST" action="{{ route('meetings.decide', $meeting) }}" class="tm__form">
                @csrf @method('PATCH')
                <input type="hidden" name="action" value="link">
                <label for="tm-link">{{ $hasLink ? 'Change the Zoom link' : 'Add the Zoom link' }}</label>
                <input id="tm-link" type="url" name="join_url" value="{{ old('join_url', $meeting->join_url) }}" placeholder="https://zoom.us/j/…" maxlength="500" required>
                <button type="submit" class="tm__join" style="padding:.5rem 1rem">Save and notify</button>
                @error('join_url')<p class="tm__err">{{ $message }}</p>@enderror
            </form>
        @endif

        {{-- What anyone involved can do --}}
        @if($upcoming || $meeting->status === 'confirmed')
            <div class="tm__actions">
                @if($meeting->status === 'confirmed' && $upcoming)
                    <a class="tm__sec" href="{{ route('meetings.ics', $meeting) }}">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18"/></svg>
                        Add to calendar</a>
                @endif
                @if($upcoming)
                    <a class="tm__sec" href="{{ route('meetings.index') }}">Reschedule or cancel on the calendar</a>
                @endif
            </div>
        @endif
    </div>
</section>

<script>
    (function () {
        document.querySelectorAll('.tm [data-copy]').forEach(function (b) {
            b.addEventListener('click', function () {
                var done = function () { var t = b.textContent; b.textContent = 'Copied'; setTimeout(function () { b.textContent = t; }, 1600); };
                if (navigator.clipboard) { navigator.clipboard.writeText(b.dataset.copy).then(done); }
                else { var i = document.createElement('input'); i.value = b.dataset.copy; document.body.appendChild(i); i.select(); document.execCommand('copy'); i.remove(); done(); }
            });
        });
    })();
</script>
