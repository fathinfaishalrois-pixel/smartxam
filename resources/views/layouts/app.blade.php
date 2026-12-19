<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'AI Smart Exam')</title>
    <script>
        (() => {
            let theme = 'dark';
            try { theme = localStorage.getItem('aise-exam-theme') === 'light' ? 'light' : 'dark'; } catch (_) {}
            document.documentElement.dataset.theme = theme;
        })();
    </script>
    <link rel="stylesheet" href="{{ asset('ai-smart-exam/app.css') }}">
    @stack('head')
</head>
<body>
    <div class="ambient ambient-one" aria-hidden="true"></div>
    <div class="ambient ambient-two" aria-hidden="true"></div>
    <header class="topbar" id="app-topbar">
        <div class="topbar-inner">
            <a class="brand" href="{{ auth()->check() ? route('dashboard') : route('login') }}" aria-label="AI Smart Exam">
                <span class="brand-mark">AI<span>SE</span></span>
                <span class="brand-copy">AI Smart Exam<small>PERSONAL EXAM WORKSPACE</small></span>
            </a>
            @auth
                <nav class="main-nav" aria-label="Navigasi utama">
                    <a href="{{ route('dashboard') }}" class="{{ request()->routeIs('dashboard') ? 'active' : '' }}">Dashboard</a>
                    <a href="{{ route('imports.create') }}" class="{{ request()->routeIs('imports.*') ? 'active' : '' }}">Impor Soal</a>
                    <a href="{{ route('question-sets.index') }}" class="{{ request()->routeIs('question-sets.*') ? 'active' : '' }}">Bank Soal</a>
                </nav>
            @endauth
            <div class="topbar-actions">
                <button type="button" class="theme-toggle nav-theme-toggle" id="theme-toggle" aria-label="Beralih ke mode terang" title="Ganti tema">
                    <span class="theme-toggle-icon" aria-hidden="true">☼</span>
                    <span class="theme-toggle-label">Terang</span>
                </button>
                @auth
                    <span class="local-indicator"><i></i> Lokal</span>
                    <form method="POST" action="{{ route('logout') }}" id="logout-form">@csrf<button class="logout-btn" type="submit">Keluar</button></form>
                @endauth
            </div>
        </div>
    </header>
    <main class="container">
        @if(session('success'))
            <div class="alert success" role="status"><span class="alert-icon">✓</span><div>{{ session('success') }}</div></div>
        @endif
        @if($errors->any())
            <div class="alert error" role="alert"><span class="alert-icon">!</span><div><strong>Periksa kembali data berikut.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div></div>
        @endif
        @yield('content')
    </main>
    <footer class="site-footer"><span>AI SMART EXAM</span><span>Ruang belajar pribadi · Berjalan secara lokal</span></footer>
    @stack('scripts')
    <script src="{{ asset('ai-smart-exam/theme.js') }}" defer></script>
    <script>
    (() => {
        const bar = document.getElementById('app-topbar');
        if (!bar) return;
        let ticking = false;
        const update = () => {
            bar.classList.toggle('is-scrolled', window.scrollY > 28);
            ticking = false;
        };
        window.addEventListener('scroll', () => {
            if (!ticking) { window.requestAnimationFrame(update); ticking = true; }
        }, { passive: true });
        update();
    })();
    </script>
</body>
</html>
