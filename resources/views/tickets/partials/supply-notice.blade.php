{{-- Under the description: when the text reads like "I need a new mouse / toner / cable", point to Supplies.
     Information only; it never blocks the ticket (a broken keyboard is still a real ticket). --}}
<div id="supply-notice" class="tq__note" role="note" hidden>
    <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" style="flex:none;margin-top:.1rem"><path stroke-linecap="round" stroke-linejoin="round" d="M21 7.5l-9-5.25L3 7.5m18 0l-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9"/></svg>
    <div style="min-width:0">
        <b>Asking for an item?</b>
        <p>Use <a href="{{ route('supplies.index') }}">Supplies</a> instead. Choose the item and press Request, and it becomes a ticket for IT automatically. If something is broken and needs fixing, keep going with this ticket.</p>
    </div>
</div>
<style>
    .tq__note { display:flex; gap:.7rem; margin-top:.9rem; padding:.8rem 1rem; border:1px solid #d9eadf; border-radius:.8rem; background:#f6fbf8; color:#14532d; font-size:.82rem; line-height:1.5; }
    .tq__note[hidden] { display:none; }
    .tq__note b { display:block; font-weight:700; color:#111827; }
    .tq__note p { margin:.1rem 0 0; color:#4b5563; }
    .tq__note a { color:#15803d; font-weight:600; text-decoration:underline; text-underline-offset:2px; }
    html.dark .tq__note { background:#172620; border-color:#2a4a3a; color:#8cf0bd; }
    html.dark .tq__note b { color:#f6f8fb; }
    html.dark .tq__note p { color:#bfc9d4; }
    html.dark .tq__note a { color:#6ee0a6; }
</style>
<script>
    (function () {
        var box = document.getElementById('supply-notice');
        var desc = document.getElementById('description');
        if (!box || !desc) return;
        var item = /\b(toner|ink|cartridges?|mouse|keyboard|headsets?|headphones?|earphones?|webcam|hdmi|usb|flash ?drive|charger|adapter|cables?|batter(y|ies)|paper|supplies|supply|extension cord|power strip)\b/i;
        var ask = /\b(need|needs|needed|request(ing)?|new|replacement|replace|out of|ran out|run out|running low|low on|order|spare|extra|can i (have|get)|please (provide|give|issue))\b/i;
        function refresh() { box.hidden = !(item.test(desc.value) && ask.test(desc.value)); }
        desc.addEventListener('input', refresh);
        refresh();
    })();
</script>
