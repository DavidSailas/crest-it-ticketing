<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center gap-3 min-w-0">
            <a href="{{ session('list_url.tickets', route('tickets.index')) }}" class="inline-flex items-center justify-center w-8 h-8 rounded-full text-gray-400 hover:text-gray-700 hover:bg-gray-100 transition shrink-0" title="Back to tickets">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" /></svg>
            </a>
            <div class="min-w-0">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-400 leading-none mb-1">Ticket</p>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight truncate" title="{{ $ticket->title }}">{{ $ticket->title }}</h2>
            </div>
        </div>
    </x-slot>

    <div class="py-6 sm:py-8 max-w-[96rem] mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        @if(session('status'))
            <div class="p-3 bg-green-50 text-green-800 text-sm rounded-lg border border-green-100">{{ session('status') }}</div>
        @endif
        @if(session('error'))
            <div class="p-3 bg-red-50 text-red-800 text-sm rounded-lg border border-red-100">{{ session('error') }}</div>
        @endif

        {{-- Wide screens: the ticket + conversation on the left (2/3), a details / manage sidebar on the right (1/3).
             Narrower than xl everything stacks: ticket, sidebar, conversation.
             The live region is `display: contents`, so the blocks inside live-ticket.blade.php are items of THIS grid. --}}
        <div class="grid grid-cols-1 xl:grid-cols-3 xl:grid-rows-[auto_1fr] gap-6 items-start">
            {{-- Live region: refreshed automatically when status / assignment change --}}
            <div class="contents" data-live="ticket" data-hash="{{ $ticket->liveHash() }}">
                @include('tickets.partials.live-ticket')
            </div>

            <div class="min-w-0 xl:col-span-2 xl:col-start-1 xl:row-start-2">
            @if($ticket->meeting)
                @include('tickets.partials.meeting-card', ['meeting' => $ticket->meeting])
            @endif
            <div class="cm-card bg-white shadow-sm rounded-xl border border-gray-100 overflow-hidden scroll-mt-6" x-data="ticketComments({
                    ticketId: {{ $ticket->id }},
                    pollUrl: '{{ route('tickets.chat.poll', $ticket) }}',
                    sendUrl: '{{ route('tickets.comment', $ticket) }}',
                    currentUserId: {{ auth()->id() }},
                    latestId: {{ $ticket->comments->max('id') ?? 0 }},
                    initialComments: {{ $ticket->comments->sortBy('created_at')->values()->map(fn($c) => [
                        'id' => $c->id,
                        'body' => $c->body,
                        'images' => $c->imageList(),
                        'author_name' => $c->author->name,
                        'author_avatar' => $c->author->avatar_url,
                        'author_id' => $c->user_id,
                        'is_mine' => $c->user_id === auth()->id(),
                        'is_it' => $c->author->role !== 'staff',
                        'created_at' => $c->created_at->toIso8601String(),
                    ])->toJson() }}
                 })" x-init="init()">

                <div class="px-4 sm:px-6 py-4 border-b border-gray-100 flex items-center justify-between">
                    <div>
                        <h3 class="font-semibold text-gray-800 flex items-center gap-2">
                            Comments
                            <span class="px-1.5 py-0.5 rounded-full bg-gray-100 text-gray-500 text-xs font-medium" x-text="comments.length"></span>
                        </h3>
                        <p data-live="hint" data-hash="{{ $ticket->threadHash() }}" class="text-sm text-gray-400 mt-0.5">
                            @include('tickets.partials.live-hint')
                        </p>
                    </div>
                </div>

                <div x-ref="scrollArea" class="cm-scroll max-h-[55vh] min-h-[8rem] overflow-y-auto">
                    <template x-if="comments.length === 0">
                        <div class="flex flex-col items-center justify-center text-center px-4 sm:px-6 py-14">
                            <svg class="w-9 h-9 text-gray-300 mb-2" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.86 9.86 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" /></svg>
                            <p class="text-sm text-gray-400">No comments yet.</p>
                        </div>
                    </template>

                    <template x-for="comment in comments" :key="comment.id">
                        {{-- Desktop: a clean list. Phones: chat bubbles (yours on the right in green, theirs on the left). --}}
                        <div class="cm flex gap-3 px-4 sm:px-6 py-4 border-b border-gray-50 last:border-0"
                             :class="comment.is_mine ? 'cm--mine bg-green-50/30' : 'cm--theirs'">
                            {{-- Profile photo when the person has one, otherwise their initials --}}
                            <template x-if="comment.author_avatar">
                                <img :src="comment.author_avatar" :alt="comment.author_name" class="cm__avatar w-9 h-9 rounded-full object-cover shrink-0">
                            </template>
                            <template x-if="!comment.author_avatar">
                                <div class="cm__avatar w-9 h-9 rounded-full flex items-center justify-center text-white text-xs font-bold shrink-0"
                                     :style="`background-color: ${comment.is_it ? '#1a6b3c' : '#6b7280'}`"
                                     x-text="initials(comment.author_name)"></div>
                            </template>
                            <div class="cm__main min-w-0 flex-1">
                                <div class="cm__head flex items-center gap-2 flex-wrap">
                                    <span class="cm__name text-sm font-semibold text-gray-800" x-text="comment.author_name"></span>
                                    <span class="cm__role px-1.5 py-0.5 rounded text-[10px] font-medium uppercase tracking-wide"
                                          :class="comment.is_it ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500'"
                                          x-text="comment.is_it ? 'IT Support' : 'Requester'"></span>
                                    <span class="cm__time text-xs text-gray-400" x-text="formatDateTime(comment.created_at)"></span>
                                </div>
                                <p class="cm__body text-sm text-gray-700 mt-1 whitespace-pre-line break-words leading-relaxed" x-show="comment.body" x-text="comment.body"></p>
                                {{-- Screenshots / photos sent with the message: click to view full size --}}
                                <div class="cm-imgs" :class="comment.images.length === 1 && 'cm-imgs--one'" x-show="comment.images && comment.images.length">
                                    <template x-for="(img, i) in comment.images" :key="img.url">
                                        <button type="button" class="cm-img" @click="openImage(comment.images, i)" :aria-label="'View image ' + img.name">
                                            <img :src="img.url" :alt="img.name" loading="lazy">
                                        </button>
                                    </template>
                                </div>
                                <span class="cm__time-m" x-text="formatShort(comment.created_at)"></span>
                            </div>
                        </div>
                    </template>
                </div>

                <div data-live="composer" data-hash="{{ $ticket->threadHash() }}">
                    @include('tickets.partials.live-composer')
                </div>

                {{-- Full-size viewer for the pictures in the conversation --}}
                <template x-teleport="body">
                    <div x-show="lightbox" x-cloak x-transition.opacity.duration.150ms class="cm-lb" role="dialog" aria-modal="true" aria-label="Image viewer"
                         @click.self="closeImage()"
                         @keydown.window.escape="closeImage()"
                         @keydown.window.arrow-left="lightbox && stepImage(-1)"
                         @keydown.window.arrow-right="lightbox && stepImage(1)">
                        <template x-if="lightbox">
                            <img :src="lightbox.images[lightbox.index].url" :alt="lightbox.images[lightbox.index].name">
                        </template>
                        <button type="button" class="cm-lb__btn cm-lb__close" @click="closeImage()" aria-label="Close">&times;</button>
                        <button type="button" class="cm-lb__btn cm-lb__prev" x-show="lightbox && lightbox.images.length > 1" @click="stepImage(-1)" aria-label="Previous image">&lsaquo;</button>
                        <button type="button" class="cm-lb__btn cm-lb__next" x-show="lightbox && lightbox.images.length > 1" @click="stepImage(1)" aria-label="Next image">&rsaquo;</button>
                        <template x-if="lightbox">
                            <a class="cm-lb__open" :href="lightbox.images[lightbox.index].url" target="_blank" rel="noopener">Open original</a>
                        </template>
                    </div>
                </template>
            </div>
            </div>
        </div>

        <script>
            // Real-time refresh: every few seconds ask the server whether the ticket panel or the
            // comment box changed (e.g. IT resolved / closed / reassigned)
            // and swap in only the parts that did. Comment drafts and the chat are never touched.
            (function () {
                const url = @json(route('tickets.live', $ticket));
                const INTERVAL = 4000;
                let busy = false;

                function flash(el) {
                    el.classList.add('ring-2', 'ring-emerald-300', 'rounded-xl', 'transition');
                    setTimeout(() => el.classList.remove('ring-2', 'ring-emerald-300'), 2200);
                }

                async function refresh() {
                    if (document.hidden || busy) return;
                    busy = true;

                    try {
                        const params = new URLSearchParams();
                        document.querySelectorAll('[data-live]').forEach(el => {
                            params.append(`h[${el.dataset.live}]`, el.dataset.hash);
                        });

                        const res = await fetch(`${url}?${params}`, {
                            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                            credentials: 'same-origin',
                        });
                        if (!res.ok) return;

                        const data = await res.json();
                        Object.entries(data.regions || {}).forEach(([name, region]) => {
                            const el = document.querySelector(`[data-live="${name}"]`);
                            if (!el) return;
                            el.innerHTML = region.html;
                            el.dataset.hash = region.hash;
                            if (name === 'ticket') Array.from(el.children).forEach(flash);
                        });
                    } catch (e) {
                        // A missed poll (network blip, expired session) just retries next tick.
                    } finally {
                        busy = false;
                    }
                }

                setInterval(refresh, INTERVAL);
                document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
            })();
        </script>

        <style>
            /* ---- Pictures in comments: preview strip, paperclip, thread thumbnails, full-size viewer ---- */
            .cm-att-strip { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-bottom: 10px; }
            .cm-att { position: relative; width: 64px; height: 64px; border-radius: 10px; overflow: hidden; border: 1px solid #d1d5db; background: #fff; }
            .cm-att img { display: block; width: 100%; height: 100%; object-fit: cover; }
            .cm-att__x { position: absolute; top: 3px; right: 3px; width: 20px; height: 20px; padding: 0; border: 0; border-radius: 9999px; background: rgba(17, 24, 39, .78); color: #fff; font-size: 15px; line-height: 1; cursor: pointer; display: flex; align-items: center; justify-content: center; }
            .cm-att__x:hover { background: #b91c1c; }
            .cm-att-count { margin-left: 2px; font-size: 12px; color: #6b7280; }
            .cm-att-error { margin: 0 0 10px; padding: 8px 12px; border-radius: 10px; background: #fef2f2; color: #b91c1c; font-size: 13px; line-height: 1.4; }
            .cm-composer--drag { outline: 2px dashed #1a6b3c; outline-offset: -6px; background: #f0fdf4 !important; }
            .cm-attach { display: inline-flex; align-items: center; justify-content: center; gap: 6px; padding: 7px 12px; border-radius: 10px; border: 1px solid #d1d5db; background: #fff; color: #374151; font-size: 13px; font-weight: 600; cursor: pointer; }
            .cm-attach:hover:not(:disabled) { background: #f3f4f6; }
            .cm-attach:disabled { opacity: .5; cursor: not-allowed; }
            .cm-attach svg { width: 16px; height: 16px; flex: none; }
            .cm-quick { display: inline-flex; align-items: center; gap: 6px; margin: 0 0 10px; padding: 5px 12px; border-radius: 9999px; border: 1px solid #bbf7d0; background: #f0fdf4; color: #166534; font-size: 12.5px; font-weight: 600; cursor: pointer; }
            .cm-quick:hover { background: #dcfce7; }

            .cm-imgs { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 8px; }
            .cm-img { display: block; padding: 0; border: 1px solid rgba(0, 0, 0, .12); border-radius: 10px; overflow: hidden; background: #f3f4f6; cursor: zoom-in; }
            .cm-img img { display: block; width: 112px; height: 112px; object-fit: cover; transition: opacity .12s; }
            .cm-img:hover img { opacity: .9; }
            .cm-imgs--one .cm-img { max-width: 100%; }
            .cm-imgs--one .cm-img img { width: auto; height: auto; max-width: min(320px, calc(100vw - 7rem)); max-height: 220px; }

            .cm-lb { position: fixed; inset: 0; z-index: 100; display: flex; align-items: center; justify-content: center; padding: 56px 16px 48px; background: rgba(10, 15, 20, .9); }
            .cm-lb img { display: block; max-width: 100%; max-height: 100%; border-radius: 8px; box-shadow: 0 20px 50px rgba(0, 0, 0, .5); }
            .cm-lb__btn { position: absolute; width: 44px; height: 44px; border: 0; border-radius: 9999px; background: rgba(255, 255, 255, .14); color: #fff; font-size: 30px; line-height: 1; cursor: pointer; display: flex; align-items: center; justify-content: center; }
            .cm-lb__btn:hover { background: rgba(255, 255, 255, .26); }
            .cm-lb__close { top: 10px; right: 12px; font-size: 28px; }
            .cm-lb__prev { left: 12px; top: 50%; transform: translateY(-50%); }
            .cm-lb__next { right: 12px; top: 50%; transform: translateY(-50%); }
            .cm-lb__open { position: absolute; bottom: 14px; left: 50%; transform: translateX(-50%); color: #e5e7eb; font-size: 13px; text-decoration: underline; }

            html.dark .cm-att { border-color: #2a3542; background: #171e26; }
            html.dark .cm-att-count { color: #9aa8b8; }
            html.dark .cm-att-error { background: #3a1d22; color: #fca5a5; }
            html.dark .cm-composer--drag { background: #12261b !important; outline-color: #34c782; }
            html.dark .cm-attach { border-color: #2a3542; background: #1b232c; color: #d5dce5; }
            html.dark .cm-attach:hover:not(:disabled) { background: #212c38; }
            html.dark .cm-quick { border-color: #1f5c3a; background: #12261b; color: #7ee2ae; }
            html.dark .cm-quick:hover { background: #17331f; }
            html.dark .cm-img { border-color: #2a3542; background: #1b232c; }
        </style>

        <script>
            function ticketComments({ ticketId, pollUrl, sendUrl, currentUserId, latestId, initialComments }) {
                return {
                    comments: initialComments,
                    latestId: latestId,
                    draft: '',
                    sending: false,
                    pollTimer: null,
                    files: [],          // pictures waiting to be sent: { id, file, name, url }
                    fileSeq: 0,
                    error: '',
                    dragging: false,
                    lightbox: null,     // { images, index } while a picture is open full size

                    get canSend() { return !this.sending && (this.draft.trim() !== '' || this.files.length > 0); },

                    init() {
                        this.pollTimer = setInterval(() => this.poll(), 4000);
                        window.addEventListener('beforeunload', () => clearInterval(this.pollTimer));
                    },

                    initials(name) {
                        // First + last name (skips the middle initial): "David V. Villondo" -> "DV"
                        const parts = name.trim().split(/\s+/).filter(Boolean);
                        const picked = parts.length > 1 ? [parts[0], parts[parts.length - 1]] : parts;
                        return picked.map(p => p[0]).join('').toUpperCase();
                    },

                    formatDateTime(iso) {
                        const d = new Date(iso);
                        return d.toLocaleDateString([], { month: 'short', day: 'numeric' }) + ' at ' + d.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
                    },

                    // "2:08 PM" for today, "Nov 10, 2:08 PM" for older (compact, used inside chat bubbles on phones)
                    formatShort(iso) {
                        const d = new Date(iso), t = d.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
                        return d.toDateString() === new Date().toDateString()
                            ? t
                            : d.toLocaleDateString([], { month: 'short', day: 'numeric' }) + ', ' + t;
                    },

                    // ---- Pictures: paperclip, paste (Ctrl+V), drag and drop ----------------------------------
                    pickFiles(e) { this.addFiles(e.target.files); e.target.value = ''; },

                    onPaste(e) {
                        const files = Array.from(e.clipboardData?.files || []).filter(f => f.type.startsWith('image/'));
                        if (!files.length || e.clipboardData.getData('text')) return;   // plain text paste: leave it alone
                        e.preventDefault();
                        const stamp = new Date().toISOString().slice(0, 19).replace(/[-:T]/g, '');
                        this.addFiles(files.map((f, i) => new File([f], `screenshot-${stamp}${files.length > 1 ? '-' + (i + 1) : ''}.${(f.type.split('/')[1] || 'png').replace('jpeg', 'jpg')}`, { type: f.type })));
                    },

                    onDrop(e) {
                        this.dragging = false;
                        this.addFiles(e.dataTransfer?.files || []);
                    },

                    async addFiles(list) {
                        this.error = '';
                        const allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
                        for (const original of Array.from(list)) {
                            if (!allowed.includes(original.type)) { this.error = 'Only JPG, PNG, GIF or WebP pictures can be attached.'; continue; }
                            if (this.files.length >= 4) { this.error = 'You can send up to 4 images at a time.'; break; }
                            const file = await this.shrink(original);
                            if (file.size > 10 * 1024 * 1024) { this.error = `"${original.name}" is larger than 10 MB.`; continue; }
                            this.files.push({ id: ++this.fileSeq, file, name: original.name, url: URL.createObjectURL(file) });
                        }
                    },

                    // Big phone photos and 4K screenshots are scaled down before upload: faster, and far less likely
                    // to hit the server's upload limit. Small pictures and GIFs are sent untouched.
                    async shrink(file) {
                        if (file.type === 'image/gif') return file;
                        try {
                            const bmp = await createImageBitmap(file);
                            const scale = Math.min(1, 2400 / Math.max(bmp.width, bmp.height));
                            if (scale === 1 && file.size <= 2.5 * 1024 * 1024) { bmp.close?.(); return file; }
                            const canvas = document.createElement('canvas');
                            canvas.width = Math.round(bmp.width * scale);
                            canvas.height = Math.round(bmp.height * scale);
                            canvas.getContext('2d').drawImage(bmp, 0, 0, canvas.width, canvas.height);
                            bmp.close?.();
                            const type = file.type === 'image/png' ? 'image/png' : 'image/jpeg';
                            const blob = await new Promise(resolve => canvas.toBlob(resolve, type, 0.86));
                            if (!blob || blob.size >= file.size) return file;
                            return new File([blob], file.name.replace(/\.[^.]+$/, '') + (type === 'image/png' ? '.png' : '.jpg'), { type });
                        } catch (e) {
                            return file;
                        }
                    },

                    removeFile(id) {
                        const f = this.files.find(x => x.id === id);
                        if (f) URL.revokeObjectURL(f.url);
                        this.files = this.files.filter(x => x.id !== id);
                        this.error = '';
                    },

                    clearFiles() {
                        this.files.forEach(f => URL.revokeObjectURL(f.url));
                        this.files = [];
                    },

                    // IT only: one tap writes the "please send a screenshot" request, ready to edit and send
                    askForScreenshot() {
                        this.draft = 'Could you please send a screenshot of the problem? You can paste it here with Ctrl+V, or tap the paperclip to choose a picture.';
                        this.$nextTick(() => { this.autosize(this.$refs.input); this.$refs.input?.focus(); });
                    },

                    // ---- Full-size viewer ----------------------------------------------------------------------
                    openImage(images, index) { this.lightbox = { images, index }; },
                    closeImage() { this.lightbox = null; },
                    stepImage(n) {
                        if (!this.lightbox) return;
                        const len = this.lightbox.images.length;
                        this.lightbox.index = (this.lightbox.index + n + len) % len;
                    },

                    // Grow the message box with what is typed (max ~6 lines), shrink back after sending
                    autosize(el) {
                        if (!el) return;
                        el.style.height = 'auto';
                        el.style.height = Math.min(el.scrollHeight + 2, 160) + 'px';
                    },

                    // Keep the newest comment in view after you post
                    scrollToLatest() {
                        const a = this.$refs.scrollArea;
                        if (!a) return;
                        if (a.scrollHeight > a.clientHeight + 1) { a.scrollTop = a.scrollHeight; }
                        else if (a.lastElementChild) { a.lastElementChild.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); }
                    },

                    async poll() {
                        try {
                            const res = await fetch(`${pollUrl}?since_id=${this.latestId}`, {
                                headers: { 'Accept': 'application/json' },
                            });
                            if (!res.ok) return;
                            const data = await res.json();

                            if (data.messages && data.messages.length > 0) {
                                const existingIds = new Set(this.comments.map(c => c.id));
                                data.messages.forEach(m => {
                                    if (!existingIds.has(m.id)) {
                                        this.comments.push({
                                            id: m.id,
                                            body: m.body,
                                            images: m.images || [],
                                            author_name: m.author_name,
                                            author_avatar: m.author_avatar,
                                            author_id: m.author_id,
                                            is_mine: m.is_mine,
                                            is_it: m.is_it,
                                            created_at: m.created_at,
                                        });
                                    }
                                });
                            }
                            this.latestId = data.latest_id ?? this.latestId;
                        } catch (e) {
                            // Silently retry on the next interval — no need to alarm the user
                            // over a single missed poll (e.g. brief network blip).
                        }
                    },

                    async send() {
                        const body = this.draft.trim();
                        if ((body === '' && this.files.length === 0) || this.sending) return;

                        this.sending = true;
                        this.error = '';

                        try {
                            // Multipart so the pictures can travel with the text
                            const form = new FormData();
                            form.append('body', body);
                            this.files.forEach(f => form.append('images[]', f.file, f.file.name));

                            const res = await fetch(sendUrl, {
                                method: 'POST',
                                headers: {
                                    'Accept': 'application/json',
                                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '{{ csrf_token() }}',
                                },
                                body: form,
                            });

                            if (res.ok) {
                                const data = await res.json();
                                if (!this.comments.some(c => c.id === data.comment.id)) {
                                    this.comments.push({
                                        id: data.comment.id,
                                        body: data.comment.body,
                                        images: data.comment.images || [],
                                        author_name: data.comment.author_name,
                                        author_avatar: data.comment.author_avatar,
                                        author_id: data.comment.author_id,
                                        is_mine: true,
                                        is_it: {{ auth()->user()->isStaff() ? 'false' : 'true' }},
                                        created_at: data.comment.created_at,
                                    });
                                }
                                this.latestId = Math.max(this.latestId, data.comment.id);
                                this.draft = '';
                                this.clearFiles();
                                this.$nextTick(() => { this.autosize(this.$refs.input); this.scrollToLatest(); });
                            } else {
                                // Keep the text and pictures in the box so nothing is lost, and say what went wrong
                                const data = await res.json().catch(() => ({}));
                                const first = data.errors ? Object.values(data.errors)[0]?.[0] : null;
                                this.error = first
                                    || (res.status === 413 ? 'Those images are too large for the server. Try fewer or smaller images.'
                                    : res.status === 419 ? 'Your session expired. Refresh the page, then send again.'
                                    : (data.message || 'Could not send your message. Please try again.'));
                            }
                        } catch (e) {
                            this.error = 'Could not send. Check your connection and try again. Your message and images are still here.';
                        } finally {
                            this.sending = false;
                            this.$refs.input?.focus();
                        }
                    },
                };
            }
        </script>
    </div>
</x-app-layout>
