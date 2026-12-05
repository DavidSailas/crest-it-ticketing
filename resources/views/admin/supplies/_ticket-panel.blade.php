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
        $tone = [
            'pending' => ['border-sky-200', 'bg-sky-50/60', 'text-sky-900'],
            'issued' => ['border-emerald-200', 'bg-emerald-50/60', 'text-emerald-900'],
            'short' => ['border-orange-200', 'bg-orange-50/70', 'text-orange-900'],
            'cancelled' => ['border-gray-200', 'bg-gray-50', 'text-gray-700'],
        ][$overall];
        $chip = [
            'pending' => 'bg-sky-100 text-sky-700',
            'issued' => 'bg-emerald-100 text-emerald-700',
            'short' => 'bg-orange-100 text-orange-700',
            'cancelled' => 'bg-gray-100 text-gray-500',
        ];
    @endphp
    <div class="rounded-xl border {{ $tone[0] }} {{ $tone[1] }} px-4 sm:px-6 py-4 text-sm">
        <p class="font-semibold {{ $tone[2] }}">Supply request · {{ $requestRows->count() }} items</p>
        <p class="text-xs text-gray-500 mt-0.5">Needed for: {{ $supplyRequest->purpose }}</p>
        @if($supplyRequest->approver)
            <p class="text-xs text-gray-500 mt-0.5">Approved by {{ $supplyRequest->approver->name }}@if($supplyRequest->approved_at) on {{ $supplyRequest->approved_at->format('M j, Y g:i A') }}@endif</p>
        @endif

        <ul class="mt-3 divide-y divide-black/5 rounded-lg border border-black/5 bg-white/70">
            @foreach($requestRows as $row)
                @continue(! $row->supply)
                @php $rowState = $row->display_status; @endphp
                <li class="flex items-center gap-3 px-3 py-2.5">
                    <x-supply-image :supply="$row->supply" size="sm" />
                    <div class="min-w-0 flex-1">
                        <a href="{{ route('supplies.show', $row->supply) }}" class="block truncate font-medium text-gray-800 hover:text-green-800">{{ $row->supply->name }}</a>
                        <p class="text-xs text-gray-500">
                            {{ number_format($row->quantity) }} {{ $row->supply->unit }}
                            @if($rowState === 'pending' && $isIt)
                                · {{ number_format($row->supply->quantity) }} on hand
                                @if($row->supply->quantity < $row->quantity)
                                    <span class="font-semibold text-orange-700">· not enough, restock first</span>
                                @endif
                            @elseif($rowState === 'short')
                                · {{ $row->note ?: 'not enough stock' }}
                            @endif
                        </p>
                    </div>
                    <span class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-medium {{ $chip[$rowState] ?? $chip['pending'] }}">{{ $row->status_label }}</span>
                </li>
            @endforeach
        </ul>

        <p class="mt-3 text-xs {{ $tone[2] }}">
            @if($overall === 'pending')
                @if($isIt)
                    The stock of <strong>every item is taken out automatically when you mark this ticket Resolved</strong>.
                @else
                    IT Support will prepare these items. Your stock is updated once they mark the ticket Resolved.
                @endif
            @elseif($overall === 'issued')
                ✓ All items issued @if($supplyRequest->issued_at) on {{ $supplyRequest->issued_at->format('M j, Y g:i A') }}@endif @if($supplyRequest->issuer) by {{ $supplyRequest->issuer->name }}@endif — stock has been updated.
            @elseif($overall === 'short')
                Some items could not be deducted. Record them with Stock Out once handed over.
            @else
                Cancelled with the ticket — nothing was deducted and the reserved stock is free again.
            @endif
        </p>
    </div>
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
