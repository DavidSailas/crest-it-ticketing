/* Alpine component for the Meetings calendar (resources/views/meetings/index.blade.php). */
window.meetingsPage = function (cfg, old) {
    var pad = function (n) { return String(n).padStart(2, '0'); };
    var ymd = function (d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); };
    var parse = function (s) { var p = s.split('-'); return new Date(+p[0], +p[1] - 1, +p[2]); };
    var todayDate = parse(cfg.today);
    var minMonth = parse(cfg.minDate);
    var maxDate = parse(cfg.maxDate);
    old = (old && !Array.isArray(old)) ? old : {};
    /** Same breakpoint as the CSS: below it the booking form is a full-screen sheet instead of a side card. */
    var isSheet = function () { return window.matchMedia && window.matchMedia('(max-width: 980px)').matches; };

    return {
        cfg: cfg,
        events: cfg.meetings,
        cursor: new Date(todayDate.getFullYear(), todayDate.getMonth(), 1),
        selected: cfg.today,
        panel: 'agenda',          // 'agenda' | 'book'
        mode: 'new',              // 'new' | 'reschedule'
        target: null,
        scope: 'all',             // managers: 'all' | 'mine'
        tab: 'upcoming',
        answer: null,             // { id, kind: confirm | decline | cancel }
        spaceFilter: 'all',       // 'all' or a space id
        form: { subject: '', branch: '', space: '', online: 'none', clientLink: '', attendees: '', notes: '', time: '', end: '' },
        slots: [],
        busy: [],
        zoomBusy: [],
        timeNote: '',
        nextFree: null,
        alternatives: [],
        pendingTime: null,
        loading: false,
        slotError: '',
        csrf: (document.querySelector('meta[name="csrf-token"]') || {}).content || '',
        _req: 0,

        init: function () {
            this.$watch('panel', function (v) { document.documentElement.classList.toggle('mt-sheet-open', v === 'book'); });
            window.addEventListener('pagehide', function () { document.documentElement.classList.remove('mt-sheet-open'); });
            // Start in the person's own branch when it has rooms, otherwise the first branch that does.
            var mine = cfg.branches.find(function (b) { return b.code === cfg.myBranch; });
            this.form.branch = mine ? mine.code : (cfg.branches[0] ? cfg.branches[0].code : '');
            this.form.space = this.defaultSpaceId();
            // Back from a failed booking: reopen the form with what the person had typed.
            if (old.subject !== undefined) {
                this.form.subject = old.subject || '';
                this.form.space = parseInt(old.space_id, 10) || this.form.space;
                var back = cfg.spaces.find(function (x) { return x.id === this.form.space; }.bind(this));
                if (back && !back.virtual && back.branch) this.form.branch = back.branch;
                this.form.online = old.online || 'none';
                this.form.clientLink = old.client_link || '';
                this.form.attendees = old.attendees || '';
                this.form.notes = old.notes || '';
                this.panel = 'book';
                this.form.time = old.time || ''; this.form.end = old.end || '';
                if (old.date) { this.selected = old.date; this.cursor = new Date(parse(old.date).getFullYear(), parse(old.date).getMonth(), 1); }
                this.loadSlots();
            } else if (cfg.openBook) {
                this.openBook();
            }
        },

        /* ---------- calendar ---------- */
        get monthLabel() { return this.cursor.toLocaleString('en-US', { month: 'long', year: 'numeric' }); },
        get canPrev() { return this.cursor > new Date(minMonth.getFullYear(), minMonth.getMonth(), 1); },
        get canNext() { return new Date(this.cursor.getFullYear(), this.cursor.getMonth() + 1, 1) <= maxDate; },
        shift: function (n) { this.cursor = new Date(this.cursor.getFullYear(), this.cursor.getMonth() + n, 1); },
        goToday: function () { this.cursor = new Date(todayDate.getFullYear(), todayDate.getMonth(), 1); this.selected = cfg.today; if (this.panel === 'book') this.loadSlots(); },

        get shown() {
            var self = this;
            return this.events.filter(function (e) {
                if (['pending', 'confirmed', 'completed'].indexOf(e.status) === -1) return false;
                // Other people's meetings ("Booked") only appear while one space is picked.
                if (e.anon && self.spaceFilter === 'all') return false;
                if (self.spaceFilter !== 'all' && e.space_id !== self.spaceFilter) return false;
                return !(cfg.manager && self.scope === 'mine') || e.mine || e.hosting;
            });
        },
        isBookable: function (date) {
            var d = parse(date);
            var iso = d.getDay() === 0 ? 7 : d.getDay();
            return cfg.workDays.indexOf(iso) !== -1 && date >= cfg.today && d <= maxDate;
        },
        get grid() {
            var first = new Date(this.cursor.getFullYear(), this.cursor.getMonth(), 1);
            var lead = (first.getDay() + 6) % 7; // Monday first
            var start = new Date(first.getFullYear(), first.getMonth(), 1 - lead);
            var cells = [];
            var byDate = {};
            this.shown.forEach(function (e) { (byDate[e.date] = byDate[e.date] || []).push(e); });
            for (var i = 0; i < 42; i++) {
                var d = new Date(start.getFullYear(), start.getMonth(), start.getDate() + i);
                var key = ymd(d);
                cells.push({
                    date: key, day: d.getDate(), inMonth: d.getMonth() === first.getMonth(),
                    isToday: key === cfg.today, bookable: this.isBookable(key),
                    isPast: key < cfg.today, closed: cfg.workDays.indexOf(d.getDay() === 0 ? 7 : d.getDay()) === -1,
                    events: (byDate[key] || []).slice().sort(function (a, b) { return a.start < b.start ? -1 : 1; })
                });
            }
            return cells;
        },
        /** "3 meetings this month" under the month title. */
        get monthSummary() {
            var prefix = ymd(new Date(this.cursor.getFullYear(), this.cursor.getMonth(), 1)).slice(0, 7);
            var n = this.shown.filter(function (e) { return e.date.slice(0, 7) === prefix; }).length;
            return n === 0 ? 'No meetings this month' : n + (n === 1 ? ' meeting' : ' meetings') + ' this month';
        },
        /** The month grid without a trailing week that is entirely next month. */
        get miniGrid() {
            var g = this.grid, last = 0;
            g.forEach(function (c, i) { if (c.inMonth) last = i; });
            return g.slice(0, (Math.floor(last / 7) + 1) * 7);
        },
        /** The picked day as a schedule: one row per space, time runs left to right. */
        get timeline() {
            var self = this, d = this.selected;
            var toMin = function (t) { return (+t.slice(0, 2)) * 60 + (+t.slice(3, 5)); };
            var evs = this.events.filter(function (e) {
                if (e.date !== d || ['pending', 'confirmed', 'completed'].indexOf(e.status) === -1) return false;
                return !(cfg.manager && self.scope === 'mine') || e.mine || e.hosting;
            }).map(function (e) {
                return { e: e, s: toMin(e.start.slice(11, 16)), t: e.end.slice(0, 10) !== d ? 1440 : toMin(e.end.slice(11, 16)) };
            });
            var rs = toMin(cfg.regularStart), re = toMin(cfg.regularEnd), ws = rs, we = re;
            evs.forEach(function (x) { ws = Math.min(ws, Math.floor(x.s / 60) * 60); we = Math.max(we, Math.ceil(x.t / 60) * 60); });
            if (we <= ws) we = ws + 60;
            var span = we - ws, pct = function (m) { return Math.round((m - ws) / span * 10000) / 100; };
            var hours = [], lines = [];
            for (var m = ws; m <= we; m += 60) {
                var h = m / 60, hh = h % 24;
                hours.push({ left: pct(m), label: (hh % 12 || 12) + (hh >= 12 ? ' PM' : ' AM') });
                if (m > ws && m < we) lines.push(pct(m));
            }
            var ot = [];
            if (ws < rs) ot.push({ left: 0, width: pct(rs) });
            if (we > re) ot.push({ left: pct(re), width: Math.round((100 - pct(re)) * 100) / 100 });
            var zoomSpace = cfg.spaces.find(function (s) { return s.virtual; });
            var spaces = cfg.spaces.filter(function (s) { return self.spaceFilter === 'all' || s.id === self.spaceFilter; });
            var count = 0;
            var rows = spaces.map(function (s) {
                // Zoom is shared: a meeting in any room with Zoom added also takes the Zoom account, so it shows here too.
                var mine = evs.filter(function (x) { return x.e.space_id === s.id; }).map(function (x) { return { e: x.e, s: x.s, t: x.t, mirror: false }; });
                if (s.virtual) {
                    mine = mine.concat(evs.filter(function (x) { return x.e.uses_zoom && x.e.space_id !== s.id; }).map(function (x) { return { e: x.e, s: x.s, t: x.t, mirror: true }; }));
                }
                mine.sort(function (a, b) { return a.s - b.s; });
                var laneEnds = [];
                var items = mine.map(function (x) {
                    var lane = laneEnds.findIndex(function (end) { return end <= x.s; });
                    if (lane === -1) { lane = laneEnds.length; laneEnds.push(0); }
                    laneEnds[lane] = x.t;
                    return { e: x.e, mirror: x.mirror, lane: lane, left: pct(x.s), width: Math.max(pct(x.t) - pct(x.s), 4) };
                });
                count += items.filter(function (i) { return !i.mirror; }).length;
                return { space: s, items: items, lanes: Math.max(1, laneEnds.length) };
            });
            return { rows: rows, hours: hours, lines: lines, ot: ot, count: count, show: rows.length > 0 && (this.isBookable(d) || count > 0) };
        },
        get daySummary() {
            var n = this.timeline.count;
            if (n) return n + (n === 1 ? ' meeting' : ' meetings');
            if (this.isBookable(this.selected)) return 'Nothing booked yet';
            return this.selected < cfg.today ? 'This day has passed' : 'Not open for booking';
        },
        /** Click a space on the schedule: open the booking form with that space already picked. */
        bookRow: function (s) {
            if (!this.isBookable(this.selected)) return;
            this.form.space = s.id;
            if (!s.virtual && s.branch) this.form.branch = s.branch;
            this.openBook();
        },
        selectDay: function (cell) {
            this.selected = cell.date;
            if (!cell.inMonth) this.cursor = new Date(parse(cell.date).getFullYear(), parse(cell.date).getMonth(), 1);
            if (this.panel === 'book') { this.form.time = ''; this.form.end = ''; this.loadSlots(); }
            else if (isSheet()) this.$nextTick(function () { var el = document.getElementById('mt-agenda'); if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' }); });
        },
        get dayEvents() {
            var d = this.selected;
            return this.shown.filter(function (e) { return e.date === d; }).sort(function (a, b) { return a.start < b.start ? -1 : 1; });
        },

        /* ---------- lists ---------- */
        get upcoming() { return this.shown.filter(function (e) { return e.upcoming && !e.anon; }).sort(function (a, b) { return a.start < b.start ? -1 : 1; }); },
        get awaiting() { return this.events.filter(function (e) { return e.can_decide && !e.anon; }).sort(function (a, b) { return a.start < b.start ? -1 : 1; }); },
        get history() {
            var self = this;
            return this.events.filter(function (e) {
                if (e.upcoming || e.anon) return false;
                return !(cfg.manager && self.scope === 'mine') || e.mine || e.hosting;
            }).sort(function (a, b) { return a.start < b.start ? 1 : -1; });
        },
        get listed() { return this.tab === 'awaiting' ? this.awaiting : (this.tab === 'history' ? this.history : this.upcoming); },

        /* ---------- booking panel ---------- */
        nextBookable: function () {
            var d = new Date(todayDate.getTime());
            for (var i = 0; i < 90; i++) { var k = ymd(d); if (this.isBookable(k)) return k; d.setDate(d.getDate() + 1); }
            return cfg.today;
        },
        openBook: function () {
            this.mode = 'new'; this.target = null; this.panel = 'book'; this.answer = null; this.timeNote = '';
            if (!this.isBookable(this.selected)) this.selected = this.nextBookable();
            this.form.time = ''; this.form.end = '';
            this.loadSlots();
            var self = this;
            this.$nextTick(function () {
                if (self.$refs.sheetForm) self.$refs.sheetForm.scrollTop = 0;
                self.centerDayChip();
                // On a phone, focusing the field would raise the keyboard and hide the form: let the person look first.
                var el = document.getElementById('mt-subject'); if (el && !isSheet()) el.focus({ preventScroll: true });
            });
        },
        /** The next working days as tappable chips (phones). A date picked another way is added so it stays visible. */
        get dayStrip() {
            var out = [], d = new Date(todayDate.getTime()), self = this;
            var chip = function (dt) { return { date: ymd(dt), dow: dt.toLocaleDateString('en-US', { weekday: 'short' }), day: dt.getDate(), mon: dt.toLocaleString('en-US', { month: 'short' }) }; };
            for (var i = 0; i <= cfg.maxDays && out.length < 14; i++) { if (self.isBookable(ymd(d))) out.push(chip(d)); d = new Date(d.getFullYear(), d.getMonth(), d.getDate() + 1); }
            if (this.isBookable(this.selected) && !out.some(function (c) { return c.date === self.selected; })) {
                out.push(chip(parse(this.selected))); out.sort(function (a, b) { return a.date < b.date ? -1 : 1; });
            }
            return out;
        },
        /** Pick a day from the strip or the phone's own date picker. */
        pickDate: function (k) {
            if (!k) return;
            this.selected = k;
            var d = parse(k); this.cursor = new Date(d.getFullYear(), d.getMonth(), 1);
            this.form.time = ''; this.form.end = '';
            this.loadSlots();
            this.$nextTick(this.centerDayChip.bind(this));
        },
        centerDayChip: function () {
            var strip = this.$refs.dayStrip; if (!strip) return;
            var on = strip.querySelector('.is-on'); if (!on) return;
            strip.scrollLeft = on.offsetLeft - (strip.clientWidth - on.offsetWidth) / 2;
        },
        /** Why the button is greyed out, in plain words (empty when nothing is missing). */
        get whatsMissing() {
            if (this.canSubmit) return '';
            if (this.mode === 'new') {
                if (!this.form.subject.trim()) return 'Next: say what the meeting is about.';
                if (!this.form.space) return 'Next: choose a room.';
                if (this.tooSmall(this.currentSpace)) return 'This room is too small. Choose a bigger one.';
                if (this.form.online === 'zoom' && !cfg.hasZoom) return 'Zoom is not set up yet. Choose another option.';
            }
            if (!this.isBookable(this.selected)) return 'Next: pick a working day.';
            if (!this.form.time) return 'Next: pick a start time.';
            if (!this.form.end) return 'Next: choose when it ends.';
            return '';
        },
        /** A meeting is always held in a room: only the rooms of the branch being booked are offered. */
        get visibleSpaces() {
            var b = this.form.branch;
            return cfg.spaces.filter(function (s) { return !s.virtual && s.branch === b; });
        },
        defaultSpaceId: function () {
            var b = this.form.branch;
            var room = cfg.spaces.find(function (s) { return !s.virtual && s.branch === b; });
            return room ? room.id : '';
        },
        get branchName() {
            var b = this.form.branch;
            var hit = cfg.branches.find(function (x) { return x.code === b; });
            return hit ? hit.name : '';
        },
        /** Is our company Zoom part of the booking being made or moved? (It then needs a free Zoom account.) */
        get zoomAddOn() {
            if (this.mode === 'reschedule' && this.target) return !!this.target.with_zoom;
            return this.form.online === 'zoom' && !!cfg.hasZoom;
        },
        switchBranch: function (code) {
            this.form.branch = code;
            this.form.space = this.defaultSpaceId();
            this.form.time = ''; this.form.end = '';
            this.loadSlots();
        },
        /** none | zoom | client. Only our Zoom changes which times are free, so only then reload the times. */
        setOnline: function (mode) {
            var before = this.zoomAddOn;
            this.form.online = mode;
            if (mode !== 'client') this.form.clientLink = '';
            if (before !== this.zoomAddOn) { this.form.time = ''; this.form.end = ''; this.loadSlots(); }
        },
        get currentSpace() {
            var id = (this.mode === 'reschedule' && this.target) ? this.target.space_id : this.form.space;
            return cfg.spaces.find(function (s) { return s.id === id; }) || null;
        },
        /** Headcount typed in the booking form (0 when empty). */
        get people() { return parseInt(this.form.attendees, 10) || 0; },
        /** A room that cannot seat everyone (Zoom has no seat limit). */
        tooSmall: function (s) { return !!(s && !s.virtual && s.capacity && this.people > s.capacity); },
        /** "30 min", "1 hr", "1.5 hrs" */
        durLabel: function (m) {
            if (m < 60) return m + ' min';
            var h = m / 60;
            return (h === Math.floor(h) ? h : h.toFixed(1)) + (h === 1 ? ' hr' : ' hrs');
        },
        /** "9:30 AM" from "09:30" */
        clock: function (hhmm) {
            var p = hhmm.split(':'), h = +p[0], m = p[1];
            return (h % 12 || 12) + ':' + m + ' ' + (h >= 12 ? 'PM' : 'AM');
        },
        toMin: function (hhmm) { var p = hhmm.split(':'); return (+p[0]) * 60 + (+p[1]); },
        fromMin: function (n) { return pad(Math.floor(n / 60)) + ':' + pad(n % 60); },
        /** Picking a start time pre-selects a 1-hour end (or the longest that fits). */
        pickStart: function (slot) {
            this.form.time = slot.time; this.timeNote = '';
            var step = cfg.step || 30, want = 60;
            var len = Math.min(want, slot.max_minutes);
            len = Math.max(cfg.minMinutes || step, Math.floor(len / step) * step);
            this.form.end = this.fromMin(this.toMin(slot.time) + len);
        },
        /** Bars on the schedule. The Zoom row names the ROOM that is using Zoom; a room bar gets a camera when it has Zoom. */
        spaceLabel: function (id) { var s = cfg.spaces.find(function (x) { return x.id === id; }); return s ? s.full_name : 'a room'; },
        barTime: function (e) { return this.clock(e.start.slice(11, 16)); },
        barText: function (b) {
            if (b.mirror) return b.e.anon ? 'In use' : this.spaceLabel(b.e.space_id);
            return b.e.anon ? 'Booked' : b.e.subject;
        },
        barTitle: function (b) {
            var e = b.e, when = e.time_label;
            if (b.mirror) return e.anon ? 'Zoom is in use ' + when : 'Zoom is being used by ' + this.spaceLabel(e.space_id) + ': ' + e.subject + ' (' + when + ')';
            return (e.anon ? 'Booked' : e.subject) + ' (' + when + ')' + (e.uses_zoom ? ', with Zoom' : '');
        },
        /** Short word shown under a crossed-out time, so the reason is visible without hovering. */
        captionFor: function (s) { return { room: 'Booked', zoom: 'Zoom in use', you: 'You’re busy' }[s.blocker] || ''; },
        /** Zoom is added and some times are only blocked because every Zoom account is taken. */
        get zoomBlocked() { return this.zoomAddOn && this.slots.some(function (s) { return s.blocker === 'zoom'; }); },
        /** Why the longest end time is not later, when something starts right after. */
        get limitNote() {
            var self = this, slot = this.slots.find(function (s) { return s.time === self.form.time; });
            if (!slot || !slot.limit) return '';
            var until = this.clock(this.fromMin(this.toMin(slot.time) + slot.max_minutes));
            var by = { zoom: 'every Zoom account is in use after that', room: this.spaceName + ' is booked after that', you: 'you have another meeting after that' }[slot.limit];
            return by ? 'The latest end time is ' + until + ' because ' + by + '.' : '';
        },
        /** End times that fit after the chosen start: every step up to the longest free stretch. */
        get endOptions() {
            var self = this;
            var slot = this.slots.find(function (s) { return s.time === self.form.time; });
            if (!slot) return [];
            var step = cfg.step || 30, from = this.toMin(slot.time), out = [];
            for (var len = cfg.minMinutes || step; len <= slot.max_minutes; len += step) {
                var t = this.fromMin(from + len); out.push({ time: t, label: this.clock(t), minutes: len, overtime: t > cfg.regularEnd });
            }
            return out;
        },
        get summary() {
            if (!this.form.time || !this.form.end) return '';
            return this.longDate(this.selected) + ', ' + this.clock(this.form.time) + ' – ' + this.clock(this.form.end) +
                ' (' + this.durLabel(this.toMin(this.form.end) - this.toMin(this.form.time)) + ')';
        },
        /** One line for the sticky button area: "Wed, Dec 2 · 9:00 AM – 10:00 AM · Boardroom". */
        get shortSummary() {
            if (!this.form.time || !this.form.end) return '';
            var d = parse(this.selected).toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric' });
            return d + ' · ' + this.clock(this.form.time) + ' – ' + this.clock(this.form.end) + (this.currentSpace ? ' · ' + this.currentSpace.name : '');
        },
        switchSpace: function (id) {
            this.form.space = id;
            this.form.time = ''; this.form.end = '';
            this.loadSlots();
        },
        pickNext: function () {
            if (!this.nextFree) return;
            this.pendingTime = this.nextFree.time;
            this.selected = this.nextFree.date;
            var d = parse(this.nextFree.date);
            this.cursor = new Date(d.getFullYear(), d.getMonth(), 1);
            this.form.time = ''; this.form.end = '';
            this.loadSlots();
        },
        get spaceName() { return this.currentSpace ? this.currentSpace.name : (this.target ? this.target.platform_label : 'this space'); },
        openReschedule: function (m) {
            this.mode = 'reschedule'; this.target = m; this.panel = 'book'; this.answer = null;
            this.selected = this.isBookable(m.date) ? m.date : this.nextBookable();
            this.form.time = ''; this.form.end = '';
            this.loadSlots();
            var self = this;
            if (isSheet()) this.$nextTick(function () { if (self.$refs.sheetForm) self.$refs.sheetForm.scrollTop = 0; self.centerDayChip(); });
            else window.scrollTo({ top: 0, behavior: 'smooth' });
        },
        closePanel: function () { this.panel = 'agenda'; this.mode = 'new'; this.target = null; },
        loadSlots: function () {
            var self = this;
            if (!this.isBookable(this.selected)) { this.slots = []; this.busy = []; this.nextFree = null; this.alternatives = []; this.zoomBusy = []; return; }
            var spaceId = (this.mode === 'reschedule' && this.target) ? this.target.space_id : this.form.space;
            if (!spaceId) { this.slots = []; this.busy = []; this.nextFree = null; this.alternatives = []; this.zoomBusy = []; return; }
            var n = ++this._req;
            this.loading = true; this.slotError = '';
            var q = new URLSearchParams({ date: this.selected, space: spaceId });
            if (this.mode === 'reschedule' && this.target) q.set('exclude', this.target.id);
            if (this.zoomAddOn) q.set('zoom', '1');
            fetch(cfg.urls.slots + '?' + q.toString(), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                .then(function (r) { if (!r.ok) throw new Error('bad'); return r.json(); })
                .then(function (data) {
                    if (n !== self._req) return; // an older answer arrived late
                    self.slots = data.slots || [];
                    self.busy = data.busy || [];
                    self.zoomBusy = data.zoom_busy || [];
                    self.nextFree = data.next_free || null;
                    self.alternatives = data.alternatives || [];
                    if (data.error) self.slotError = data.error;
                    else if (!data.working_day) self.slotError = 'That day is not a working day.';
                    var chosen = self.slots.find(function (s) { return s.time === self.form.time; });
                    if (!chosen || !chosen.available) {
                        // Tell people why the time they had picked disappeared, instead of silently clearing it.
                        var why = (self.form.time && chosen && chosen.reason) ? chosen.reason.charAt(0).toLowerCase() + chosen.reason.slice(1) : '';
                        self.timeNote = why ? chosen.label + ' is no longer available: ' + why + '.' : '';
                        self.form.time = ''; self.form.end = '';
                    } else {
                        self.timeNote = '';
                        if (!self.endOptions.some(function (o) { return o.time === self.form.end; })) self.pickStart(chosen);
                    }
                    // "Use this time": jump to the suggested day and pre-select the suggested slot.
                    if (self.pendingTime) {
                        var wanted = self.slots.find(function (s) { return s.time === self.pendingTime && s.available; });
                        if (wanted) self.pickStart(wanted);
                        self.pendingTime = null;
                    }
                })
                .catch(function () { if (n === self._req) { self.slots = []; self.busy = []; self.nextFree = null; self.alternatives = []; self.zoomBusy = []; self.slotError = 'Could not load the times. Please try again.'; } })
                .then(function () { if (n === self._req) self.loading = false; });
        },
        /** Start times grouped for display; hours outside office hours are marked as overtime. */
        get groups() {
            var rs = cfg.regularStart, re = cfg.regularEnd, defs = [
                { name: 'Early morning', overtime: true, test: function (t) { return t < rs; } },
                { name: 'Morning', overtime: false, test: function (t) { return t >= rs && t < '12:00'; } },
                { name: 'Afternoon', overtime: false, test: function (t) { return t >= '12:00' && t < re; } },
                { name: 'Evening', overtime: true, test: function (t) { return t >= re; } }
            ], slots = this.slots;
            return defs.map(function (d) { d.slots = slots.filter(function (s) { return d.test(s.time); }); return d; })
                .filter(function (d) { return d.slots.length; });
        },
        /** "Mon – Sat", "Mon, Wed, Fri" ... built from the working days the admin set. */
        get daysLabel() {
            var N = ['', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'], d = cfg.workDays.slice().sort(function (a, b) { return a - b; }), parts = [], i = 0;
            while (i < d.length) {
                var j = i;
                while (j + 1 < d.length && d[j + 1] === d[j] + 1) j++;
                parts.push(j - i >= 2 ? N[d[i]] + ' – ' + N[d[j]] : d.slice(i, j + 1).map(function (x) { return N[x]; }).join(', '));
                i = j + 1;
            }
            return parts.join(', ');
        },
        get closedLabel() {
            var N = ['', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'], off = [];
            for (var k = 1; k <= 7; k++) if (cfg.workDays.indexOf(k) === -1) off.push(N[k]);
            return off.length ? 'closed ' + off.join(', ') : '';
        },
        get hasOvertime() { return cfg.dayStart < cfg.regularStart || cfg.dayEnd > cfg.regularEnd; },
        /** Does the chosen booking run outside office hours? */
        get isOvertime() {
            return !!(this.form.time && this.form.end && (this.form.time < cfg.regularStart || this.form.end > cfg.regularEnd));
        },
        get canSubmit() {
            if (!this.form.time || !this.form.end || !this.isBookable(this.selected)) return false;
            if (this.mode === 'reschedule') return true;
            return this.form.subject.trim().length > 0 && !!this.form.space && !this.tooSmall(this.currentSpace) && !(this.form.online === 'zoom' && !cfg.hasZoom);
        },
        url: function (kind, id) { return cfg.urls[kind].replace('__ID__', id); },

        /* ---------- labels ---------- */
        longDate: function (s) { return parse(s).toLocaleDateString('en-US', { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' }); },
        dayNum: function (s) { return parse(s).getDate(); },
        monShort: function (s) { return parse(s).toLocaleString('en-US', { month: 'short' }); },
        startTime: function (e) { return e.time_label.split(' – ')[0].replace(/ (AM|PM)$/, ''); },

        /* ---------- "Add to my calendar" (.ics) ---------- */
        downloadIcs: function (m) {
            var stamp = function (s) { return s.replace(/[-:]/g, ''); };
            var esc = function (t) { return String(t || '').replace(/\\/g, '\\\\').replace(/;/g, '\\;').replace(/,/g, '\\,').replace(/\r?\n/g, '\\n'); };
            var lines = [
                'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//IT Support//Meetings//EN', 'BEGIN:VEVENT',
                'UID:meeting-' + m.id + '@it-support',
                'DTSTAMP:' + stamp(new Date().toISOString().slice(0, 19)) + 'Z',
                'DTSTART:' + stamp(m.start), 'DTEND:' + stamp(m.end),
                'SUMMARY:' + esc(m.subject),
                'LOCATION:' + esc(m.join_url || m.platform_label),
                'DESCRIPTION:' + esc((m.join_url ? 'Zoom: ' + m.join_url + '\n' : '') + (m.notes || '')),
                'END:VEVENT', 'END:VCALENDAR'
            ];
            var blob = new Blob([lines.join('\r\n')], { type: 'text/calendar;charset=utf-8' });
            var a = document.createElement('a');
            a.href = URL.createObjectURL(blob); a.download = 'meeting-' + m.id + '.ics';
            document.body.appendChild(a); a.click(); a.remove();
        }
    };
};
