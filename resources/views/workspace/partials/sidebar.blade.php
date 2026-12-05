@php
    $previous = $selectedMonth->subMonth();
    $next = $selectedMonth->addMonth();
@endphp
<aside class="side workspace-sidebar" aria-labelledby="workspace-schedule-title">
    <div class="workspace-side-heading"><x-studio-mark icon="i-calendar" class="studio-mark-small" /><h2 id="workspace-schedule-title">Jadwal brand</h2></div>
    <div class="month-box">
        <div class="month-row">
            @if ($selectedMonth->format('Y-m') > '2000-01')<a class="btn icon-only" aria-label="Bulan sebelumnya"
                href="{{ route('brands.workspace', ['brand' => $brand, 'year' => $previous->year, 'month' => $previous->month, 'type' => $type, 'status' => $status, 'view' => $view]) }}">
                <span class="icon"><svg><use href="#i-chevron-left"/></svg></span>
            </a>@else<span></span>@endif
            <div class="month-name">{{ $selectedMonth->locale('id')->translatedFormat('F Y') }}</div>
            @if ($selectedMonth->format('Y-m') < '2100-12')<a class="btn icon-only" aria-label="Bulan berikutnya"
                href="{{ route('brands.workspace', ['brand' => $brand, 'year' => $next->year, 'month' => $next->month, 'type' => $type, 'status' => $status, 'view' => $view]) }}">
                <span class="icon"><svg><use href="#i-chevron-right"/></svg></span>
            </a>@else<span></span>@endif
        </div>
    </div>
    @include('workspace.partials.mini-calendar')
    @include('workspace.partials.stats')
    @if ($team && auth()->user()->isSuperAdmin())
        <details class="workspace-assignment">
            <summary><svg aria-hidden="true"><use href="#i-settings"/></svg>Pengaturan penugasan brand<svg aria-hidden="true"><use href="#i-chevron-right"/></svg></summary>
            <form method="POST" action="{{ route('team.default-uploader', $brand) }}" class="team-form">
                @csrf @method('PATCH')
                <label>Uploader default<select name="default_uploader_id"><option value="">Pilih saat mengirim brief</option>
                    @foreach ($uploaders as $member)
                        <option value="{{ $member->id }}" @selected($brand->default_uploader_id === $member->id)>{{ $member->name }}</option>
                    @endforeach
                </select></label>
                <button class="btn" type="submit">Simpan Uploader default</button>
            </form>
        </details>
    @endif
</aside>
