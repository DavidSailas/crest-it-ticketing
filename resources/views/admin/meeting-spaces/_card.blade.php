<article class="sp-card {{ $space->is_active ? '' : 'is-off' }}" style="--sc: {{ $space->color ?: '#1a6b3c' }}">
    <div class="sp-card__top">
        <span class="sp-card__icon">{!! $icon !!}</span>
        <div class="sp-card__title">
            <h4>{{ $space->name }}</h4>
            <p>
                @if($space->isVirtual()) Zoom · all branches
                @else {{ $space->branchName() ?: 'No branch' }} · {{ $space->bookable_by === 'all' ? 'open to all branches' : 'own branch only' }}
                @endif
            </p>
        </div>
        <span class="mt-badge {{ $space->is_active ? 'mt-badge--confirmed' : 'mt-badge--cancelled' }}">{{ $space->is_active ? 'Open' : 'Switched off' }}</span>
    </div>

    <div class="sp-card__chips">
        @if($space->capacity)<span>{{ $space->capacity }} seats</span>@endif
        <span>{{ $space->concurrent }} at a time</span>
        @if($space->max_minutes)<span>Up to {{ $space->max_minutes }} min</span>@endif
        @if($space->buffer_minutes)<span>{{ $space->buffer_minutes }} min gap</span>@endif
        @if($space->location)<span>{{ $space->location }}</span>@endif
    </div>
    @if($space->description)<p class="sp-card__note">{{ $space->description }}</p>@endif

    <div class="sp-card__foot">
        <span class="sp-card__count">{{ $space->meetings_count }} {{ \Illuminate\Support\Str::plural('booking', $space->meetings_count) }}</span>
        <div class="sp-card__actions">
            <button type="button" class="mt-btn mt-btn--sm" @click="openEdit({{ $space->id }})">Edit</button>
            <form method="POST" action="{{ route('admin.meeting-spaces.toggle', $space) }}">
                @csrf @method('PATCH')
                <button type="submit" class="mt-btn mt-btn--sm">{{ $space->is_active ? 'Switch off' : 'Switch on' }}</button>
            </form>
            @unless($space->meetings_count)
                <form method="POST" action="{{ route('admin.meeting-spaces.destroy', $space) }}" onsubmit="return confirm('Delete {{ addslashes($space->name) }}? This cannot be undone.')">
                    @csrf @method('DELETE')
                    <button type="submit" class="mt-btn mt-btn--sm mt-btn--danger">Delete</button>
                </form>
            @endunless
        </div>
    </div>
</article>
