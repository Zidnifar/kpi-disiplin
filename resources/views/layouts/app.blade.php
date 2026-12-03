<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('judul', 'Dashboard') · {{ config('sistem.nama') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo.png') }}">
    <link rel="stylesheet" href="{{ asset('css/kpi.css') }}">
</head>
<body>
@php
    $pengguna = auth()->user();
    $menu = \App\Support\Menu::untuk($pengguna);
@endphp
<div class="app">
    <aside class="sidebar">
        <div class="brand">
            <div class="brand-logo brand-logo-gambar">
                <img src="{{ asset('images/logo.png') }}" alt="Logo PT. Intanwijaya" onerror="this.parentNode.textContent='{{ config('sistem.inisial') }}'">
            </div>
            <div class="brand-teks" title="{{ config('sistem.nama_panjang') }}">
                <strong>{{ config('sistem.nama') }}</strong>
                <span>PT. Intanwijaya Internasional Tbk.</span>
            </div>
        </div>

        @foreach ($menu as $grup)
            @foreach ($grup['item'] as $m)
                @if (isset($m['anak']))
                    <details class="menu-grup" {{ $m['buka'] ? 'open' : '' }}>
                        <summary class="menu-item menu-induk {{ $m['aktif'] ? 'induk-aktif' : '' }}">
                            <x-icon :nama="$m['ikon']" />
                            <span>{{ $m['label'] }}</span>
                            <span class="menu-panah"><x-icon nama="chev" :ukuran="16" /></span>
                        </summary>
                        <div class="submenu">
                            @foreach ($m['anak'] as $a)
                                @if ($a['url'])
                                    <a href="{{ $a['url'] }}" class="submenu-item {{ $a['aktif'] ? 'aktif' : '' }}">{{ $a['label'] }}</a>
                                @else
                                    <span class="submenu-item nonaktif" title="Segera tersedia">{{ $a['label'] }}</span>
                                @endif
                            @endforeach
                        </div>
                    </details>
                @elseif ($m['url'])
                    <a href="{{ $m['url'] }}" class="menu-item {{ $m['aktif'] ? 'aktif' : '' }}">
                        <x-icon :nama="$m['ikon']" />
                        <span>{{ $m['label'] }}</span>
                    </a>
                @else
                    <span class="menu-item nonaktif" title="Segera tersedia">
                        <x-icon :nama="$m['ikon']" />
                        <span>{{ $m['label'] }}</span>
                    </span>
                @endif
            @endforeach
        @endforeach
    </aside>

    <div class="main">
        <header class="topbar">
            <div class="topbar-kiri" style="display: flex; align-items: center; gap: 12px;">
                <button type="button" class="ikon-tombol" data-sidebar-toggle aria-label="Sembunyikan atau tampilkan sidebar" title="Sembunyikan / Tampilkan Sidebar">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect>
                        <line x1="9" y1="3" x2="9" y2="21"></line>
                    </svg>
                </button>
                <h1>@yield('judul', 'Dashboard')</h1>
            </div>
            <div class="topbar-kanan">
                <button type="button" class="ikon-tombol" aria-label="Notifikasi"><x-icon nama="bell" :ukuran="22" /></button>

                <div class="dropdown">
                    <button type="button" class="pengguna-tombol" data-dropdown-tombol aria-haspopup="true">
                        <span class="avatar" style="overflow: hidden;">
                            @if (!empty($pengguna->foto))
                                <img src="{{ $pengguna->foto }}" alt="{{ $pengguna->namaTampil() }}" style="width: 100%; height: 100%; object-fit: cover; border-radius: 50%; display: block;">
                            @else
                                <x-icon nama="user" :ukuran="22" />
                            @endif
                        </span>
                        <span class="pengguna-info">
                            <strong>{{ $pengguna->namaTampil() }}</strong>
                            <span>{{ $pengguna->namaPeran() }}</span>
                        </span>
                        <x-icon nama="chev" :ukuran="16" class="panah" />
                    </button>
                    <div class="dropdown-isi">
                        <a href="{{ route('profil') }}"><x-icon nama="user" :ukuran="18" /> Profil</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit"><x-icon nama="out" :ukuran="18" /> Keluar</button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <main class="konten">
            @if (session('sukses'))
                <div class="alert alert-sukses">{{ session('sukses') }}</div>
            @endif
            @if (session('peringatan'))
                <div class="alert alert-peringatan">{{ session('peringatan') }}</div>
            @endif
            @if (session('galat'))
                <div class="alert alert-galat">{{ session('galat') }}</div>
            @endif
            @yield('isi')
        </main>
    </div>
</div>
<script src="{{ asset('js/kpi.js') }}"></script>
<script>
(function () {
    const kunci = 'kpi_sidebar_mini';
    const appEl = document.querySelector('.app');
    const tombol = document.querySelector('[data-sidebar-toggle]');
    if (!appEl || !tombol) return;

    const mediaMobile = window.matchMedia('(max-width: 768px)');

    const setMini = (aktif) => {
        appEl.classList.toggle('sidebar-mini', aktif);
        tombol.setAttribute('aria-pressed', aktif ? 'true' : 'false');
    };

    const setMobileOpen = (aktif) => {
        appEl.classList.toggle('sidebar-mobile-open', aktif);
        tombol.setAttribute('aria-expanded', aktif ? 'true' : 'false');
    };

    const sesuaikanMode = () => {
        if (mediaMobile.matches) {
            appEl.classList.remove('sidebar-mini');
            setMobileOpen(false);
            tombol.setAttribute('aria-pressed', 'false');
        } else {
            setMobileOpen(false);
            setMini(localStorage.getItem(kunci) === '1');
        }
    };

    sesuaikanMode();
    if (mediaMobile.addEventListener) {
        mediaMobile.addEventListener('change', sesuaikanMode);
    } else {
        mediaMobile.addListener(sesuaikanMode);
    }

    tombol.addEventListener('click', () => {
        if (mediaMobile.matches) {
            setMobileOpen(!appEl.classList.contains('sidebar-mobile-open'));
            return;
        }

        const next = !appEl.classList.contains('sidebar-mini');
        setMini(next);
        localStorage.setItem(kunci, next ? '1' : '0');
    });

    appEl.querySelectorAll('.sidebar a').forEach((tautan) => {
        tautan.addEventListener('click', () => setMobileOpen(false));
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') setMobileOpen(false);
    });
})();
</script>
@stack('skrip')
</body>
</html>