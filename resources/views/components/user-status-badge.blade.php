{{--
    One badge for an account's status, used everywhere a person's status is shown.
    Active (green), Suspended (grey, temporary lock) or Resigned (slate, has left the company).
    Usage: <x-user-status-badge :user="$user" /> or add size="sm" for the compact version.
--}}
@props(['user', 'size' => 'md'])

@php $status = $user->accountStatus(); @endphp

<span class="ub ub--{{ $status }} {{ $size === 'sm' ? 'ub--sm' : '' }}"
      @if($status === 'resigned') title="Last working day: {{ $user->resigned_at->format('M j, Y') }}" @endif>
    @if($status === 'resigned')
        <svg class="ub__ico" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15m3 0l3-3m0 0l-3-3m3 3H9" /></svg>
        Resigned
    @elseif($status === 'suspended')
        Suspended
    @else
        <span class="ub__dot" aria-hidden="true"></span>
        Active
    @endif
</span>
