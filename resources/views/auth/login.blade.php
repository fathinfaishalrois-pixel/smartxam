@extends('layouts.app')

@section('title', 'Masuk — AI Smart Exam')

@section('content')
<section class="ase-auth-page">
    <div class="ase-auth-panel">
        <div class="ase-auth-mark" aria-hidden="true">ASE</div>
        <p class="ase-auth-eyebrow">PERSONAL EXAM WORKSPACE</p>
        <h1>Selamat datang kembali</h1>
        <p class="ase-auth-description">Masuk untuk melanjutkan latihan dan melihat perkembangan belajarmu.</p>

        <form method="POST" action="{{ route('login.store') }}" class="ase-auth-form">
            @csrf
            <label for="email">Email</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus>

            <label for="password">Password</label>
            <input id="password" type="password" name="password" autocomplete="current-password" required>

            <label class="ase-remember">
                <input type="checkbox" name="remember" value="1">
                <span>Ingat saya</span>
            </label>

            <button type="submit">Masuk ke workspace <span aria-hidden="true">→</span></button>
        </form>

        <p class="ase-auth-footer">Belum punya akun? <a href="{{ route('register') }}">Buat akun lokal</a></p>
    </div>
</section>

<style>
.ase-auth-page{min-height:calc(100vh - 150px);display:grid;place-items:center;padding:36px 16px}
.ase-auth-panel{width:min(100%,440px);padding:clamp(24px,5vw,40px);border:1px solid rgba(130,150,190,.24);border-radius:24px;background:linear-gradient(145deg,rgba(22,31,54,.96),rgba(12,19,36,.98));box-shadow:0 24px 80px rgba(0,0,0,.22);color:#f4f6ff}
.ase-auth-mark{width:44px;height:44px;display:grid;place-items:center;border-radius:14px;background:linear-gradient(135deg,#7188ff,#5262d9);font-size:12px;font-weight:800;letter-spacing:.08em}
.ase-auth-eyebrow{margin:24px 0 8px;color:#9eafff;font-size:10px;font-weight:800;letter-spacing:.16em}
.ase-auth-panel h1{margin:0;font-size:clamp(25px,5vw,32px);letter-spacing:-.04em}
.ase-auth-description{margin:10px 0 26px;color:#aab4ca;line-height:1.65;font-size:14px}
.ase-auth-form{display:grid;gap:9px}
.ase-auth-form>label:not(.ase-remember){margin-top:7px;color:#d9e0f1;font-size:13px;font-weight:650}
.ase-auth-form>input{width:100%;box-sizing:border-box;padding:13px 14px;border:1px solid #35415d;border-radius:11px;background:#111a2d;color:#fff;font:inherit;outline:none}
.ase-auth-form>input:focus{border-color:#8294ff;box-shadow:0 0 0 3px rgba(112,132,255,.16)}
.ase-remember{display:flex;align-items:center;gap:9px;margin:7px 0;color:#b9c3d8;font-size:13px}
.ase-auth-form button{display:flex;align-items:center;justify-content:space-between;margin-top:10px;padding:14px 16px;border:0;border-radius:11px;background:linear-gradient(110deg,#7187ff,#5869df);color:white;font:inherit;font-weight:750;cursor:pointer;transition:filter .18s ease,transform .18s ease}
.ase-auth-form button:hover{filter:brightness(1.08);transform:translateY(-1px)}
.ase-auth-footer{margin:23px 0 0;text-align:center;color:#aab4ca;font-size:13px}
.ase-auth-footer a{color:#aebaff;text-decoration:none;font-weight:700}
.ase-auth-footer a:hover{text-decoration:underline}
@media(prefers-reduced-motion:reduce){.ase-auth-form button{transition:none}}
</style>
@endsection
