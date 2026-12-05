@php
    $roleIcons = ['super_admin' => 'i-settings', 'copywriter' => 'i-note', 'pic' => 'i-cut', 'uploader' => 'i-studio-upload'];
    $roleOrder = array_flip(array_keys($roleIcons));
    $roleGroups = $teamRoster->groupBy(fn ($member) => $member['person']->roleLabel())
        ->sortBy(fn ($members) => $roleOrder[$members->first()['person']->role] ?? PHP_INT_MAX);
@endphp
<section class="team-surface summary-roster" aria-labelledby="team-queue-title">
    <header class="team-card-header">
        <div>
            <h2 id="team-queue-title"><x-studio-mark icon="i-flow" class="studio-mark-small" />{{ $team ? 'Antrean tim' : 'Personel workspace' }}</h2>
            <p>{{ $teamRoster->count() }} personel · {{ $teamRoster->where('person.is_active', true)->count() }} akun aktif{{ $team ? ' · Semua periode' : '' }}</p>
        </div>
        <a class="team-text-link" href="{{ route('brands.index', ['tab' => 'settings']) }}">Pengaturan akun <svg aria-hidden="true"><use href="#i-chevron-right"/></svg></a>
    </header>
    <div class="summary-roster-grid">
        @foreach ($roleGroups as $role => $members)
            <section class="summary-roster-group" data-role="{{ $members->first()['person']->role }}">
                <h3><svg aria-hidden="true"><use href="#{{ $roleIcons[$members->first()['person']->role] ?? 'i-note' }}"/></svg>{{ $role }}</h3>
                @foreach ($members as $member)
                    @php
                        $person = $member['person'];
                        $personParams = $team ? ['tab' => 'space', 'person' => $person->id] : ['tab' => 'settings', 'account_q' => $person->name];
                    @endphp
                    <div class="summary-person-links">
                        <a class="summary-person" href="{{ route('brands.index', $personParams) }}">
                            <span class="team-owner-avatar" aria-hidden="true">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($person->name, 0, 1)) }}</span>
                            <span class="summary-person-info">
                                <strong>{{ $person->name }}</strong>
                                @if (!$person->is_active)<small class="summary-person-state">Akun nonaktif</small>@endif
                            </span>
                            <svg aria-hidden="true"><use href="#i-chevron-right"/></svg>
                        </a>
                        @if ($team)<div class="summary-person-queues">
                            @foreach (['active' => 'Perlu tindakan', 'waiting' => 'Menunggu', 'done' => 'Selesai'] as $mode => $label)
                                <a href="{{ route('brands.index', [...$personParams, 'tasks' => $mode]) }}" aria-label="{{ $person->name }} · {{ $member[$mode] }} {{ mb_strtolower($label) }}"><b>{{ $member[$mode] }}</b> {{ $label }}</a>
                            @endforeach
                        </div>@endif
                    </div>
                @endforeach
            </section>
        @endforeach
    </div>
</section>
