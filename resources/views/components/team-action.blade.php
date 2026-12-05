@props(['plan', 'work', 'action', 'label', 'primary' => true])
<form method="POST" action="{{ route('team.change', [$plan, $action]) }}" class="team-form" data-team-action>
    @csrf
    <input type="hidden" name="version" value="{{ $work?->version ?? 1 }}">
    {{ $slot }}
    <button class="btn {{ $primary ? 'primary' : '' }}" type="submit">{{ $label }}</button>
</form>
