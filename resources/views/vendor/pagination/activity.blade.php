{{--
    Compact pager for the Recent Activity feed (narrow card, up to hundreds of pages).
    Newer / Older buttons, plus a "Page [ 3 ] of 60" box: type a number and press Enter to jump.
    Works without JavaScript too (the box is a normal GET form); profile/edit.blade.php loads it in place.
--}}
@if ($paginator->hasPages())
    @php
        $current = $paginator->currentPage();
        $last = $paginator->lastPage();
        $pageName = $paginator->getPageName();
        $keep = collect(request()->query())->except($pageName)->filter(fn ($v) => is_scalar($v) && $v !== '');
        $chev = 'fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round"';
    @endphp

    <nav class="alp" role="navigation" aria-label="Activity pages">
        <p class="alp-count">
            Showing <b>{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }}</b> of <b>{{ number_format($paginator->total()) }}</b>
        </p>

        <div class="alp-controls">
            {{-- Newer (previous page) --}}
            @if ($paginator->onFirstPage())
                <span class="alp-btn is-disabled" aria-disabled="true">
                    <svg {!! $chev !!} width="16" height="16"><path d="M15 19l-7-7 7-7"/></svg><span class="alp-lbl">Newer</span>
                </span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="alp-btn" aria-label="Newer activity">
                    <svg {!! $chev !!} width="16" height="16"><path d="M15 19l-7-7 7-7"/></svg><span class="alp-lbl">Newer</span>
                </a>
            @endif

            @if ($last <= 5)
                @foreach (range(1, $last) as $page)
                    @if ($page === $current)
                        <span class="alp-btn is-current" aria-current="page">{{ $page }}</span>
                    @else
                        <a href="{{ $paginator->url($page) }}" class="alp-btn" aria-label="Go to page {{ $page }}">{{ $page }}</a>
                    @endif
                @endforeach
            @else
                <form class="alp-jump" method="get" action="{{ url()->current() }}"
                      data-activity-jump data-param="{{ $pageName }}" data-current="{{ $current }}" data-last="{{ $last }}">
                    @foreach ($keep as $key => $value)
                        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                    @endforeach
                    <label for="alp-page">Page</label>
                    <input id="alp-page" name="{{ $pageName }}" type="number" inputmode="numeric" min="1" max="{{ $last }}"
                           value="{{ $current }}" onfocus="this.select()" aria-label="Page number, 1 to {{ $last }}. Press Enter to go.">
                    <span>of {{ number_format($last) }}</span>
                </form>
            @endif

            {{-- Older (next page) --}}
            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="alp-btn" aria-label="Older activity">
                    <span class="alp-lbl">Older</span><svg {!! $chev !!} width="16" height="16"><path d="M9 5l7 7-7 7"/></svg>
                </a>
            @else
                <span class="alp-btn is-disabled" aria-disabled="true">
                    <span class="alp-lbl">Older</span><svg {!! $chev !!} width="16" height="16"><path d="M9 5l7 7-7 7"/></svg>
                </span>
            @endif
        </div>
    </nav>
@endif
