{{-- Shown above the ticket form: meetings and supplies are NOT requested with a ticket. Their own pages
     create the ticket automatically, so staff get a calendar / stock check and IT gets everything it needs.
     Self-contained CSS (no Tailwind rebuild needed). --}}
<style>
    .tq { display:grid; gap:.9rem; grid-template-columns:minmax(0,1fr); margin-bottom:1.5rem; }
    @media (min-width:700px) { .tq { grid-template-columns:repeat(2,minmax(0,1fr)); } }
    .tq__head { grid-column:1 / -1; display:flex; align-items:center; gap:.5rem; font-size:.78rem; font-weight:700; letter-spacing:.06em; text-transform:uppercase; color:#14532d; }
    .tq__head span { font-weight:500; letter-spacing:0; text-transform:none; color:#6b7280; }
    .tq__card { display:flex; align-items:flex-start; gap:.9rem; padding:1rem 1.1rem; border:1px solid #d9eadf; border-radius:.9rem; background:#f6fbf8; text-decoration:none; color:inherit; transition:border-color .15s, box-shadow .15s, transform .15s; }
    .tq__card:hover { border-color:#1a6b3c; box-shadow:0 6px 18px -10px rgba(20,83,45,.45); transform:translateY(-1px); }
    .tq__ico { flex:none; display:flex; align-items:center; justify-content:center; width:2.6rem; height:2.6rem; border-radius:.75rem; background:#e1f1e8; color:#14532d; }
    .tq__t { display:flex; align-items:center; gap:.4rem; font-size:.95rem; font-weight:700; color:#111827; }
    .tq__t svg { color:#1a6b3c; transition:transform .15s; }
    .tq__card:hover .tq__t svg { transform:translateX(3px); }
    .tq__p { margin:.25rem 0 0; font-size:.82rem; line-height:1.45; color:#4b5563; }
    .tq__tag { display:inline-block; margin-top:.5rem; padding:.1rem .55rem; border-radius:999px; background:#e1f1e8; color:#14532d; font-size:.7rem; font-weight:600; }

    html.dark .tq__head { color:#8cf0bd; }
    html.dark .tq__head span { color:#a7b3c1; }
    html.dark .tq__card { background:#172620; border-color:#2a4a3a; }
    html.dark .tq__card:hover { border-color:#3fbf7a; box-shadow:0 8px 22px -12px rgba(0,0,0,.8); }
    html.dark .tq__ico { background:rgb(52 199 130 / .16); color:#8cf0bd; }
    html.dark .tq__t { color:#f6f8fb; }
    html.dark .tq__t svg { color:#6ee0a6; }
    html.dark .tq__p { color:#bfc9d4; }
    html.dark .tq__tag { background:rgb(52 199 130 / .16); color:#8cf0bd; }
</style>

<div class="tq" aria-label="Meetings and supplies">
    <div class="tq__head">
        Not a problem to fix?
        <span>Use these instead. They create the ticket for you, so you don't need to fill in this form.</span>
    </div>

    <a class="tq__card" href="{{ route('meetings.index', ['book' => 1]) }}">
        <span class="tq__ico">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5"/></svg>
        </span>
        <span style="min-width:0">
            <span class="tq__t">Want a meeting or Zoom?
                <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
            </span>
            <p class="tq__p">Book it on the Meetings calendar. Pick a day, a start and end time, and Zoom or a room. It reaches IT as a ticket automatically.</p>
            <span class="tq__tag">Book a meeting</span>
        </span>
    </a>

    <a class="tq__card" href="{{ route('supplies.index') }}">
        <span class="tq__ico">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M21 7.5l-9-5.25L3 7.5m18 0l-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9"/></svg>
        </span>
        <span style="min-width:0">
            <span class="tq__t">Need supplies?
                <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
            </span>
            <p class="tq__p">Open Supplies, choose the item and press Request. It becomes a ticket for IT automatically (your department head may need to approve it first), and the stock is released when IT resolves it.</p>
            <span class="tq__tag">Request supplies</span>
        </span>
    </a>
</div>
