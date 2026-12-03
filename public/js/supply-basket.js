/*
 * Request basket for IT Supplies.
 *
 * Staff add as many items as they need (for example the black, cyan, magenta and yellow printer inks),
 * review them in one panel, and send ONE request: one approval, one ticket.
 * The basket is remembered in this browser (per person), so it survives moving between the list and an
 * item's page, and nothing is lost if the page is refreshed or the send fails.
 */
document.addEventListener('alpine:init', function () {
    var MAX_ITEMS = 10;

    Alpine.store('basket', {
        cfg: { uid: 0, url: '', needsApproval: true },
        items: [],          // [{ id, name, code, unit, max, image, branch, qty }]
        purpose: '',
        urgency: 'normal',
        open: false,
        sending: false,
        errors: [],
        purposeError: '',
        note: '',           // short "added" confirmation for screen readers and the bar
        _noteTimer: null,

        /** Called once per page by the basket partial. */
        configure: function (cfg) {
            this.cfg = Object.assign(this.cfg, cfg);
            try {
                var saved = JSON.parse(localStorage.getItem(this._key()) || 'null');
                if (saved && Array.isArray(saved.items)) {
                    this.items = saved.items.filter(function (i) { return i && i.id && i.qty > 0; });
                    this.purpose = saved.purpose || '';
                    this.urgency = saved.urgency === 'urgent' ? 'urgent' : 'normal';
                }
            } catch (e) { /* private mode or corrupt data: start empty */ }
        },

        _key: function () { return 'itsm.supplyBasket.v1.' + this.cfg.uid; },

        save: function () {
            try {
                localStorage.setItem(this._key(), JSON.stringify({ items: this.items, purpose: this.purpose, urgency: this.urgency }));
            } catch (e) { /* storage full or blocked: the basket still works until the page closes */ }
        },

        get count() { return this.items.length; },
        get units() { return this.items.reduce(function (n, i) { return n + i.qty; }, 0); },
        get full() { return this.items.length >= MAX_ITEMS; },

        find: function (id) { return this.items.find(function (i) { return i.id === id; }); },
        has: function (id) { return !!this.find(id); },
        qty: function (id) { var i = this.find(id); return i ? i.qty : 0; },

        add: function (item, qty) {
            var existing = this.find(item.id);
            if (existing) {
                existing.max = item.max;
                this.set(item.id, existing.qty + (qty || 1));
                return;
            }
            if (this.full) {
                this.say('A request can have up to ' + MAX_ITEMS + ' different items. Send this one first, then start another.');
                return;
            }
            this.items.push({
                id: item.id, name: item.name, code: item.code, unit: item.unit,
                max: Math.max(1, item.max | 0), image: item.image || '', branch: item.branch || '',
                qty: Math.min(Math.max(1, qty || 1), Math.max(1, item.max | 0)),
            });
            this.errors = [];
            this.save();
            this.say(item.name + ' added to your request');
        },

        set: function (id, qty) {
            var i = this.find(id);
            if (!i) return;
            qty = parseInt(qty, 10);
            if (isNaN(qty)) qty = 1;
            i.qty = Math.min(Math.max(1, qty), i.max);
            this.save();
        },
        inc: function (id) { this.set(id, this.qty(id) + 1); },
        dec: function (id) {
            if (this.qty(id) <= 1) { this.remove(id); return; }
            this.set(id, this.qty(id) - 1);
        },

        remove: function (id) {
            this.items = this.items.filter(function (i) { return i.id !== id; });
            if (!this.items.length) this.open = false;
            this.save();
        },

        clear: function () {
            this.items = [];
            this.errors = [];
            this.purposeError = '';
            this.open = false;
            this.save();
        },

        say: function (message) {
            var self = this;
            this.note = message;
            clearTimeout(this._noteTimer);
            this._noteTimer = setTimeout(function () { self.note = ''; }, 2600);
        },

        /** Send the whole basket as ONE request. Problems come back all at once, with the basket left as it was. */
        send: function () {
            var self = this;
            if (this.sending || !this.items.length) return Promise.resolve();

            this.errors = [];
            this.purposeError = '';

            if (this.purpose.trim().length < 3) {
                this.purposeError = 'Tell your approver what it is for, e.g. "Accounting printer".';
                return Promise.resolve();
            }

            this.sending = true;
            var token = document.querySelector('meta[name="csrf-token"]');

            return fetch(this.cfg.url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': token ? token.content : '',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({
                    items: this.items.map(function (i) { return { supply_id: i.id, quantity: i.qty }; }),
                    purpose: this.purpose.trim(),
                    urgency: this.urgency,
                }),
            }).then(function (res) {
                return res.json().catch(function () { return {}; }).then(function (data) { return { res: res, data: data }; });
            }).then(function (r) {
                if (r.res.ok && r.data.redirect) {
                    self.items = []; self.purpose = ''; self.urgency = 'normal'; self.save();
                    window.location.href = r.data.redirect;
                    return;
                }
                self.sending = false;
                if (r.res.status === 422 && r.data.errors) {
                    var all = [];
                    Object.keys(r.data.errors).forEach(function (k) {
                        (r.data.errors[k] || []).forEach(function (m) {
                            if (k === 'purpose') self.purposeError = m; else all.push(m);
                        });
                    });
                    self.errors = all;
                } else if (r.res.status === 419) {
                    self.errors = ['Your session expired. Refresh the page, then send again. Your request is saved.'];
                } else {
                    self.errors = [r.data.message || 'Could not send your request. Please try again. Your request is saved.'];
                }
            }).catch(function () {
                self.sending = false;
                self.errors = ['Could not reach the server. Check your connection and try again. Your request is saved.'];
            });
        },
    });
});
