@extends('layouts.app')
@section('title', 'Daftar — AI Smart Exam')
@section('content')
<section class="auth-card narrow">
    <div class="eyebrow">MULAI WORKSPACE PRIBADI</div>
    <h1>Buat akun lokal</h1>
    <p class="muted">Simpan bank soal, sesi latihan, dan riwayat belajarmu di perangkat ini.</p>
    <form method="POST" action="{{ route('register.store') }}">
        @csrf
        <label>Nama<input type="text" name="name" value="{{ old('name') }}" maxlength="100" autocomplete="name" required autofocus></label>
        <label>Email<input type="email" name="email" value="{{ old('email') }}" maxlength="190" autocomplete="email" required></label>
        <label>Password<input type="password" name="password" minlength="8" autocomplete="new-password" required><span class="muted tiny">Minimal 8 karakter.</span></label>
        <label>Konfirmasi password<input type="password" name="password_confirmation" minlength="8" autocomplete="new-password" required></label>
        <button class="btn primary full" type="submit">Buat akun</button>
    </form>
    <p class="muted tiny">Sudah punya akun? <a href="{{ route('login') }}">Masuk</a></p>
</section>
@endsection
