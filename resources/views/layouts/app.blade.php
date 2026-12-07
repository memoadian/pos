<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') - {{ setting('site_name') }}</title>

    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <meta name="theme-color" content="#086780">

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    @include('components.theme-style')
</head>
<body class="bg-slate-100">
    {{-- Impersonation Banner --}}
    @impersonating($guard = null)
    <div class="bg-amber-500 text-white px-4 py-2 flex items-center justify-between sticky top-0 z-[60]">
        <div class="flex items-center gap-2">
            <i class="bi bi-person-badge text-lg"></i>
            <span class="text-sm font-medium">
                Estás impersonando a <strong>{{ auth()->user()->name }}</strong> ({{ auth()->user()->email }})
            </span>
        </div>
        <a href="{{ route('impersonate.leave') }}"
           class="inline-flex items-center gap-2 px-3 py-1.5 bg-white/20 hover:bg-white/30 text-white text-sm font-medium rounded-lg transition-colors">
            <i class="bi bi-box-arrow-left"></i>
            <span>Dejar de impersonar</span>
        </a>
    </div>
    @endImpersonating

    @php $isPos = request()->routeIs('pos.*'); @endphp
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:z-[110] focus:top-2 focus:left-2 focus:bg-white focus:px-4 focus:py-2">
        Saltar al contenido
    </a>
    <div class="flex h-dvh" id="app">
        <!-- Overlay -->
        <div id="overlay" class="fixed inset-0 bg-black/50 z-40 hidden {{ $isPos ? '' : 'md:hidden' }}"></div>

        <!-- Sidebar -->
        <aside
            id="sidebar"
            aria-label="Menú principal"
            class="invisible fixed {{ $isPos ? '' : 'md:visible md:static' }} inset-y-0 left-0 z-50 w-64 max-w-[calc(100%-2rem)] shrink-0 bg-white border-r border-slate-200 -translate-x-full {{ $isPos ? '' : 'md:translate-x-0' }} motion-safe:transition-transform duration-200"
        >
            @include('layouts.sidebar')
        </aside>

        <!-- Main -->
        <main id="main-content" tabindex="-1" class="flex-1 flex flex-col min-w-0">
            <!-- Header -->
            <header class="relative z-[45] h-14 bg-white border-b border-slate-200 flex items-center justify-between gap-2 px-4 md:px-6 flex-shrink-0">
                <div class="flex items-center gap-2 min-w-0">
                    {{-- En el POS el sidebar queda oculto por defecto (mas espacio para vender);
                         este boton lo saca como panel flotante si hace falta navegar a otro lado. --}}
                    <button
                        id="menuBtn"
                        type="button"
                        aria-label="Abrir menú"
                        aria-expanded="false"
                        aria-controls="sidebar"
                        class="{{ $isPos ? '' : 'md:hidden' }} shrink-0 -ml-2 size-11 text-slate-600 hover:bg-slate-100 rounded-lg"
                    >
                        <i class="bi bi-list text-xl" aria-hidden="true"></i>
                    </button>
                    @include('layouts.partials.branch-switcher')
                </div>
                <div class="flex min-w-0 items-center gap-3">
                    <span class="sr-only sm:not-sr-only sm:truncate text-sm text-slate-600">{{ auth()->user()->name }}</span>
                    <div aria-hidden="true" class="w-8 h-8 shrink-0 bg-cyan-600 rounded-full flex items-center justify-center text-white text-sm font-medium">
                        {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                    </div>
                </div>
            </header>

            <!-- Content -->
            <div class="flex-1 overflow-auto p-4 md:p-6">
                @yield('content')
            </div>
        </main>
    </div>

    <!-- Loader -->
    <div id="loader" class="fixed inset-0 bg-white/80 flex items-center justify-center z-[100] hidden">
        <div class="flex flex-col items-center gap-3">
            <i class="bi bi-arrow-repeat text-3xl text-cyan-600 animate-spin"></i>
            <span class="text-sm text-slate-600">Cargando...</span>
        </div>
    </div>

    @include('components.confirm-modal')

    <script>
        const isPosScreen = @json($isPos);
        const menuBtn = document.getElementById('menuBtn');
        const sidebar = document.getElementById('sidebar');
        const overlay = document.getElementById('overlay');
        const mainContent = document.getElementById('main-content');
        const closeMenuBtn = document.getElementById('closeMenuBtn');
        const desktopMenu = window.matchMedia('(min-width: 48rem)');

        function openMenu() {
            sidebar.classList.remove('invisible', '-translate-x-full');
            sidebar.setAttribute('role', 'dialog');
            sidebar.setAttribute('aria-modal', 'true');
            menuBtn.setAttribute('aria-expanded', 'true');
            overlay.classList.remove('hidden');
            mainContent.inert = true;
            closeMenuBtn.focus();
        }

        function closeMenu(restoreFocus = true) {
            sidebar.classList.add('invisible', '-translate-x-full');
            sidebar.removeAttribute('role');
            sidebar.removeAttribute('aria-modal');
            menuBtn.setAttribute('aria-expanded', 'false');
            overlay.classList.add('hidden');
            mainContent.inert = false;
            if (restoreFocus) menuBtn.focus();
        }

        menuBtn.addEventListener('click', openMenu);
        closeMenuBtn.addEventListener('click', () => closeMenu());
        overlay.addEventListener('click', () => closeMenu());
        desktopMenu.addEventListener('change', ({ matches }) => {
            if (matches && !isPosScreen && mainContent.inert) {
                closeMenu(false);
                sidebar.querySelector('nav a').focus();
            }
        });
        sidebar.addEventListener('keydown', (event) => {
            if (!mainContent.inert) return;
            if (event.key === 'Escape') {
                event.preventDefault();
                closeMenu();
            } else if (event.key === 'Tab') {
                const stops = sidebar.querySelectorAll('a[href], button:not(:disabled)');
                const [first, last] = [stops[0], stops[stops.length - 1]];
                if ((event.shiftKey && document.activeElement === first) ||
                    (!event.shiftKey && document.activeElement === last)) {
                    event.preventDefault();
                    (event.shiftKey ? last : first).focus();
                }
            }
        });

        const path = window.location.pathname.replace(/\/$/, '');
        const activeLink = [...sidebar.querySelectorAll('[data-nav]')].find(link =>
            path === link.pathname || path.startsWith(`${link.pathname}/`)
        );
        if (activeLink) {
            activeLink.setAttribute('aria-current', path === activeLink.pathname ? 'page' : 'location');
            activeLink.classList.remove('text-slate-600', 'hover:bg-slate-50');
            activeLink.classList.add('bg-cyan-50', 'text-cyan-700', 'font-semibold');
        }

        const branchSwitcherBtn = document.getElementById('branchSwitcherBtn');
        const branchSwitcherMenu = document.getElementById('branchSwitcherMenu');

        if (branchSwitcherBtn && branchSwitcherMenu) {
            const setBranchMenu = (open) => {
                branchSwitcherMenu.classList.toggle('hidden', !open);
                branchSwitcherBtn.setAttribute('aria-expanded', String(open));
            };
            const switcher = branchSwitcherBtn.parentElement;
            branchSwitcherBtn.addEventListener('click', () => setBranchMenu(branchSwitcherMenu.classList.contains('hidden')));
            document.addEventListener('click', (event) => {
                if (!switcher.contains(event.target)) setBranchMenu(false);
            });
            switcher.addEventListener('focusout', (event) => {
                if (!switcher.contains(event.relatedTarget)) setBranchMenu(false);
            });
            switcher.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && !branchSwitcherMenu.classList.contains('hidden')) {
                    event.preventDefault();
                    event.stopPropagation();
                    setBranchMenu(false);
                    branchSwitcherBtn.focus();
                }
            });
        }

        function showLoader() {
            document.getElementById('loader')?.classList.remove('hidden');
        }

        function hideLoader() {
            document.getElementById('loader')?.classList.add('hidden');
        }
    </script>

    @yield('scripts')
    @stack('scripts')
</body>
</html>
