<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Masuk') · IMM Content Planner</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('icons/favicon-32x32.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('icons/apple-touch-icon.png') }}">
    <script>document.documentElement.dataset.theme = localStorage.getItem('imm-theme') || 'dark';</script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="studio-page auth-page">
    <x-icons />
    <main class="auth-shell">
        <section class="auth-frame" aria-label="Akses IMM Content Planner">
            <div class="auth-theme"><x-theme-toggle /></div>
            <aside class="auth-visual" aria-label="Ruang kerja tim konten">
                <a class="auth-wordmark" href="{{ route('login') }}" aria-label="IMM Content Planner">
                    <img src="{{ asset('images/imm-logo-on-dark.png') }}" alt="IMM" width="74" height="42">
                    <span>CONTENT<br>PLANNER</span>
                </a>
                <div class="auth-art" aria-hidden="true"><span class="auth-orbit"></span><span class="auth-light"></span></div>
                <div class="auth-copy">
                    <span class="auth-chip"><i aria-hidden="true"></i>Ruang untuk ide berikutnya</span>
                    <h2>Setiap ide <br><span>punya waktunya.</span></h2>
                    <p>Ide besar akan tumbuh dari kesulitan yang diselesaikan.</p>
                    <ol class="auth-steps" aria-label="Alur pengelolaan konten">
                        <li><span class="auth-step-number" aria-hidden="true">01</span><div><strong>Rencana</strong><span>Ide & jadwal</span></div></li>
                        <li><span class="auth-step-number" aria-hidden="true">02</span><div><strong>Produksi</strong><span>File & caption</span></div></li>
                        <li><span class="auth-step-number" aria-hidden="true">03</span><div><strong>Tayang</strong><span>Siap publish</span></div></li>
                    </ol>
                </div>
                <span class="auth-visual-note">MAKE ROOM FOR GOOD IDEAS.</span>
            </aside>
            <section class="auth-form-panel" aria-label="Akses akun">
                <div class="auth-form-content">@yield('content')</div>
                <p class="auth-access-note"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>Akun dikelola oleh Super Admin.</p>
            </section>
        </section>
    </main>
</body>
</html>
