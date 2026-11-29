<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Meeting spaces</h2>
            <span class="sp-role" title="You can see and manage the rooms of every branch">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2l8 4v6c0 5-3.5 8.5-8 10-4.5-1.5-8-5-8-10V6l8-4z"/><path d="M9 12l2 2 4-4"/></svg>
                System Administrator
            </span>
        </div>
    </x-slot>

    <link rel="stylesheet" href="{{ asset('css/meetings.css') }}?v={{ @filemtime(public_path('css/meetings.css')) }}">

    @php
        $zoomSpaces = $spaces->where('type', 'zoom');
        $roomsByBranch = $spaces->where('type', 'room')->groupBy('branch');
        $knownCodes = collect($branches)->keys();
        // Rooms whose branch was removed from Organization still show up, under "Other".
        $orphanCodes = $roomsByBranch->keys()->reject(fn ($c) => $knownCodes->contains($c));
        $payload = $spaces->mapWithKeys(fn ($s) => [$s->id => [
            'id' => $s->id, 'name' => $s->name, 'type' => $s->type, 'branch' => $s->branch ?? '',
            'bookable_by' => $s->bookable_by ?: 'branch', 'capacity' => $s->capacity, 'concurrent' => $s->concurrent,
            'max_minutes' => $s->max_minutes, 'buffer_minutes' => $s->buffer_minutes, 'location' => $s->location,
            'description' => $s->description, 'color' => $s->color ?: '#1a6b3c', 'is_active' => (bool) $s->is_active,
            'meetings_count' => $s->meetings_count,
        ]]);
        $blank = ['id' => null, 'name' => '', 'type' => 'room', 'branch' => (string) ($knownCodes->first() ?? ''), 'bookable_by' => 'branch',
            'capacity' => null, 'concurrent' => 1, 'max_minutes' => 120, 'buffer_minutes' => 0, 'location' => '', 'description' => '',
            'color' => '#1a6b3c', 'is_active' => true];
        $oldForm = old('name') !== null || old('type') !== null ? array_merge($blank, [
            'id' => old('_space_id') ?: null, 'name' => old('name', ''), 'type' => old('type', 'room'), 'branch' => old('branch', ''),
            'bookable_by' => old('bookable_by', 'branch'), 'capacity' => old('capacity'), 'concurrent' => old('concurrent', 1),
            'max_minutes' => old('max_minutes'), 'buffer_minutes' => old('buffer_minutes', 0), 'location' => old('location', ''),
            'description' => old('description', ''), 'color' => old('color', '#1a6b3c'), 'is_active' => (bool) old('is_active', true),
        ]) : null;
        $activeCount = $spaces->where('is_active', true)->count();
        $bookings = $spaces->sum('meetings_count');
        $iconRoom = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21h18M5 21V7l7-4 7 4v14M9 21v-5h6v5M9 10h.01M15 10h.01"/></svg>';
        $iconZoom = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="6" width="13" height="12" rx="2"/><path d="M15 10l6-3v10l-6-3z"/></svg>';
    @endphp

    <div class="mt-scope" x-data="spacesAdmin(@js($payload), @js($blank), @js($oldForm), @js(route('admin.meeting-spaces.store')), @js(url('/admin/meeting-spaces/__ID__')))" @keydown.escape.window="close()">
    <div class="py-8 max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        @if(session('status'))<div class="mt-flash mt-flash--ok">{{ session('status') }}</div>@endif
        @if($errors->any())<div class="mt-flash mt-flash--err">{{ $errors->first() }}</div>@endif

        {{-- Intro + primary action --}}
        <div class="sp-intro">
            <div>
                <p class="sp-intro__title">Zoom and rooms across all branches</p>
                <p class="sp-intro__sub">As System Administrator you see every branch here. Anything you add or switch off updates the Meetings calendar straight away.</p>
            </div>
            <button type="button" class="mt-btn mt-btn--primary" @click="openNew()">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
                Add space
            </button>
        </div>

        {{-- Overview --}}
        <div class="sp-stats">
            <div class="sp-stat"><b>{{ $spaces->count() }}</b><span>Total spaces</span></div>
            <div class="sp-stat"><b>{{ $roomsByBranch->flatten()->count() }}</b><span>Rooms</span></div>
            <div class="sp-stat"><b>{{ $knownCodes->count() }}</b><span>{{ \Illuminate\Support\Str::plural('Branch', $knownCodes->count()) }}</span></div>
            <div class="sp-stat"><b>{{ $activeCount }}<small>/{{ $spaces->count() }}</small></b><span>Open for booking</span></div>
            <div class="sp-stat"><b>{{ $bookings }}</b><span>Bookings so far</span></div>
        </div>

        {{-- Branch filter --}}
        <div class="sp-tabs" role="tablist" aria-label="Filter by branch">
            <button type="button" role="tab" :class="{ 'is-on': filter === 'all' }" @click="filter = 'all'">All branches</button>
            @if($zoomSpaces->isNotEmpty())<button type="button" role="tab" :class="{ 'is-on': filter === 'online' }" @click="filter = 'online'">Online</button>@endif
            @foreach($branches as $code => $bname)
                <button type="button" role="tab" :class="{ 'is-on': filter === '{{ $code }}' }" @click="filter = '{{ $code }}'">{{ $bname }}
                    <i>{{ ($roomsByBranch[$code] ?? collect())->count() }}</i></button>
            @endforeach
        </div>

        {{-- Online --}}
        @if($zoomSpaces->isNotEmpty())
            <section x-show="filter === 'all' || filter === 'online'" class="sp-sec">
                <header class="sp-sec__head"><h3>Online</h3><span>Shared by every branch</span></header>
                <div class="sp-grid">
                    @foreach($zoomSpaces as $space) @include('admin.meeting-spaces._card', ['space' => $space, 'icon' => $iconZoom]) @endforeach
                </div>
            </section>
        @endif

        {{-- One section per branch --}}
        @foreach($branches as $code => $bname)
            @php $rooms = $roomsByBranch[$code] ?? collect(); @endphp
            <section x-show="filter === 'all' || filter === '{{ $code }}'" class="sp-sec">
                <header class="sp-sec__head">
                    <h3>{{ $bname }}</h3><span>{{ $rooms->count() }} {{ \Illuminate\Support\Str::plural('room', $rooms->count()) }}</span>
                    <button type="button" class="mt-btn mt-btn--sm sp-sec__add" @click="openNew('{{ $code }}')">+ Add room</button>
                </header>
                @if($rooms->isEmpty())
                    <div class="mt-empty">No rooms in {{ $bname }} yet. <button type="button" class="mt-link" @click="openNew('{{ $code }}')">Add the first room</button></div>
                @else
                    <div class="sp-grid">
                        @foreach($rooms as $space) @include('admin.meeting-spaces._card', ['space' => $space, 'icon' => $iconRoom]) @endforeach
                    </div>
                @endif
            </section>
        @endforeach

        @foreach($orphanCodes as $code)
            <section x-show="filter === 'all'" class="sp-sec">
                <header class="sp-sec__head"><h3>{{ $code ?: 'No branch' }}</h3><span>Branch no longer in Organization</span></header>
                <div class="sp-grid">
                    @foreach($roomsByBranch[$code] as $space) @include('admin.meeting-spaces._card', ['space' => $space, 'icon' => $iconRoom]) @endforeach
                </div>
            </section>
        @endforeach
    </div>

    {{-- Add / edit drawer --}}
    <div class="sp-modal" x-show="open" x-cloak x-transition.opacity>
        <div class="sp-modal__backdrop" @click="close()"></div>
        <form method="POST" :action="form.id ? updateUrl.replace('__ID__', form.id) : storeUrl" class="sp-modal__panel" @click.stop>
            @csrf
            <input type="hidden" name="_method" value="PUT" :disabled="!form.id">
            <input type="hidden" name="_space_id" :value="form.id">
            <header class="sp-modal__head">
                <div>
                    <h3 x-text="form.id ? 'Edit ' + form.name : 'Add a space'"></h3>
                    <p x-text="form.id ? 'Changes apply to the Meetings calendar immediately.' : 'It appears on the Meetings calendar as soon as you save.'"></p>
                </div>
                <button type="button" class="mt-iconbtn" @click="close()" aria-label="Close">✕</button>
            </header>

            <div class="sp-modal__body">
                <p class="sp-group">Basics</p>
                <div class="mt-sp-grid">
                    <div class="mt-field"><label class="mt-label" for="f-name">Name</label>
                        <input id="f-name" class="mt-input" type="text" name="name" maxlength="80" x-model="form.name" placeholder="e.g. Training Room" required></div>
                    <div class="mt-field"><label class="mt-label" for="f-type">Type</label>
                        <select id="f-type" class="mt-select" name="type" x-model="form.type">
                            @foreach(\App\Models\MeetingSpace::TYPES as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                        </select></div>
                    <div class="mt-field" x-show="form.type === 'room'"><label class="mt-label" for="f-branch">Branch</label>
                        <select id="f-branch" class="mt-select" name="branch" x-model="form.branch" :disabled="form.type !== 'room'">
                            <option value="">Choose a branch…</option>
                            @foreach($branches as $code => $bname)<option value="{{ $code }}">{{ $bname }}</option>@endforeach
                        </select>
                        <p class="mt-hint">New branches are added under Organization.</p></div>
                    <div class="mt-field" x-show="form.type === 'room'"><label class="mt-label" for="f-by">Who can book it?</label>
                        <select id="f-by" class="mt-select" name="bookable_by" x-model="form.bookable_by" :disabled="form.type !== 'room'">
                            @foreach(\App\Models\MeetingSpace::BOOKABLE_BY as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                        </select>
                        <p class="mt-hint">System Administrators and IT Support can always book every room.</p></div>
                </div>

                <p class="sp-group">Capacity and limits</p>
                <div class="mt-sp-grid">
                    <div class="mt-field" x-show="form.type === 'room'"><label class="mt-label" for="f-cap">Seats</label>
                        <input id="f-cap" class="mt-input" type="number" min="1" max="1000" name="capacity" x-model="form.capacity" placeholder="e.g. 12"></div>
                    <div class="mt-field"><label class="mt-label" for="f-conc">Meetings at the same time</label>
                        <input id="f-conc" class="mt-input" type="number" min="1" max="50" name="concurrent" x-model="form.concurrent" required>
                        <p class="mt-hint" x-text="form.type === 'zoom' ? 'How many Zoom accounts you can use at once.' : 'Leave at 1 for a room.'"></p></div>
                    <div class="mt-field"><label class="mt-label" for="f-max">Longest booking (min)</label>
                        <input id="f-max" class="mt-input" type="number" min="15" max="480" name="max_minutes" x-model="form.max_minutes" placeholder="No limit">
                        <p class="mt-hint">Stops one meeting taking the whole day.</p></div>
                    <div class="mt-field"><label class="mt-label" for="f-buf">Gap after each meeting (min)</label>
                        <input id="f-buf" class="mt-input" type="number" min="0" max="60" name="buffer_minutes" x-model="form.buffer_minutes" required>
                        <p class="mt-hint">For set-up or overruns. Zoom: 10 to 15 works well.</p></div>
                </div>

                <p class="sp-group">Details for staff</p>
                <div class="mt-sp-grid">
                    <div class="mt-field" x-show="form.type === 'room'"><label class="mt-label" for="f-loc">Where is it?</label>
                        <input id="f-loc" class="mt-input" type="text" name="location" maxlength="120" x-model="form.location" placeholder="e.g. 2nd floor, main office"></div>
                    <div class="mt-field"><label class="mt-label" for="f-color">Calendar colour</label>
                        <div class="sp-color"><input id="f-color" type="color" name="color" x-model="form.color"><code x-text="form.color"></code></div></div>
                </div>
                <div class="mt-field"><label class="mt-label" for="f-desc">Note for staff</label>
                    <input id="f-desc" class="mt-input" type="text" name="description" maxlength="255" x-model="form.description" placeholder="e.g. Projector and video-conference camera"></div>

                <label class="sp-switch" x-show="form.id">
                    <input type="checkbox" name="is_active" value="1" x-model="form.is_active">
                    <span class="sp-switch__track"><i></i></span>
                    <span><b>Open for booking</b><small>Turn off to hide it from staff without deleting it.</small></span>
                </label>
            </div>

            <footer class="sp-modal__foot">
                <button type="button" class="mt-btn" @click="close()">Cancel</button>
                <button type="submit" class="mt-btn mt-btn--primary" x-text="form.id ? 'Save changes' : 'Add space'"></button>
            </footer>
        </form>
    </div>
    </div>

    <script>
        function spacesAdmin(spaces, blank, oldForm, storeUrl, updateUrl) {
            return {
                spaces, blank, storeUrl, updateUrl, filter: 'all',
                open: !!oldForm, form: oldForm || { ...blank },
                openNew(branch) { this.form = { ...this.blank, branch: branch || this.blank.branch }; this.open = true; this.$nextTick(() => document.getElementById('f-name')?.focus()); },
                openEdit(id) { this.form = { ...this.spaces[id] }; this.open = true; },
                close() { this.open = false; },
            };
        }
    </script>
</x-app-layout>
