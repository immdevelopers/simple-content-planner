<section class="settings-page" aria-labelledby="settings-title" data-studio-scroll>
    <header class="settings-heading"><div><span class="dashboard-eyebrow">WORKSPACE BERSAMA</span><h2 id="settings-title">Pengaturan</h2><p>Tim yang terhubung. Peran yang jelas.</p></div>@can('manage-accounts')<button class="btn primary" type="button" data-open-modal="account-modal" data-new-account><span class="icon"><svg><use href="#i-plus"/></svg></span>Tambah akun</button>@endcan</header>
    <div class="settings-role-grid" aria-label="Peran di workspace">
        @php($teamRoleDescriptions = ['super_admin'=>'Kelola akun, brand, jadwal, dan penugasan. Tinjau aktivitas serta My Space tim.', 'copywriter'=>'Tulis brief di Brand dan kirim brief yang ditugaskan ke Cam-Edit.', 'pic'=>'Baca dan cetak brief yang ditugaskan. Siapkan file dan caption di Upload Konten.', 'uploader'=>'Preview, unduh, dan salin caption di My Drive. Konfirmasi tayang sesuai tugas.'])
        @foreach ([['super_admin', '01', 'Kendali seluruh workspace', 'Kelola akun, brand, planner, Drive, dan status selesai.'], ['copywriter', '02', 'Ruang untuk merancang ide', 'Tambah dan edit planner di semua brand. Preview seluruh materi di Drive.'], ['pic', '03', 'Siapkan materi final', 'Centang job selesai, upload file, susun caption dan slide, lalu serahkan paket di Drive.'], ['uploader', '04', 'Materi siap dipublikasikan', 'Preview materi, unduh paket siap publish, dan salin caption untuk media sosial.']] as [$role, $number, $title, $description])
            <article class="settings-role-card {{ auth()->user()->role === $role ? 'is-current' : '' }}"><div><span class="settings-role-number">{{ $number }}</span>@if (auth()->user()->role === $role)<span class="settings-role-you">Peran kamu</span>@endif</div><h3>{{ \App\Models\User::ROLES[$role] }}</h3><strong>{{ $title }}</strong><p>{{ $team ? $teamRoleDescriptions[$role] : $description }}</p></article>
        @endforeach
    </div>
    <div class="settings-main-grid">
        <div class="settings-primary">
        @can('manage-accounts')
            <section class="settings-surface" aria-labelledby="accounts-title">
                <div class="settings-section-heading"><div><h3 id="accounts-title">Manajemen akun <span class="settings-count">{{ $accounts->total() }}</span></h3><p>Atur akses anggota tanpa mengubah data planner.</p></div><form method="GET" action="{{ route('brands.index') }}" role="search"><input type="hidden" name="tab" value="settings"><label class="sr-only" for="account-search">Cari akun</label><input id="account-search" type="search" name="account_q" value="{{ $accountSearch }}" placeholder="Cari nama atau email…" maxlength="120"><button class="btn" type="submit">Cari</button></form></div>
                <div class="settings-account-header" aria-hidden="true"><span>Anggota</span><span>Peran</span><span>Status</span><span>Aksi</span></div>
                <div class="settings-account-list">
                @forelse ($accounts as $member)
                    @php($accountPayload = [...$member->only(['id', 'name', 'email', 'role', 'is_active']), 'update_url' => route('accounts.update', $member)])
                    <article class="settings-account-row">
                        <div class="settings-member"><span class="settings-avatar">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($member->name, 0, 1)) }}</span><span><strong>{{ $member->name }} @if ($member->is(auth()->user()))<small>Kamu</small>@endif</strong><span>{{ $member->email }}</span></span></div>
                        <span class="settings-role-badge">{{ $member->roleLabel() }}</span><span class="settings-status {{ $member->is_active ? 'is-active' : '' }}"><i aria-hidden="true"></i>{{ $member->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                        <button class="btn" type="button" data-open-modal="account-modal" data-account="{{ json_encode($accountPayload) }}" aria-label="Edit akun {{ $member->name }}">Edit</button>
                    </article>
                @empty
                    <p class="settings-empty">Akun tidak ditemukan. Coba nama atau email lain.</p>
                @endforelse
                </div>
                <footer class="settings-list-footer"><small>{{ $accounts->total() }} akun{{ $accountSearch ? ' sesuai pencarian' : ' di workspace' }}</small>@if ($accounts->hasPages())<nav aria-label="Halaman akun">@if ($accounts->previousPageUrl())<a class="btn" href="{{ $accounts->previousPageUrl() }}">Sebelumnya</a>@endif<span>{{ $accounts->currentPage() }} / {{ $accounts->lastPage() }}</span>@if ($accounts->nextPageUrl())<a class="btn" href="{{ $accounts->nextPageUrl() }}">Berikutnya</a>@endif</nav>@endif</footer>
            </section>
        @else
            <section class="settings-surface settings-access-note"><span class="settings-note-icon"><svg><use href="#i-eye"/></svg></span><h3>Seluruh workspace, satu pandangan.</h3><p>Kamu dapat melihat semua brand, kalender, detail konten, media, dan PDF. Tindakan yang tersedia mengikuti peranmu.</p><p>Untuk perubahan akun atau peran, hubungi Super Admin.</p></section>
        @endcan
            <details class="settings-surface settings-permissions"><summary>Rincian hak akses <span aria-hidden="true">+</span></summary><div class="settings-permission-scroll"><table><caption class="sr-only">Hak akses setiap peran</caption><thead><tr><th>Fitur</th>@foreach (\App\Models\User::ROLES as $label)<th>{{ $label }}</th>@endforeach</tr></thead><tbody>@foreach ([['Lihat semua brand, konten & Drive', true, true, true, true], ['Buat / edit planner & media', true, true, false, false], ['Centang selesai', true, false, true, false], ['Upload & kelola paket Drive', true, false, true, false], ['Unduh paket siap publish', true, false, true, true], ['Unduh paket Draft', true, false, true, false], ['Hapus planner', true, false, false, false], ['Buat / edit / hapus brand', true, false, false, false], ['Kelola akun & peran', true, false, false, false]] as [$feature, $admin, $writer, $pic, $uploader])<tr><th scope="row">{{ $feature }}</th>@foreach ([$admin, $writer, $pic, $uploader] as $allowed)<td>{{ $allowed ? 'Bisa' : '—' }}</td>@endforeach</tr>@endforeach</tbody></table></div></details>
        </div>
        <aside class="settings-surface settings-my-account" aria-labelledby="my-account-title"><span class="dashboard-eyebrow">AKUN SAYA</span><span class="settings-avatar is-large">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(auth()->user()->name, 0, 1)) }}</span><h3 id="my-account-title">{{ auth()->user()->name }}</h3><p>{{ auth()->user()->email }}</p><span class="settings-role-badge">{{ auth()->user()->roleLabel() }}</span><div class="settings-account-scope"><strong>Akses melihat</strong><span>Semua brand & kalender</span><span>Detail konten, media & PDF</span></div><p class="settings-account-help">Setiap akun memakai email dan password sendiri. Akun nonaktif tidak dapat masuk ke workspace.</p></aside>
    </div>
</section>
