{{--
    Shown at the top of a ticket that was created by an IT Supplies request.
    Included from tickets/partials/live-ticket.blade.php; renders nothing for any other ticket.
--}}
@php
    $requestRows = \App\Models\SupplyRequest::with(['supply', 'issuer:id,name', 'approver:id,name'])->where('ticket_id', $ticket->id)->orderBy('id')->get();
    $supplyRequest = $requestRows->first();
@endphp

{{-- A request for several items (e.g. all four printer inks) shares one ticket: list every item and its own state. --}}
@if($requestRows->count() > 1)
    @php
        $viewer = auth()->user();
        $isIt = $viewer->isItSupport() || $viewer->isAdmin();
        $states = $requestRows->map->display_status;
        $overall = $states->contains('short') ? 'short' : ($states->every(fn ($s) => $s === 'issued') ? 'issued' : ($states->every(fn ($s) => $s === 'cancelled') ? 'cancelled' : 'pending'));
        $total = $requestRows->count();
        $issuedCount = $states->filter(fn ($s) => $s === 'issued')->count();
        $headline = [
            'pending' => 'Waiting for IT Support',
            'issued' => 'All items issued',
            'short' => 'Needs attention',
            'cancelled' => 'Cancelled',
        ][$overall];
    @endphp
    <link rel="stylesheet" href="{{ asset('css/supply-ticket-panel.css') }}?v={{ @filemtime(public_path('css/supply-ticket-panel.css')) }}">

    <section class="stp stp--{{ $overall }}" aria-label="Supply request">
        <header class="stp-head">
            <span class="stp-badge" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 7.5l-9-5.25L3 7.5m18 0l-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9"/></svg>
            </span>
            <div class="stp-headtext">
                <h3 class="stp-title">Supply request <span class="stp-count">{{ $total }} items</span></h3>
                <p class="stp-meta">Needed for <strong>{{ $supplyRequest->purpose }}</strong></p>
                @if($supplyRequest->approver)
                    <p class="stp-meta">Approved by <strong>{{ $supplyRequest->approver->name }}</strong>@if($supplyRequest->approved_at) · {{ $supplyRequest->approved_at->format('M j, Y g:i A') }}@endif</p>
                @endif
            </div>
            <div class="stp-state">
                <span class="stp-state__label">{{ $headline }}</span>
                <span class="stp-state__count">{{ $issuedCount }} of {{ $total }} issued</span>
            </div>
        </header>

        <div class="stp-bar" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $total }}" aria-valuenow="{{ $issuedCount }}">
            <span style="width: {{ $total ? round($issuedCount / $total * 100) : 0 }}%"></span>
        </div>

        <ul class="stp-list">
            @foreach($requestRows as $row)
                @continue(! $row->supply)
                @php $rowState = $row->display_status; @endphp
                <li class="stp-row">
                    <x-supply-image :supply="$row->supply" size="sm" />
                    <div class="stp-row__body">
                        <a href="{{ route('supplies.show', $row->supply) }}" class="stp-row__name">{{ $row->supply->name }}</a>
                        <p class="stp-row__sub">
                            <span class="stp-code">{{ $row->supply->code }}</span>
                            <span>{{ number_format($row->quantity) }} {{ $row->supply->unit }}</span>
                            @if($rowState === 'pending' && $isIt)
                                <span>{{ number_format($row->supply->quantity) }} on hand</span>
                                @if($row->supply->quantity < $row->quantity)
                                    <span class="stp-warn">Not enough, restock first</span>
                                @endif
                            @elseif($rowState === 'short')
                                <span class="stp-warn">{{ $row->note ?: 'Not enough stock' }}</span>
                            @endif
                        </p>
                    </div>
                    <span class="stp-pill stp-pill--{{ $rowState }}">{{ $row->status_label }}</span>
                </li>
            @endforeach
        </ul>

        <p class="stp-foot">
            @if($overall === 'pending')
                @if($isIt)
                    The stock of <strong>every item is taken out automatically when you mark this ticket Resolved</strong>.
                @else
                    IT Support will prepare these items. Your stock is updated once they mark the ticket Resolved.
                @endif
            @elseif($overall === 'issued')
                All items issued @if($supplyRequest->issued_at) on {{ $supplyRequest->issued_at->format('M j, Y g:i A') }}@endif @if($supplyRequest->issuer) by {{ $supplyRequest->issuer->name }}@endif. Stock has been updated.
            @elseif($overall === 'short')
                Some items could not be deducted. Record them with Stock Out once handed over.
            @else
                Cancelled with the ticket. Nothing was deducted and the reserved stock is free again.
            @endif
        </p>
    </section>
