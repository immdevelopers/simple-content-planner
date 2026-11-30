@extends('layouts.guest')

@section('title', 'Login')

@section('content')
    <span class="auth-eyebrow">AKSES WORKSPACE</span>
    <h1 class="login-title">Selamat datang <br>kembali.</h1>
    <p class="login-subtitle">Lanjutkan rencana kontenmu bersama tim.</p>

    @if (session('status')) <div class="login-message" role="status">{{ session('status') }}</div> @endif
    @if ($errors->any()) <div class="login-error" id="login-error" role="alert">{{ $errors->first() }}</div> @endif

    <form class="login-form" method="POST" action="{{ route('login') }}">
        @csrf
        <div class="auth-field"><label for="email">Email</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" placeholder="nama@perusahaan.com" required data-auth-focus @if($errors->has('email')) aria-invalid="true" aria-describedby="login-error" @endif>
        </div>
        <div class="auth-field"><label for="password">Password</label>
            <div class="auth-password"><input id="password" name="password" type="password" autocomplete="current-password" placeholder="Masukkan password" required>
                <button class="auth-password-toggle" type="button" data-auth-password="password" aria-label="Tampilkan password" aria-controls="password" aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg></button>
            </div>
        </div>
        <div class="auth-options"><label class="remember"><input type="checkbox" name="remember" value="1"> Ingat saya</label>
            <a class="text-link" href="{{ route('password.request') }}">Lupa password?</a>
        </div>
        <button class="btn primary auth-submit" type="submit">Masuk ke workspace<span aria-hidden="true">↗</span></button>
    </form>
    <p class="auth-form-note">Satu ruang untuk setiap brand dan ide.</p>
@endsection
