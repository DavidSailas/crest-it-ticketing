{{-- Shown under the description on the ticket form when the text reads like "set up a Zoom meeting".
     Tickets are for fixing problems; meetings are booked on the calendar. --}}
<link rel="stylesheet" href="{{ asset('css/meetings.css') }}?v={{ @filemtime(public_path('css/meetings.css')) }}">

<div id="meeting-notice" class="mt-notice" role="alert" hidden>
    <div class="mt-notice__icon">
        <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#92400e" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5"/></svg>
    </div>
    <div style="flex:1;min-width:0">
        <h4>Looking to set up a Zoom meeting?</h4>
        <p>Tickets are for fixing IT problems. To arrange a meeting, book Zoom or a room on the calendar. You can see which times are free, and your booking still reaches IT as a ticket to accept.</p>
        <div class="mt-notice__row">
            <a class="mt-notice__cta" href="{{ route('meetings.index', ['book' => 1]) }}">
                Book a meeting
                <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
            </a>
        </div>
        <label class="mt-notice__check">
            <input type="checkbox" name="confirm_not_meeting" value="1">
            <span>This is a real problem with Zoom itself (it won't open, I can't sign in, no audio…). Submit it as a ticket anyway.</span>
        </label>
    </div>
</div>

<script>
    (function () {
        var box = document.getElementById('meeting-notice');
        var desc = document.getElementById('description');
        var cat = document.getElementById('category');
        if (!box || !desc) return;

        var platform = new RegExp(@json(\App\Models\Meeting::PLATFORM_PATTERN), 'i');
        var intent = new RegExp(@json(\App\Models\Meeting::INTENT_PATTERN), 'i');
        var check = box.querySelector('input[type=checkbox]');
        var form = desc.form;

        function looksLikeMeeting() {
            var text = (cat ? cat.value : '') + ' ' + desc.value;
            return platform.test(text) && intent.test(text);
        }
        function refresh() {
            var hit = looksLikeMeeting();
            box.hidden = !hit;
            if (!hit && check) check.checked = false;
        }

        desc.addEventListener('input', refresh);
        if (cat) cat.addEventListener('change', refresh);
        refresh();

        // Pause the submit once so the notice is read; ticking the box (or removing the Zoom wording) lets it through.
        if (form) {
            form.addEventListener('submit', function (e) {
                if (looksLikeMeeting() && !(check && check.checked)) {
                    e.preventDefault();
                    box.hidden = false;
                    box.classList.remove('is-shake'); void box.offsetWidth; box.classList.add('is-shake');
                    box.scrollIntoView({ block: 'center', behavior: 'smooth' });
                }
            });
        }

        @if(session('meeting_notice'))
            box.scrollIntoView({ block: 'center' });
        @endif
    })();
</script>
