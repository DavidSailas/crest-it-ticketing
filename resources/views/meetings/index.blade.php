<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap gap-3 justify-between items-center">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Meetings</h2>
        </div>
    </x-slot>

    <link rel="stylesheet" href="{{ asset('css/meetings.css') }}?v={{ @filemtime(public_path('css/meetings.css')) }}">
    <script src="{{ asset('js/meetings.js') }}?v={{ @filemtime(public_path('js/meetings.js')) }}"></script>

    <div class="mt-scope" x-data="meetingsPage(@js($config), @js(old()))" x-init="init()" @keydown.escape.window="if (panel === 'book') closePanel()" x-cloak>
        <div class="mt-wrap">

            <div class="mt-top">
                <p x-text="cfg.manager ? 'The team schedule. Every booking is also a ticket: accept the ticket or confirm it here, then add the Zoom link.' : 'Book a meeting room, with Zoom or the client\'s link if people join online. Your request goes to IT as a ticket, and times that are already taken are crossed out.'"></p>
                <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                    <div class="mt-seg" x-show="cfg.manager" aria-label="Which meetings to show">
                        <button type="button" :class="scope==='all' && 'is-on'" @click="scope='all'">Whole team</button>
                        <button type="button" :class="scope==='mine' && 'is-on'" @click="scope='mine'">Only mine</button>
                    </div>
                    <button type="button" class="mt-btn mt-btn--primary" @click="openBook()">
                        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
                        Book a meeting
                    </button>
                </div>
            </div>

            @if(session('status'))
                <div class="mt-flash mt-flash--ok">{{ session('status') }}</div>
            @endif
            @if(session('error'))
                <div class="mt-flash mt-flash--err">{{ session('error') }}</div>
            @endif
            @if($errors->any() && ! old('subject'))
                <div class="mt-flash mt-flash--err">{{ $errors->first() }}</div>
            @endif

            <div class="mt-grid">

                {{-- ───────── Left: month picker + spaces ───────── --}}
                <div class="mt-side">
                    <div class="mt-card mt-mini">
                        <div class="mt-mini__head">
                            <div class="mt-cal__title">
                                <h3 x-text="monthLabel"></h3>
                                <p class="mt-cal__sub" x-text="monthSummary"></p>
                            </div>
                            <div class="mt-nav mt-navgroup">
                                <button type="button" class="mt-iconbtn" :disabled="!canPrev" @click="shift(-1)" aria-label="Previous month">
                                    <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                                </button>
                                <button type="button" class="mt-navgroup__today" @click="goToday()">Today</button>
                                <button type="button" class="mt-iconbtn" :disabled="!canNext" @click="shift(1)" aria-label="Next month">
                                    <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                                </button>
                            </div>
                        </div>

                        <div class="mt-mini__grid">
                            <template x-for="d in ['Mon','Tue','Wed','Thu','Fri','Sat','Sun']" :key="d">
                                <div class="mt-mdow" x-text="d"></div>
                            </template>
                            <template x-for="cell in miniGrid" :key="cell.date">
                                <button type="button" class="mt-mday"
                                        :class="{ 'is-out': !cell.inMonth, 'is-today': cell.isToday, 'is-selected': cell.date === selected, 'is-off': !cell.bookable, 'is-past': cell.isPast, 'is-closed': cell.closed }"
                                        @click="selectDay(cell)"
                                        :aria-label="longDate(cell.date) + (cell.events.length ? ', ' + cell.events.length + (cell.events.length === 1 ? ' meeting' : ' meetings') : '')"
                                        :aria-pressed="cell.date === selected"
                                        :aria-current="cell.isToday ? 'date' : false">
                                    <span class="mt-mday__n" x-text="cell.day"></span>
                                    <span class="mt-mday__dots">
                                        <template x-for="e in cell.events.slice(0,3)" :key="e.id"><i class="mt-dot" :class="'mt-dot--' + (e.anon ? 'completed' : e.status)"></i></template>
                                    </span>
                                </button>
                            </template>
                        </div>

                        <div class="mt-legend">
                            <div class="mt-legend__keys" aria-label="Meeting status colours">
                                <span><i class="mt-dot mt-dot--pending"></i> Awaiting</span>
                                <span><i class="mt-dot mt-dot--confirmed"></i> Confirmed</span>
                                <span><i class="mt-dot mt-dot--completed"></i> Completed</span>
                            </div>
                            <div class="mt-legend__hours">
                                <span class="mt-pill">
                                    <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" stroke-linejoin="round" d="M12 7v5l3 2"/></svg>
                                    <span x-text="clock(cfg.regularStart) + ' – ' + clock(cfg.regularEnd) + ', ' + daysLabel"></span>
                                </span>
                                <span class="mt-pill" x-show="hasOvertime">Overtime bookable</span>
                                <span class="mt-pill" x-show="closedLabel" x-text="closedLabel.charAt(0).toUpperCase() + closedLabel.slice(1)"></span>
                            </div>
                        </div>
                    </div>

                    <div class="mt-card" x-show="cfg.spaces.length">
                        <div class="mt-card__head"><h3>Spaces</h3></div>
                        <div class="mt-spacelist" role="group" aria-label="Filter by space">
                            <button type="button" class="mt-spacerow" :class="spaceFilter === 'all' && 'is-on'" :aria-pressed="spaceFilter === 'all'" @click="spaceFilter = 'all'">
                                <i class="mt-swatch mt-swatch--all"></i><span x-text="cfg.manager ? 'All spaces' : 'My meetings'"></span>
                            </button>
                            <template x-for="s in cfg.spaces" :key="s.id">
                                <button type="button" class="mt-spacerow" :class="spaceFilter === s.id && 'is-on'" :aria-pressed="spaceFilter === s.id" @click="spaceFilter = s.id">
                                    <i class="mt-swatch" :style="'background:' + s.color"></i>
                                    <span x-text="s.full_name"></span>
                                    <small x-text="s.virtual ? 'Online' : (s.branch_name || 'Room')"></small>
                                </button>
                            </template>
                        </div>
                        <p class="mt-hint" style="padding:0 16px 12px;margin:0" x-show="!cfg.manager && spaceFilter !== 'all'">Other people's meetings appear only as “Booked”.</p>
                    </div>
                </div>

                {{-- ───────── Right: the day's schedule, or the booking form ───────── --}}
                <div class="mt-stack">

                    {{-- Schedule of the picked day: one row per space, time runs left to right --}}
                    <div class="mt-card" id="mt-agenda" x-show="panel === 'agenda'">
                        <div class="mt-card__head">
                            <div class="mt-cal__title">
                                <h3 x-text="longDate(selected)"></h3>
                                <p class="mt-cal__sub" x-text="daySummary"></p>
                            </div>
                            <button type="button" class="mt-btn mt-btn--primary mt-btn--sm" x-show="isBookable(selected)" @click="openBook()">
                                <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
                                Book this day
                            </button>
                        </div>

                        <template x-if="!timeline.show">
                            <div class="mt-card__body">
                                <div class="mt-empty">
                                    <span x-text="selected < cfg.today ? 'This day has passed.' : 'Meetings can only be booked on working days within the next ' + cfg.maxDays + ' days.'"></span>
                                </div>
                            </div>
                        </template>

                        <template x-if="timeline.show">
                            <div>
                                <div class="mt-tl" role="group" aria-label="Schedule by space">
                                    <div class="mt-tl__inner">
                                        <div class="mt-tl__axis">
                                            <div></div>
                                            <div class="mt-tl__ticks">
                                                <template x-for="(h, i) in timeline.hours" :key="h.left">
                                                    <span class="mt-tl__tick" :class="i === 0 ? 'is-first' : (i === timeline.hours.length - 1 ? 'is-last' : '')" :style="'left:' + h.left + '%'" x-text="h.label"></span>
                                                </template>
                                            </div>
                                        </div>
                                        <template x-for="r in timeline.rows" :key="r.space.id">
                                            <div class="mt-tl__row">
                                                <button type="button" class="mt-tl__label" :disabled="!isBookable(selected)" @click="bookRow(r.space)" :title="isBookable(selected) ? 'Book ' + r.space.full_name : ''">
                                                    <i class="mt-swatch" :style="'background:' + r.space.color"></i>
                                                    <span><b x-text="r.space.full_name"></b><small x-text="r.space.virtual ? (r.space.concurrent > 1 ? r.space.concurrent + ' accounts' : 'One meeting at a time') : (r.space.capacity ? 'Seats ' + r.space.capacity : 'Room')"></small></span>
                                                </button>
                                                <div class="mt-tl__track" :class="isBookable(selected) && 'is-free'" :style="'height:' + (r.lanes * 60 + 10) + 'px'" @click="bookRow(r.space)">
                                                    <template x-for="o in timeline.ot" :key="o.left"><i class="mt-tl__ot" :style="'left:' + o.left + '%;width:' + o.width + '%'"></i></template>
                                                    <template x-for="g in timeline.lines" :key="g"><i class="mt-tl__line" :style="'left:' + g + '%'"></i></template>
                                                    <template x-for="b in r.items" :key="b.e.id + (b.mirror ? '-zoom' : '')">
                                                        <div class="mt-bar" :class="['mt-bar--' + (b.e.anon ? 'booked' : b.e.status), b.mirror && 'mt-bar--mirror']"
                                                             :style="'left:' + b.left + '%;width:' + b.width + '%;top:' + (5 + b.lane * 60) + 'px;--sc:' + (b.mirror ? r.space.color : b.e.space_color)"
                                                             :title="barTitle(b)" @click.stop>
                                                            <span class="mt-bar__t">
                                                                <svg class="mt-cam" x-show="b.mirror || b.e.uses_zoom" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="6" width="13" height="12" rx="2"/><path d="M15 10l7-4v12l-7-4z"/></svg>
                                                                <b x-text="barTime(b.e)"></b>
                                                            </span>
                                                            <span class="mt-bar__s" x-text="barText(b)"></span>
                                                        </div>
                                                    </template>
                                                </div>
                                            </div>
                                        </template>
                                    </div>
                                </div>
                                <div class="mt-tl__legend">
                                    <span x-show="isBookable(selected)">Click a space to book it for this day.</span>
                                    <span><svg class="mt-cam" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="6" width="13" height="12" rx="2"/><path d="M15 10l7-4v12l-7-4z"/></svg> Zoom is added to this meeting</span>
                                    <span><i class="mt-key__dash"></i> Zoom is busy because of the room shown</span>
                                    <span x-show="timeline.ot.length"><i class="mt-key__ot"></i> Overtime hours</span>
                                </div>
                            </div>
                        </template>

                        <template x-for="m in dayEvents" :key="m.id">
                            <div class="mt-item">
                                <div class="mt-item__main">
                                    <p class="mt-item__title" x-text="m.subject"></p>
                                    <div class="mt-item__meta">
                                        <span x-text="m.time_label"></span>
                                        <span x-text="m.platform_label"></span>
                                        <span x-show="cfg.manager" x-text="'With ' + m.requester"></span>
                                    </div>
                                </div>
                                <span class="mt-badge" :class="'mt-badge--' + m.status" x-text="m.status_label"></span>
                            </div>
                        </template>
                    </div>

                    {{-- Booking / rescheduling --}}
                    <div class="mt-card mt-sheet" id="mt-book" x-show="panel === 'book'">
                        <div class="mt-card__head">
                            <h3 x-text="mode === 'reschedule' ? 'Move this meeting' : 'Book a meeting'"></h3>
                            <button type="button" class="mt-iconbtn mt-sheet__close" @click="closePanel()" aria-label="Close">
                                <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>
                            </button>
                        </div>
                        <form method="POST" :action="mode === 'reschedule' ? url('reschedule', target.id) : cfg.urls.store" class="mt-card__body mt-sheet__body" x-ref="sheetForm">
                            @csrf
                            <template x-if="mode === 'reschedule'"><input type="hidden" name="_method" value="PATCH"></template>
                            <input type="hidden" name="date" :value="selected">
                            <input type="hidden" name="time" :value="form.time">
                            <input type="hidden" name="end" :value="form.end">

                            @if($errors->any() && old('subject'))
                                <div class="mt-flash mt-flash--err">{{ $errors->first() }}</div>
                            @endif

                            <template x-if="mode === 'new'">
                                <div>
                                    <div class="mt-field">
                                        <label class="mt-label" for="mt-subject">What is the meeting about?</label>
                                        <input id="mt-subject" class="mt-input" type="text" name="subject" maxlength="120" x-model="form.subject" placeholder="e.g. Zoom set-up for the sales team" required>
                                    </div>
                                    <div class="mt-field">
                                        <label class="mt-label" for="mt-attendees">How many people will attend? <span style="font-weight:400;color:var(--mt-muted)">(optional)</span></label>
                                        <input id="mt-attendees" class="mt-input" type="number" min="1" max="500" inputmode="numeric" name="attendees" x-model="form.attendees" placeholder="e.g. 8" style="max-width:160px">
                                        <p class="mt-hint">Tell us the headcount and we will show which rooms fit everyone.</p>
                                        @error('attendees') <p class="mt-err">{{ $message }}</p> @enderror
                                    </div>
                                    <div class="mt-field">
                                        <span class="mt-label">Where will you meet?</span>
                                        <input type="hidden" name="space_id" :value="form.space">
                                        <input type="hidden" name="online" :value="form.online">
                                        <p class="mt-hint" style="margin:0 0 10px">Every meeting is held in a room. Zoom or an online link is optional and comes next.</p>

                                        <div class="mt-field" style="margin-bottom:12px" x-show="cfg.branches.length > 1">
                                            <label class="mt-label" for="mt-branch">Branch</label>
                                            <select id="mt-branch" class="mt-select" style="max-width:260px" :value="form.branch" @change="switchBranch($event.target.value)">
                                                <template x-for="b in cfg.branches" :key="b.code">
                                                    <option :value="b.code" :selected="b.code === form.branch" x-text="b.name"></option>
                                                </template>
                                            </select>
                                        </div>
                                        <p class="mt-hint" style="margin:0 0 10px" x-show="cfg.branches.length === 1"><span x-text="cfg.manager ? 'Branch:' : 'Rooms in your branch:'"></span> <b x-text="branchName"></b></p>
                                        <p class="mt-err" x-show="!visibleSpaces.length" x-text="cfg.manager
                                            ? 'This branch has no meeting rooms yet. Add them under Admin → Meeting spaces.'
                                            : ('There is no meeting room set up for your branch' + (cfg.myBranchName ? ' (' + cfg.myBranchName + ')' : '') + ' yet. Please ask IT or an administrator to add one.')"></p>

                                        <div class="mt-spaces" role="radiogroup" aria-label="Where will you meet?">
                                            <template x-for="s in visibleSpaces" :key="s.id">
                                                <button type="button" class="mt-spacecard" role="radio" :aria-checked="form.space === s.id"
                                                        :class="{ 'is-on': form.space === s.id, 'is-small': tooSmall(s) }"
                                                        :style="'--sc:' + s.color" @click="switchSpace(s.id)">
                                                    <span class="mt-spacecard__tick" x-show="form.space === s.id">
                                                        <svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                                    </span>
                                                    <span class="mt-spacecard__icon">
                                                        <svg x-show="s.virtual" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 10.5l4.72-4.72a.75.75 0 011.28.53v11.38a.75.75 0 01-1.28.53l-4.72-4.72M4.5 18.75h9a2.25 2.25 0 002.25-2.25v-9A2.25 2.25 0 0013.5 5.25h-9A2.25 2.25 0 002.25 7.5v9a2.25 2.25 0 002.25 2.25z"/></svg>
                                                        <svg x-show="!s.virtual" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 21h16.5M4.5 3h15M5.25 3v18m13.5-18v18M9 6.75h1.5m-1.5 3h1.5m-1.5 3h1.5m3-6H15m-1.5 3H15m-1.5 3H15M9 21v-3.375c0-.621.504-1.125 1.125-1.125h3.75c.621 0 1.125.504 1.125 1.125V21"/></svg>
                                                    </span>
                                                    <span class="mt-spacecard__name" x-text="s.name"></span>
                                                    <span class="mt-spacecard__kind" x-text="s.location || 'Meeting room'"></span>
                                                    <span class="mt-spacecard__cap" :class="tooSmall(s) && 'is-bad'">
                                                        <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z"/></svg>
                                                        <span x-text="tooSmall(s) ? ('Too small for ' + people + ' people') : (s.capacity ? 'Fits up to ' + s.capacity + ' people' : 'Any group size')"></span>
                                                    </span>
                                                </button>
                                            </template>
                                        </div>
                                        <div class="mt-online" x-show="visibleSpaces.length" x-cloak>
                                            <span class="mt-label" style="margin-top:14px;display:block">Online part <span style="font-weight:400;color:var(--mt-muted)">(optional)</span></span>
                                            <div class="mt-online__opts" role="radiogroup" aria-label="Online part">
                                                <button type="button" class="mt-onopt" role="radio" :aria-checked="form.online === 'none'" :class="form.online === 'none' && 'is-on'" @click="setOnline('none')">
                                                    <b>No online part</b>
                                                    <small>Everyone meets in the room.</small>
                                                </button>
                                                <button type="button" class="mt-onopt" role="radio" :aria-checked="form.online === 'zoom'" :class="form.online === 'zoom' && 'is-on'" :disabled="!cfg.hasZoom" @click="setOnline('zoom')">
                                                    <b>Our Zoom</b>
                                                    <small>We host it and IT adds the link. Uses one of our Zoom accounts.</small>
                                                </button>
                                                <button type="button" class="mt-onopt" role="radio" :aria-checked="form.online === 'client'" :class="form.online === 'client' && 'is-on'" @click="setOnline('client')">
                                                    <b>Client's link</b>
                                                    <small>We join the client's Zoom, Google Meet or Teams from the room.</small>
                                                </button>
                                            </div>
                                            <div class="mt-field" style="margin-top:10px" x-show="form.online === 'client'" x-cloak>
                                                <label class="mt-label" for="mt-client-link">The client's meeting link <span style="font-weight:400;color:var(--mt-muted)">(optional, you can add it later)</span></label>
                                                <input id="mt-client-link" class="mt-input" type="url" name="client_link" x-model="form.clientLink" placeholder="https://meet.google.com/… or https://zoom.us/j/…" maxlength="500">
                                                @error('client_link') <p class="mt-err">{{ $message }}</p> @enderror
                                            </div>
                                            <p class="mt-hint" x-show="form.online === 'zoom'">The times below need the room <b>and</b> a free Zoom account.</p>
                                            @error('online') <p class="mt-err">{{ $message }}</p> @enderror
                                        </div>
                                        <p class="mt-hint" x-show="currentSpace && currentSpace.description" x-text="currentSpace && currentSpace.description"></p>
                                        <p class="mt-err" x-show="currentSpace && tooSmall(currentSpace)" x-text="'The ' + (currentSpace ? currentSpace.name : '') + ' fits up to ' + (currentSpace ? currentSpace.capacity : '') + ' people. Pick a bigger space, or lower the number of people.'"></p>
                                        <p class="mt-err" x-show="!cfg.spaces.length">No spaces are set up yet. Please ask an administrator to add Zoom or a room.</p>
                                        @error('space_id') <p class="mt-err">{{ $message }}</p> @enderror
                                    </div>
                                </div>
                            </template>
                            <template x-if="mode === 'reschedule'">
                                <div class="mt-picked">
                                    <span x-text="target.subject"></span>
                                </div>
                            </template>

                            <p class="mt-hint" style="margin:0 0 12px" x-show="currentSpace && (currentSpace.longest || currentSpace.buffer_minutes)"
                               x-text="[currentSpace.longest ? (currentSpace.name + ' can be booked for up to ' + durLabel(currentSpace.longest) + ' at a time.') : '', currentSpace.buffer_minutes ? ('A ' + currentSpace.buffer_minutes + '-minute gap is kept after each meeting.') : ''].join(' ').trim()"></p>

                            <div class="mt-field">
                                <span class="mt-label">1. Pick a day<span class="mt-only-desk"> on the calendar</span>, then a start time</span>
                                <div class="mt-daystrip" x-ref="dayStrip" role="group" aria-label="Pick a day">
                                    <template x-for="d in dayStrip" :key="d.date">
                                        <button type="button" class="mt-daychip" :class="selected === d.date && 'is-on'" :aria-pressed="selected === d.date" @click="pickDate(d.date)">
                                            <small x-text="d.dow"></small><b x-text="d.day"></b><small x-text="d.mon"></small>
                                        </button>
                                    </template>
                                </div>
                                <label class="mt-otherdate">
                                    <span>Need another date?</span>
                                    <input type="date" :min="cfg.today" :max="cfg.maxDate" :value="selected" @change="pickDate($event.target.value)">
                                </label>
                                <div class="mt-picked" x-show="isBookable(selected)">
                                    <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25"/></svg>
                                    <span x-text="longDate(selected)"></span>
                                </div>
                                <div class="mt-empty" x-show="!isBookable(selected)">Choose a working day<span class="mt-only-desk"> in the calendar</span>. Past days and closed days can't be booked.</div>

                                <div x-show="isBookable(selected)">
                                    <div class="mt-hint" x-show="loading">Checking who is free…</div>
                                    <div class="mt-empty" x-show="!loading && slotError" x-text="slotError"></div>
                                    <div x-show="!loading && !slotError">
                                        <template x-for="g in groups" :key="g.name">
                                            <div>
                                                <div class="mt-slotgroup"><span x-text="g.name"></span><span class="mt-ot" x-show="g.overtime">OT</span></div>
                                                <div class="mt-slots">
                                                    <template x-for="s in g.slots" :key="s.time">
                                                        <button type="button" class="mt-slot" :class="[form.time === s.time && 'is-on', !s.available && captionFor(s) && 'has-why', s.blocker === 'zoom' && 'is-zoomed']" :disabled="!s.available" :title="s.reason || ''" @click="pickStart(s)">
                                                            <span class="mt-slot__t" x-text="s.label"></span>
                                                            <small class="mt-slot__why" x-show="!s.available && captionFor(s)" x-text="captionFor(s)"></small>
                                                        </button>
                                                    </template>
                                                </div>
                                            </div>
                                        </template>
                                        <div class="mt-note mt-note--warn" x-show="timeNote" x-text="timeNote"></div>
                                        <div class="mt-note mt-note--zoom" x-show="zoomBlocked">
                                            <b>Some times say “Zoom in use”.</b>
                                            <span>The room is free then, but every Zoom account is already taken. Pick another time<span x-show="mode === 'new'">, or </span><button type="button" class="mt-linkbtn" x-show="mode === 'new'" @click="setOnline('none')">book without Zoom</button><span x-show="mode === 'new'"> to see them.</span><span x-show="mode !== 'new'">.</span></span>
                                            <span class="mt-note__list" x-show="zoomBusy.length">
                                                Zoom is in use:
                                                <template x-for="z in zoomBusy" :key="z.label"><i x-text="z.label"></i></template>
                                            </span>
                                        </div>
                                        <p class="mt-hint" x-show="slots.length && selected === cfg.today && cfg.minNotice > 0" style="margin-top:10px">Today, times that start within the next <span x-text="cfg.minNotice"></span> minutes can’t be booked.</p>
                                        <p class="mt-hint" x-show="slots.length && hasOvertime" style="margin-top:10px">Regular hours are <span x-text="clock(cfg.regularStart) + ' – ' + clock(cfg.regularEnd)"></span>. Times outside them are booked as overtime (OT).</p>
                                        <div class="mt-field" style="margin-top:16px" x-show="form.time">
                                            <span class="mt-label">2. Choose when it ends</span>
                                            <div class="mt-slots">
                                                <template x-for="e in endOptions" :key="e.time">
                                                    <button type="button" class="mt-slot" :class="form.end === e.time && 'is-on'" @click="form.end = e.time">
                                                        <span x-text="e.label"></span><small style="display:block;font-weight:500;opacity:.8" x-text="durLabel(e.minutes) + (e.overtime ? ' · OT' : '')"></small>
                                                    </button>
                                                </template>
                                            </div>
                                            <p class="mt-hint" x-show="limitNote" x-text="limitNote" style="margin-top:8px"></p>
                                            <div class="mt-picked" style="margin-top:12px" x-show="form.end">
                                                <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6l4 2M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                                <span x-text="summary"></span><span class="mt-ot" x-show="isOvertime">OT</span>
                                            </div>
                                            @error('end') <p class="mt-err">{{ $message }}</p> @enderror
                                        </div>
                                        <p class="mt-hint" x-show="slots.length && !slots.some(s => s.available) && !nextFree && !alternatives.length" x-text="'Everything is taken in ' + spaceName + ' on this day. Try another date.'"></p>
                                        <div class="mt-next" x-show="slots.length && !slots.some(s => s.available) && (nextFree || alternatives.length)">
                                            <b x-text="spaceName + ' is fully booked on this day.'"></b>
                                            <div class="mt-next__row" x-show="nextFree">
                                                <span x-text="'Next free time: ' + (nextFree ? nextFree.day_label + ' at ' + nextFree.label : '')"></span>
                                                <button type="button" class="mt-btn mt-btn--sm mt-btn--primary" @click="pickNext()">Use this time</button>
                                            </div>
                                            <div class="mt-next__row" x-show="alternatives.length">
                                                <span>Free that day in:</span>
                                                <template x-for="a in alternatives" :key="a.id">
                                                    <button type="button" class="mt-btn mt-btn--sm" @click="switchSpace(a.id)"><i class="mt-swatch" :style="'background:' + a.color"></i><span x-text="a.name"></span></button>
                                                </template>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                @error('time') <p class="mt-err">{{ $message }}</p> @enderror
                            </div>

                            <template x-if="mode === 'new'">
                                <div>
                                    <div class="mt-field">
                                        <label class="mt-label" for="mt-notes">Anything IT should know? <span style="font-weight:400;color:var(--mt-muted)">(optional)</span></label>
                                        <textarea id="mt-notes" class="mt-textarea" name="notes" rows="3" maxlength="1000" x-model="form.notes" placeholder="Who will join, what you need to cover…"></textarea>
                                    </div>
                                </div>
                            </template>

                            <p class="mt-hint mt-foot__note" x-show="mode === 'new' && canSubmit">Your request is sent to IT as a ticket. The time is held for you until IT accepts it.</p>
                            <div class="mt-sheetfoot">
                                <p class="mt-foot__sum" x-show="form.time && form.end" x-text="shortSummary"></p>
                                <p class="mt-foot__need" x-show="!canSubmit && whatsMissing" x-text="whatsMissing" role="status"></p>
                                <button type="submit" class="mt-btn mt-btn--primary mt-foot__btn" :disabled="!canSubmit"
                                        x-text="mode === 'reschedule' ? 'Move meeting' : 'Request meeting'"></button>
                            </div>
                        </form>
                    </div>

                    {{-- Lists --}}
                    <div class="mt-card">
                        <div class="mt-card__head">
                            <div class="mt-tabs">
                                <button type="button" :class="tab==='upcoming' && 'is-on'" @click="tab='upcoming'">Upcoming</button>
                                <button type="button" x-show="cfg.manager" :class="tab==='awaiting' && 'is-on'" @click="tab='awaiting'">
                                    Needs answer<span class="mt-count" x-show="awaiting.length" x-text="awaiting.length"></span>
                                </button>
                                <button type="button" :class="tab==='history' && 'is-on'" @click="tab='history'">History</button>
                            </div>
                        </div>

                        <div class="mt-card__body" x-show="listed.length === 0">
                            <div class="mt-empty" x-text="tab==='awaiting' ? 'Nothing is waiting for an answer.' : (tab==='upcoming' ? 'No upcoming meetings. Use “Book a meeting” to set one up.' : 'No past or closed meetings yet.')"></div>
                        </div>

                        <template x-for="m in listed" :key="m.id">
                            <div class="mt-item">
                                <div class="mt-item__date"><b x-text="dayNum(m.date)"></b><small x-text="monShort(m.date)"></small></div>
                                <div class="mt-item__main">
                                    <p class="mt-item__title" x-text="m.subject"></p>
                                    <div class="mt-item__meta">
                                        <span x-text="m.time_label"></span>
                                        <span><i class="mt-swatch" style="display:inline-block;margin-right:5px" :style="'background:' + m.space_color"></i><span x-text="m.platform_label"></span> · <span x-text="m.minutes + ' min'"></span></span>
                                        <span x-show="m.attendees" x-text="m.attendees + ' people'"></span>
                                        <span x-show="cfg.manager && !m.mine" x-text="'Requested by ' + m.requester"></span>
                                        <span x-show="m.host" x-text="'Host: ' + m.host"></span>
                                    </div>
                                    <div style="margin-top:6px"><span class="mt-badge" :class="'mt-badge--' + m.status" x-text="m.status_label"></span></div>

                                    <div class="mt-item__note" x-show="m.notes" x-text="m.notes"></div>
                                    <div class="mt-item__note" x-show="m.ticket">See the ticket: <a class="mt-link" :href="m.ticket_url || '#'" x-text="m.ticket"></a></div>
                                    <div class="mt-item__note" x-show="m.decision_note" x-text="'Note: ' + m.decision_note"></div>
                                    <div class="mt-item__note" x-show="m.join_url && m.status === 'confirmed' && m.upcoming" style="display:flex;flex-wrap:wrap;gap:6px;align-items:center">
                                        <a class="mt-btn mt-btn--sm mt-btn--primary" :href="m.join_url" target="_blank" rel="noopener" x-text="m.online_type === 'client' ? 'Join the client\'s meeting' : 'Join Zoom meeting'">Join Zoom meeting</a>
                                        <button type="button" class="mt-btn mt-btn--sm" @click="navigator.clipboard && navigator.clipboard.writeText(m.join_url); $el.textContent = 'Copied'">Copy link</button>
                                    </div>
                                    <div class="mt-item__note" x-show="m.uses_zoom && !m.join_url && m.status === 'confirmed' && m.upcoming && !m.anon">
                                        Confirmed. IT will add the Zoom link here before the meeting and you will be notified.
                                    </div>

                                    <div class="mt-actions">
                                        <template x-if="m.can_decide">
                                            <span style="display:contents">
                                                <button type="button" class="mt-btn mt-btn--sm mt-btn--primary" @click="answer = {id: m.id, kind: 'confirm'}">Confirm</button>
                                                <button type="button" class="mt-btn mt-btn--sm" @click="answer = {id: m.id, kind: 'decline'}">Decline</button>
                                            </span>
                                        </template>
                                        <button type="button" class="mt-btn mt-btn--sm" x-show="m.can_link" @click="answer = {id: m.id, kind: 'link'}" x-text="m.join_url ? (m.online_type === 'client' ? 'Edit client link' : 'Edit Zoom link') : (m.online_type === 'client' ? 'Add client link' : 'Add Zoom link')"></button>
                                        <button type="button" class="mt-btn mt-btn--sm" x-show="m.status === 'confirmed' && m.upcoming && !m.anon" @click="downloadIcs(m)">Add to calendar</button>
                                        <button type="button" class="mt-btn mt-btn--sm" x-show="m.can_finish" @click="answer = {id: m.id, kind: 'finish'}">Finished early</button>
                                        <button type="button" class="mt-btn mt-btn--sm" x-show="m.can_reschedule" @click="openReschedule(m)">Reschedule</button>
                                        <button type="button" class="mt-btn mt-btn--sm mt-btn--danger" x-show="m.can_cancel" @click="answer = {id: m.id, kind: 'cancel'}">Cancel</button>
                                    </div>

                                    {{-- Inline answer form: confirm (with Zoom link) / decline / cancel (with optional reason) --}}
                                    <template x-if="answer && answer.id === m.id">
                                        <form method="POST" :action="url(answer.kind === 'cancel' ? 'cancel' : (answer.kind === 'finish' ? 'finish' : 'decide'), m.id)" class="mt-inline">
                                            <input type="hidden" name="_token" :value="csrf">
                                            <input type="hidden" name="_method" value="PATCH">
                                            <input type="hidden" name="action" :value="answer.kind">

                                            <p x-show="answer.kind === 'finish'" class="mt-hint" style="margin:0 0 8px">End this meeting now? The rest of its time becomes free for other people to book.</p>
                                            <div x-show="answer.kind === 'link' || (answer.kind === 'confirm' && m.uses_zoom)">
                                                <label class="mt-label">Zoom link <span style="font-weight:400;color:var(--mt-muted)" x-show="answer.kind === 'confirm'">(optional, you can add it later)</span></label>
                                                <input type="url" name="join_url" class="mt-input" placeholder="https://zoom.us/j/…" maxlength="500" :value="m.join_url || ''" :disabled="!(answer.kind === 'link' || (answer.kind === 'confirm' && m.uses_zoom))">
                                            </div>
                                            <div x-show="answer.kind === 'decline' || answer.kind === 'cancel'">
                                                <label class="mt-label" x-text="answer.kind === 'cancel' ? 'Reason (optional, the other person will see it)' : 'Reason (optional, the requester will see it)'"></label>
                                                <textarea name="reason" rows="2" maxlength="500" class="mt-textarea" :disabled="!(answer.kind === 'decline' || answer.kind === 'cancel')"></textarea>
                                            </div>
                                            <div class="mt-actions">
                                                <button type="submit" class="mt-btn mt-btn--sm" :class="(answer.kind === 'confirm' || answer.kind === 'link' || answer.kind === 'finish') ? 'mt-btn--primary' : 'mt-btn--danger'"
                                                        x-text="answer.kind === 'confirm' ? 'Confirm meeting' : (answer.kind === 'link' ? 'Save link' : (answer.kind === 'finish' ? 'Yes, it is finished' : (answer.kind === 'decline' ? 'Decline meeting' : 'Yes, cancel meeting')))"></button>
                                                <button type="button" class="mt-btn mt-btn--sm" @click="answer = null" x-text="(answer.kind === 'link' || answer.kind === 'confirm') ? 'Close' : (answer.kind === 'finish' ? 'Not yet' : 'Keep it')"></button>
                                            </div>
                                        </form>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
