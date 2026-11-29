/* Alpine component for the Meetings calendar (resources/views/meetings/index.blade.php). */
window.meetingsPage = function (cfg, old) {
    var pad = function (n) { return String(n).padStart(2, '0'); };
    var ymd = function (d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); };
    var parse = function (s) { var p = s.split('-'); return new Date(+p[0], +p[1] - 1, +p[2]); };
    var todayDate = parse(cfg.today);
    var minMonth = parse(cfg.minDate);
    var maxDate = parse(cfg.maxDate);
    old = (old && !Array.isArray(old)) ? old : {};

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
        nextFree: null,
        alternatives: [],
        pendingTime: null,
        loading: false,
        slotError: '',
        csrf: (document.querySelector('meta[name="csrf-token"]') || {}).content || '',
        _req: 0,

        init: function () {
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
                    events: (byDate[key] || []).slice().sort(function (a, b) { return a.start < b.start ? -1 : 1; })
                });
            }
            return cells;
        },
        selectDay: function (cell) {
            this.selected = cell.date;
            if (!cell.inMonth) this.cursor = new Date(parse(cell.date).getFullYear(), parse(cell.date).getMonth(), 1);
            if (this.panel === 'book') { this.form.time = ''; this.form.end = ''; this.loadSlots(); }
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
            this.mode = 'new'; this.target = null; this.panel = 'book'; this.answer = null;
            if (!this.isBookable(this.selected)) this.selected = this.nextBookable();
            this.form.time = ''; this.form.end = '';
            this.loadSlots();
            this.$nextTick(function () { var el = document.getElementById('mt-subject'); if (el) el.focus({ preventScroll: true }); });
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
            this.form.time = slot.time;
            var step = cfg.step || 30, want = 60;
            var len = Math.min(want, slot.max_minutes);
            len = Math.max(cfg.minMinutes || step, Math.floor(len / step) * step);
            this.form.end = this.fromMin(this.toMin(slot.time) + len);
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
            window.scrollTo({ top: 0, behavior: 'smooth' });
        },
        closePanel: function () { this.panel = 'agenda'; this.mode = 'new'; this.target = null; },
        loadSlots: function () {
            var self = this;
            if (!this.isBookable(this.selected)) { this.slots = []; this.busy = []; this.nextFree = null; this.alternatives = []; return; }
            var spaceId = (this.mode === 'reschedule' && this.target) ? this.target.space_id : this.form.space;
            if (!spaceId) { this.slots = []; this.busy = []; this.nextFree = null; this.alternatives = []; return; }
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
                    self.nextFree = data.next_free || null;
                    self.alternatives = data.alternatives || [];
                    if (data.error) self.slotError = data.error;
                    else if (!data.working_day) self.slotError = 'That day is not a working day.';
                    var chosen = self.slots.find(function (s) { return s.time === self.form.time; });
                    if (!chosen || !chosen.available) { self.form.time = ''; self.form.end = ''; }
                    else if (!self.endOptions.some(function (o) { return o.time === self.form.end; })) self.pickStart(chosen);
                    // "Use this time": jump to the suggested day and pre-select the suggested slot.
                    if (self.pendingTime) {
                        var wanted = self.slots.find(function (s) { return s.time === self.pendingTime && s.available; });
                        if (wanted) self.pickStart(wanted);
                        self.pendingTime = null;
                    }
                })
                .catch(function () { if (n === self._req) { self.slots = []; self.busy = []; self.nextFree = null; self.alternatives = []; self.slotError = 'Could not load the times. Please try again.'; } })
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
