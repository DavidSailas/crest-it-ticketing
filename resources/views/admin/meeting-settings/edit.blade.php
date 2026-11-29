<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Meeting hours</h2>
    </x-slot>

    <link rel="stylesheet" href="{{ asset('css/meetings.css') }}?v={{ @filemtime(public_path('css/meetings.css')) }}">

    @php
        $checked = collect(old('days', $v['days']))->map(fn ($d) => (int) $d)->all();
    @endphp

    <div class="mt-scope">
    <div class="py-8 max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6"
         x-data="{
            days: @js($checked),
            rs: @js(old('regular_start', $v['regular_start'])), re: @js(old('regular_end', $v['regular_end'])),
            ds: @js(old('day_start', $v['day_start'])), de: @js(old('day_end', $v['day_end'])),
            bs: @js(old('break_start', $v['break_start'])), be: @js(old('break_end', $v['break_end'])),
            clock(t) { if (!t) return ''; var p = t.split(':'), h = +p[0]; return (h % 12 || 12) + ':' + p[1] + (h >= 12 ? ' PM' : ' AM'); },
            names: ['', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
            get dayList() { var self = this; return this.days.slice().sort(function (a, b) { return a - b; }).map(function (d) { return self.names[d]; }).join(', ') || 'no days'; },
            get hasOT() { return this.ds < this.rs || this.de > this.re; }
         }">

        @if(session('status'))
            <div class="mt-flash mt-flash--ok">{{ session('status') }}</div>
        @endif
        @if($errors->any())
            <div class="mt-flash mt-flash--err">{{ $errors->first() }}</div>
        @endif

        <p class="text-sm text-gray-500">These rules decide which days and times staff can pick on the Meetings calendar. Changes apply straight away. To add or edit Zoom and rooms, use <a class="mt-link" href="{{ route('admin.meeting-spaces.index') }}">Meeting spaces</a>.</p>

        <form method="POST" action="{{ route('admin.meeting-settings.update') }}" class="space-y-6">
            @csrf
            @method('PUT')

            {{-- Working days --}}
            <div class="mt-card">
                <div class="mt-card__head"><h3>Working days</h3></div>
                <div class="mt-card__body">
                    <div class="mt-choice">
                        @foreach($days as $n => $label)
                            <label class="mt-space" :class="days.includes({{ $n }}) && 'is-on'" style="cursor:pointer">
                                <input type="checkbox" name="days[]" value="{{ $n }}" class="sr-only" x-model.number="days">
                                <span>{{ $label }}</span>
                            </label>
                        @endforeach
                    </div>
                    <p class="mt-hint">Days that are not ticked cannot be booked.</p>
                </div>
            </div>

            {{-- Hours --}}
            <div class="mt-card">
                <div class="mt-card__head"><h3>Hours</h3></div>
                <div class="mt-card__body">
                    <div class="mt-sp-grid">
                        <div class="mt-field">
                            <label class="mt-label" for="rs">Office hours start</label>
                            <input id="rs" class="mt-input" type="time" name="regular_start" x-model="rs" required>
                        </div>
                        <div class="mt-field">
                            <label class="mt-label" for="re">Office hours end</label>
                            <input id="re" class="mt-input" type="time" name="regular_end" x-model="re" required>
                        </div>
                        <div class="mt-field">
                            <label class="mt-label" for="ds">Earliest bookable time</label>
                            <input id="ds" class="mt-input" type="time" name="day_start" x-model="ds" required>
                        </div>
                        <div class="mt-field">
                            <label class="mt-label" for="de">Latest bookable end</label>
                            <input id="de" class="mt-input" type="time" name="day_end" x-model="de" required>
                        </div>
                    </div>
                    <p class="mt-hint">Anything outside the office hours but inside the bookable hours is booked as <b>overtime (OT)</b>. Make the bookable hours the same as the office hours to switch overtime off.</p>

                    <div class="mt-sp-grid" style="margin-top:14px">
                        <div class="mt-field">
                            <label class="mt-label" for="bs">Break starts <span style="font-weight:400;color:var(--mt-muted)">(optional)</span></label>
                            <input id="bs" class="mt-input" type="time" name="break_start" x-model="bs">
                        </div>
                        <div class="mt-field">
                            <label class="mt-label" for="be">Break ends <span style="font-weight:400;color:var(--mt-muted)">(optional)</span></label>
                            <input id="be" class="mt-input" type="time" name="break_end" x-model="be">
                        </div>
                    </div>
                    <p class="mt-hint">Nothing can be booked across the break. Clear both boxes if there is no break.</p>
                </div>
            </div>

            {{-- Meeting rules --}}
            <div class="mt-card">
                <div class="mt-card__head"><h3>Meeting rules</h3></div>
                <div class="mt-card__body">
                    <div class="mt-sp-grid">
                        <div class="mt-field">
                            <label class="mt-label" for="st">Start and end times snap to</label>
                            <select id="st" class="mt-select" name="slot_minutes">
                                @foreach([15, 30, 60] as $m)
                                    <option value="{{ $m }}" @selected((int) old('slot_minutes', $v['slot_minutes']) === $m)>{{ $m === 60 ? 'Every hour' : 'Every '.$m.' minutes' }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mt-field">
                            <label class="mt-label" for="mn">Shortest meeting (minutes)</label>
                            <input id="mn" class="mt-input" type="number" min="15" max="480" step="15" name="min_minutes" value="{{ old('min_minutes', $v['min_minutes']) }}" required>
                        </div>
                        <div class="mt-field">
                            <label class="mt-label" for="mx">Longest meeting (minutes)</label>
                            <input id="mx" class="mt-input" type="number" min="15" max="480" step="15" name="max_minutes" value="{{ old('max_minutes', $v['max_minutes']) }}" required>
                            <p class="mt-hint">A space can set a lower limit of its own.</p>
                        </div>
                        <div class="mt-field">
                            <label class="mt-label" for="nt">Notice needed (minutes)</label>
                            <input id="nt" class="mt-input" type="number" min="0" max="2880" step="5" name="min_notice_minutes" value="{{ old('min_notice_minutes', $v['min_notice_minutes']) }}" required>
                            <p class="mt-hint">0 lets people book a time that is just starting. Today, earlier times are always closed.</p>
                        </div>
                        <div class="mt-field">
                            <label class="mt-label" for="ma">Book up to (days ahead)</label>
                            <input id="ma" class="mt-input" type="number" min="1" max="365" name="max_advance_days" value="{{ old('max_advance_days', $v['max_advance_days']) }}" required>
                        </div>
                    </div>
                </div>
            </div>

            <div class="mt-picked" style="display:block">
                <b>How staff will see it:</b>
                <span x-text="'Bookable ' + dayList + ', ' + clock(ds) + ' – ' + clock(de) + '. Office hours ' + clock(rs) + ' – ' + clock(re) + (hasOT ? ', the rest is overtime.' : '.')"></span>
            </div>

            <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
                <button type="submit" class="mt-btn mt-btn--primary">Save meeting hours</button>
                @if($customised)
                    <button type="submit" form="mt-reset" class="mt-btn mt-btn--danger" onclick="return confirm('Go back to the standard meeting hours?')">Reset to standard</button>
                @endif
            </div>
        </form>

        @if($customised)
            <form id="mt-reset" method="POST" action="{{ route('admin.meeting-settings.reset') }}">@csrf @method('DELETE')</form>
        @endif
    </div>
    </div>
</x-app-layout>
