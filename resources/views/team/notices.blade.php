<details class="team-notices" data-team-notices data-url="{{ route('team.notices') }}">
    <summary aria-label="Notifikasi"><span class="icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 20a2 2 0 0 0 4 0"/></svg></span><span class="team-unread" data-team-unread hidden></span></summary>
    <div class="team-notice-menu">
        <h2>Notifikasi</h2>
        <nav class="team-switch team-notice-links" aria-label="Buka riwayat notifikasi">
            <a class="btn" href="{{ route('team.notices.history', ['unread' => 1]) }}">Belum dibaca</a>
            <a class="btn" href="{{ route('team.notices.history') }}">Semua notifikasi</a>
        </nav>
        <div data-team-notice-list><p>Memuat notifikasi…</p></div>
    </div>
</details>
