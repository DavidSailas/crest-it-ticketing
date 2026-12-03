{{--
    The request basket: a floating bar once something is added, and a panel to review and send.
    Staff add as many items as they need (e.g. all four printer inks) and send ONE request:
    one approval, one ticket. Included once per page, after the page content.

    Optional: $autoAdd = an item payload (Supply::basketPayload()) to add and open straight away
              $onIndex = true on the list page ("Add more items" just closes the panel there)
--}}
@php
    $basketNeedsApproval = auth()->user()->requiresSupplyApproval();
    $basketOnIndex = $onIndex ?? false;
@endphp

<script src="{{ asset('js/supply-basket.js') }}"></script>

<div x-data
     x-init="$store.basket.configure({ uid: {{ auth()->id() }}, url: @js(route('supplies.request.batch')), needsApproval: @js($basketNeedsApproval) });
             @if(! empty($autoAdd)) $store.basket.add(@js($autoAdd)); $store.basket.open = true; @endif">

    {{-- Floating bar: always in reach while you keep browsing --}}
    <div class="sp-bar" x-show="$store.basket.count > 0 && ! $store.basket.open" x-cloak x-transition.opacity.duration.150ms role="region" aria-label="Your supply request">
        <button type="button" class="sp-bar__main" @click="$store.basket.open = true">
            <span class="sp-bar__icon">
                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 10.5V6a3.75 3.75 0 10-7.5 0v4.5m11.356-1.993l1.263 12c.07.665-.45 1.243-1.119 1.243H4.25a1.125 1.125 0 01-1.12-1.243l1.264-12A1.125 1.125 0 015.513 7.5h12.974c.576 0 1.059.435 1.119 1.007zM8.625 10.5a.375.375 0 11-.75 0 .375.375 0 01.75 0zm7.5 0a.375.375 0 11-.75 0 .375.375 0 01.75 0z" /></svg>
                <i class="sp-bar__count" x-text="$store.basket.count"></i>
            </span>
            <span class="sp-bar__text">
                <b x-text="$store.basket.count === 1 ? '1 item in your request' : $store.basket.count + ' items in your request'"></b>
                <small x-text="$store.basket.units + ' in total, tap to review'"></small>
            </span>
        </button>
        <button type="button" class="sp-bar__go" @click="$store.basket.open = true">Review</button>
        <button type="button" class="sp-bar__x" @click="$store.basket.clear()" aria-label="Clear request" title="Clear request">&times;</button>
    </div>

    <div class="sp-toast" x-show="$store.basket.note && ! $store.basket.open" x-cloak x-transition.opacity role="status" aria-live="polite" x-text="$store.basket.note"></div>

    {{-- Review and send --}}
    <template x-teleport="body">
        <div class="sp-overlay" x-data x-show="$store.basket.open" x-cloak
             x-effect="document.body.classList.toggle('overflow-y-hidden', $store.basket.open); $store.basket.open && $nextTick(() => $refs.close && $refs.close.focus())"
             @keydown.escape.window="$store.basket.open = false">
            <div class="sp-backdrop" @click="$store.basket.open = false"></div>

            <section class="sp-panel" role="dialog" aria-modal="true" aria-labelledby="sp-title">
                <header class="sp-panel__head">
                    <div>
                        <h2 id="sp-title">Your request</h2>
                        <p x-text="$store.basket.count === 0 ? 'Nothing added yet' : ($store.basket.count === 1 ? '1 item' : $store.basket.count + ' items') + ', ' + $store.basket.units + ' in total'"></p>
                    </div>
                    <button type="button" class="sp-panel__close" x-ref="close" @click="$store.basket.open = false" aria-label="Close">&times;</button>
                </header>

                <div class="sp-panel__body">
                    <div class="sp-empty" x-show="$store.basket.count === 0">
                        Add the items you need from the list. You can ask for several at once, for example all four printer inks.
                    </div>

                    <ul class="sp-lines" x-show="$store.basket.count > 0">
                        <template x-for="item in $store.basket.items" :key="item.id">
                            <li class="sp-line">
                                <span class="sp-line__img">
                                    <template x-if="item.image"><img :src="item.image" alt=""></template>
                                    <template x-if="! item.image"><svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 7.5l-9-5.25L3 7.5m18 0l-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9" /></svg></template>
                                </span>
                                <div class="sp-line__main">
                                    <p class="sp-line__name" x-text="item.name"></p>
                                    <p class="sp-line__meta" x-text="item.code + ', ' + item.max + ' ' + item.unit + ' available'"></p>
                                </div>
                                <div class="sp-step">
                                    <button type="button" @click="$store.basket.dec(item.id)" :aria-label="'One fewer ' + item.name">&minus;</button>
                                    <output x-text="item.qty" aria-live="polite"></output>
                                    <button type="button" :disabled="item.qty >= item.max" @click="$store.basket.inc(item.id)" :aria-label="'One more ' + item.name">+</button>
                                </div>
                                <button type="button" class="sp-line__rm" @click="$store.basket.remove(item.id)" :aria-label="'Remove ' + item.name" title="Remove">
                                    <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" /></svg>
                                </button>
                            </li>
                        </template>
                    </ul>

                    <button type="button" class="sp-more" x-show="! $store.basket.full"
                            @if($basketOnIndex) @click="$store.basket.open = false" @else @click="window.location.href = @js(route('supplies.index'))" @endif>
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.25" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14" /></svg>
                        Add more items
                    </button>

                    <div x-show="$store.basket.count > 0">
                        <div class="sp-field">
                            <label for="sp-purpose">What is it for?</label>
                            <input id="sp-purpose" type="text" maxlength="255" autocomplete="off"
                                   x-model="$store.basket.purpose"
                                   @input="$store.basket.purposeError = ''; $store.basket.save()"
                                   @keydown.enter.prevent="$store.basket.send()"
                                   placeholder="e.g. Accounting printer, Brother HL-L2370DW">
                            <p class="sp-field__err" x-show="$store.basket.purposeError" x-text="$store.basket.purposeError" role="alert"></p>
                        </div>

                        <div class="sp-field">
                            <p class="sp-label">How urgent is it?</p>
                            <div class="sp-urg">
                                <label>
                                    <input type="radio" name="sp-urgency" value="normal" x-model="$store.basket.urgency" @change="$store.basket.save()">
                                    <span><b>Normal</b><small>Within the next day or two</small></span>
                                </label>
                                <label>
                                    <input type="radio" name="sp-urgency" value="urgent" x-model="$store.basket.urgency" @change="$store.basket.save()">
                                    <span><b>Urgent</b><small>I can't work without it</small></span>
                                </label>
                            </div>
                        </div>

                        <p class="sp-info">
                            @if($basketNeedsApproval)
                                <strong>How it works:</strong> your head (approver) gets the whole request at once. When approved it becomes <strong>one ticket</strong> for IT Support, and the stock is updated when they mark it Resolved.
                            @else
                                <strong>How it works:</strong> your request goes straight to IT Support as <strong>one ticket</strong> and needs no approval. The stock is updated when they mark it Resolved.
                            @endif
                        </p>

                        <ul class="sp-errors" x-show="$store.basket.errors.length" role="alert">
                            <template x-for="message in $store.basket.errors" :key="message"><li x-text="message"></li></template>
                        </ul>
                    </div>
                </div>

                <footer class="sp-panel__foot">
                    <button type="button" class="btn btn-secondary" @click="$store.basket.open = false">Keep browsing</button>
                    <button type="button" class="btn btn-primary" :disabled="$store.basket.sending || $store.basket.count === 0" @click="$store.basket.send()">
                        <span x-show="! $store.basket.sending" x-text="(@js($basketNeedsApproval) ? 'Send for approval' : 'Send request') + ($store.basket.count > 1 ? ' (' + $store.basket.count + ' items)' : '')"></span>
                        <span x-show="$store.basket.sending">Sending…</span>
                    </button>
                </footer>
            </section>
        </div>
    </template>
</div>