@elseif($supplyRequest && $supplyRequest->supply)
    @php
        $viewer = auth()->user();
        $isIt = $viewer->isItSupport() || $viewer->isAdmin();
        $supply = $supplyRequest->supply;
        $state = $supplyRequest->display_status;   // pending | issued | short | cancelled
        $tone = [
            'pending' => ['border-sky-200', 'bg-sky-50/60', 'bg-sky-100 text-sky-700', 'text-sky-900'],
            'issued' => ['border-emerald-200', 'bg-emerald-50/60', 'bg-emerald-100 text-emerald-700', 'text-emerald-900'],
            'short' => ['border-orange-200', 'bg-orange-50/70', 'bg-orange-100 text-orange-700', 'text-orange-900'],
            'cancelled' => ['border-gray-200', 'bg-gray-50', 'bg-gray-100 text-gray-500', 'text-gray-700'],
        ][$state];
        $notEnough = $state === 'pending' && $supply->quantity < $supplyRequest->quantity;
    @endphp

    <div class="rounded-xl border {{ $tone[0] }} {{ $tone[1] }} px-4 sm:px-6 py-4 flex items-start gap-3">
        <x-supply-image :supply="$supply" size="md" />
        <div class="min-w-0 text-sm">
            <p class="font-semibold {{ $tone[3] }}">
                Supply request · {{ number_format($supplyRequest->quantity) }} {{ $supply->unit }} of
                <a href="{{ route('supplies.show', $supply) }}" class="underline decoration-dotted underline-offset-2 hover:decoration-solid">{{ $supply->name }}</a>
            </p>
            <p class="text-xs text-gray-500 mt-0.5">Needed for: {{ $supplyRequest->purpose }}</p>
            @if($supplyRequest->approver)
                <p class="text-xs text-gray-500 mt-0.5">Approved by {{ $supplyRequest->approver->name }}@if($supplyRequest->approved_at) on {{ $supplyRequest->approved_at->format('M j, Y g:i A') }}@endif</p>
            @endif

            <p class="mt-2 text-xs {{ $tone[3] }}">
                @if($state === 'pending')
                    @if($isIt)
                        The stock is taken out <strong>automatically when you mark this ticket Resolved</strong>.
                        On hand now: {{ number_format($supply->quantity) }} {{ $supply->unit }}.
                    @else
                        IT Support will prepare this. Your stock is updated once they mark the ticket Resolved.
                    @endif
                @elseif($state === 'issued')
                    ✓ {{ number_format($supplyRequest->quantity) }} {{ $supply->unit }} issued
                    @if($supplyRequest->issued_at) on {{ $supplyRequest->issued_at->format('M j, Y g:i A') }} @endif
                    @if($supplyRequest->issuer) by {{ $supplyRequest->issuer->name }} @endif
                    — stock has been updated.
                @elseif($state === 'short')
                    Not deducted — {{ $supplyRequest->note ?: 'there was not enough stock.' }}
                    @if($isIt) Record it with <a href="{{ route('supplies.show', [$supply, 'adjust' => 'out']) }}" class="font-semibold underline">Stock Out</a> once handed over. @endif
                @else
                    Cancelled with the ticket — nothing was deducted and the reserved stock is free again.
                @endif
            </p>

            @if($notEnough && $isIt)
                <p class="mt-2 inline-flex items-center gap-1.5 rounded-md bg-orange-100 px-2 py-1 text-xs font-semibold text-orange-800">
                    Only {{ number_format($supply->quantity) }} on hand — restock before resolving.
                </p>
            @endif
        </div>
    </div>
@endif
