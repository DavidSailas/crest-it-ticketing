{{--
    "Terminate" button + dialog. The company ended this person's employment. Nothing is deleted: the account
    is locked, the date and an optional reason are recorded, and their unfinished tickets can go back to the IT queue.
    Usage: <x-terminate-user-modal :user="$user" id="terminate-user-5" trigger-class="..." />
--}}
@props([
    'user',
    'id',
    'triggerLabel' => 'Terminate',
    'triggerClass' => 'text-red-600 hover:underline font-medium text-xs mr-3',
])

@php
    // What happens to the work this person leaves behind, so the admin sees it before confirming.
    $openTickets = $user->isStaff() ? 0 : \App\Models\Ticket::where('assigned_to', $user->id)
        ->whereNotIn('status', ['resolved', 'closed', 'cancelled'])->count();
    $assetCount = \App\Models\Asset::where('user_id', $user->id)->count();
    $meetingCount = \App\Models\Meeting::whereIn('status', \App\Models\Meeting::ACTIVE)
        ->where('user_id', $user->id)->where('ends_at', '>=', now())->count();
    $titleId = $id.'-title';
@endphp

<button type="button" x-data="" x-on:click.prevent="$dispatch('open-modal', '{{ $id }}')" class="{{ $triggerClass }}">
    {{ $triggerLabel }}
</button>

<x-modal :name="$id" maxWidth="md" :labelledby="$titleId" focusable>
    <form method="POST" action="{{ route('admin.users.terminate', $user) }}"
          x-data="{ busy: false }" x-on:submit="busy = true" x-on:pageshow.window="busy = false">
        @csrf
        @method('PATCH')

        <div class="px-6 pb-5 pt-6 text-center sm:flex sm:items-start sm:gap-4 sm:text-left">
            <span class="mx-auto flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-red-100 text-red-600 sm:mx-0">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15m3 0l3-3m0 0l-3-3m3 3H9" /></svg>
            </span>

            <div class="mt-3 min-w-0 flex-1 sm:mt-0.5">
                <h2 id="{{ $titleId }}" class="text-lg font-semibold leading-6 text-gray-900">Terminate {{ $user->name }}?</h2>
                <p class="mt-2 text-sm leading-relaxed text-gray-600">
                    Their employment is ended: the account is locked and they are removed from assignment, announcement and email lists.
                    <strong class="font-semibold text-gray-700">Nothing is deleted</strong>: tickets, comments and history stay, and you can restore the account at any time.
                </p>

                <div class="mt-4 text-left">
                    <label for="{{ $id }}-day" class="block text-sm font-medium text-gray-700">Termination date</label>
                    <input id="{{ $id }}-day" type="date" name="last_day" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required
                           class="mt-1 block w-full rounded-lg border-gray-300 text-sm focus:border-green-700 focus:ring-green-700 sm:w-48">
                </div>

                <div class="mt-4 text-left">
                    <label for="{{ $id }}-reason" class="block text-sm font-medium text-gray-700">Reason <span class="font-normal text-gray-400">(optional)</span></label>
                    <input id="{{ $id }}-reason" type="text" name="reason" maxlength="255" placeholder="e.g. End of contract"
                           class="mt-1 block w-full rounded-lg border-gray-300 text-sm focus:border-green-700 focus:ring-green-700">
                </div>

                @if($openTickets > 0)
                    <label class="mt-4 flex items-start gap-2.5 rounded-lg border border-gray-200 bg-gray-50 px-3 py-2.5 text-left text-sm text-gray-700">
                        <input type="checkbox" name="release_tickets" value="1" checked class="mt-0.5 rounded border-gray-300 text-green-700 focus:ring-green-700">
                        <span>
                            Return their <strong>{{ $openTickets }} open {{ $openTickets === 1 ? 'ticket' : 'tickets' }}</strong> to the IT queue
                            <span class="block text-xs text-gray-500">so another engineer can accept {{ $openTickets === 1 ? 'it' : 'them' }}.</span>
                        </span>
                    </label>
                @endif

                @if($assetCount > 0 || $meetingCount > 0)
                    <ul class="mt-3 space-y-1.5 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2.5 text-left text-sm text-amber-800">
                        @if($assetCount > 0)
                            <li><strong>{{ $assetCount }} {{ $assetCount === 1 ? 'asset is' : 'assets are' }} still issued</strong> to this person. Collect the equipment, then unassign it on the Assets page.</li>
                        @endif
                        @if($meetingCount > 0)
                            <li><strong>{{ $meetingCount }} upcoming {{ $meetingCount === 1 ? 'meeting is' : 'meetings are' }} booked</strong> by this person. Review {{ $meetingCount === 1 ? 'it' : 'them' }} under Meetings.</li>
                        @endif
                    </ul>
                @endif
            </div>
        </div>

        <div class="flex flex-col-reverse gap-2 border-t border-gray-100 bg-gray-50 px-6 py-4 sm:flex-row sm:justify-end sm:gap-3">
            <button type="button" data-autofocus x-on:click="$dispatch('close')" x-bind:disabled="busy" class="btn btn-secondary">Cancel</button>
            <button type="submit" x-bind:disabled="busy" class="btn bg-red-600 hover:bg-red-700">
                <span x-text="busy ? 'Saving…' : 'Terminate'">Terminate</span>
            </button>
        </div>
    </form>
</x-modal>
