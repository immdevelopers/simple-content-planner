<section class="work-board workspace-production" aria-labelledby="workspace-production-title">
        <h3 id="workspace-production-title"><svg aria-hidden="true"><use href="#i-frame-check"/></svg>Status produksi</h3>
        <div class="work-board-grid">
            <a class="work-board-item stat-filter {{ $status === 'dibuat' ? 'is-active' : '' }}"
               href="{{ route('brands.workspace', ['brand' => $brand, 'year' => $year, 'month' => $month, 'type' => $type, 'status' => 'dibuat', 'view' => $view]) }}"
               aria-label="Filter {{ $stats['made'] }} konten yang sudah dibuat"
               @if ($status === 'dibuat') aria-current="page" @endif>
                <div class="work-board-num">{{ $stats['made'] }}</div><div class="work-board-label">Sudah dibuat</div>
            </a>
            <a class="work-board-item stat-filter {{ $status === 'belum' ? 'is-active' : '' }}"
               href="{{ route('brands.workspace', ['brand' => $brand, 'year' => $year, 'month' => $month, 'type' => $type, 'status' => 'belum', 'view' => $view]) }}"
               aria-label="Filter {{ $stats['remaining'] }} konten yang belum dibuat"
               @if ($status === 'belum') aria-current="page" @endif>
                <div class="work-board-num">{{ $stats['remaining'] }}</div><div class="work-board-label">Belum dibuat</div>
            </a>
        </div>
        @if ($type !== 'semua' || $status !== 'semua')
            <a class="work-board-reset" href="{{ route('brands.workspace', ['brand' => $brand, 'year' => $year, 'month' => $month, 'type' => 'semua', 'status' => 'semua', 'view' => $view]) }}">
                <span class="icon"><svg><use href="#i-close"/></svg></span>Reset filter
            </a>
        @endif
</section>
