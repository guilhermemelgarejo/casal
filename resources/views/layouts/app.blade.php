<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name', 'DuoZen') }}</title>

    <!-- Google Fonts / Geist -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&display=swap" rel="stylesheet">

    <!-- CSS Base & Assets -->
    @include('layouts.partials.assets')

    <!-- CSS Design System DuoZen 2.0 -->
    <link rel="stylesheet" href="{{ asset('css/concept.css') }}?v={{ file_exists(public_path('css/concept.css')) ? filemtime(public_path('css/concept.css')) : 1 }}">

    <!-- Tema sóbrio (camada final) -->
    @include('layouts.partials.theme')

    <!-- Script de Inicialização Rápida (Tema Escuro & Privacidade para evitar FOUC) -->
    <script>
        (function() {
            try {
                const savedTheme = localStorage.getItem('duozen_concept_theme') || localStorage.getItem('duozen_theme') || 'light';
                document.documentElement.setAttribute('data-theme', savedTheme);

                if (localStorage.getItem('duozen_privacy_mode') === 'true') {
                    document.documentElement.classList.add('duozen-privacy-active', 'dz-privacy-active');
                }
            } catch (e) {}
        })();
    </script>
</head>
@php
    // Grupos da navegação: usados no menu (partial nav-menu) e no sobretítulo da página.
    $dzNavGroups = [
        'Visão geral' => [
            ['route' => 'dashboard', 'match' => 'dashboard*', 'label' => 'Painel', 'icon' => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6'],
            ['route' => 'transactions.index', 'match' => 'transactions*', 'label' => 'Lançamentos', 'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01'],
            ['route' => 'reports.index', 'match' => 'reports*', 'label' => 'Relatórios', 'icon' => 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z'],
        ],
        'Patrimônio' => [
            ['route' => 'accounts.index', 'match' => 'accounts*', 'label' => 'Contas e cartões', 'icon' => 'M3 10h18M7 15h.01M11 15h2M5 6h14a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V8a2 2 0 012-2z'],
            ['route' => 'credit-card-statements.index', 'match' => 'credit-card-statements*', 'label' => 'Faturas de cartão', 'icon' => 'M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z', 'badge' => count($sidebarInvoiceReminders ?? [])],
            ['route' => 'cofrinhos.index', 'match' => 'cofrinhos*', 'label' => 'Cofrinhos e metas', 'icon' => 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z'],
        ],
        'Compromissos' => [
            ['route' => 'recurring-transactions.index', 'match' => 'recurring-transactions*', 'label' => 'Recorrentes', 'icon' => 'M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15'],
            ['route' => 'debts.index', 'match' => 'debts*', 'label' => 'Dívidas e vencimentos', 'icon' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'],
        ],
        'Configurações' => [
            ['route' => 'categories.index', 'match' => 'categories*', 'label' => 'Categorias', 'icon' => 'M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z'],
            ['route' => 'couple.index', 'match' => 'couple*', 'label' => 'Casal', 'icon' => 'M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z'],
            ['route' => 'contact.show', 'match' => 'contact*', 'label' => 'Contato', 'icon' => 'M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z'],
        ],
    ];
    $dzCurrentGroup = null;
    foreach ($dzNavGroups as $dzG => $dzItems) {
        foreach ($dzItems as $dzI) {
            if (request()->routeIs($dzI['match'])) {
                $dzCurrentGroup = $dzG;
            }
        }
    }
@endphp
<body class="dz-concept-body">
    <!-- BARRA SUPERIOR: MARCA, TEMA E PRIVACIDADE -->
    <header class="dz-demo-bar">
        <div class="dz-demo-bar__inner">
            <div class="d-flex align-items-center gap-2 min-w-0">
                <button type="button" class="dz-btn-icon js-dz-open-drawer d-lg-none" title="Abrir menu de navegação" aria-label="Abrir menu" style="width: 34px; height: 34px;">
                    <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <a href="{{ route('dashboard') }}" class="dz-topbar-brand" title="{{ config('app.name', 'DuoZen') }}">
                    <img src="{{ asset('images/duozen-logo.png') }}" alt="{{ config('app.name', 'DuoZen') }}">
                    @if(isset($couple) && $couple)
                        <span class="dz-topbar-brand__sep" aria-hidden="true"></span>
                        <span class="dz-topbar-brand__couple">{{ $couple->name ?? ($user1Short . ($user2 ? ' & ' . $user2Short : '')) }}</span>
                    @endif
                </a>
            </div>

            <div class="d-flex align-items-center gap-2 flex-nowrap ms-auto">
                @if(Auth::check() && Auth::user()->couple_id)
                    <div class="dropdown" id="onboarding-tx-actions">
                        <button type="button" class="dz-btn dz-btn-primary dz-new-btn" data-bs-toggle="dropdown" aria-expanded="false" title="Novo lançamento">
                            <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v14m7-7H5"/></svg>
                            <span class="d-none d-sm-inline">Novo</span>
                            <svg class="d-none d-sm-inline dz-new-btn__chev" width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div class="dropdown-menu dropdown-menu-end dz-new-menu">
                            <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#modalNewTransaction" data-tx-open-preset="expense" title="Registrar uma despesa">
                                <span class="dz-new-menu__icon dz-new-menu__icon--expense" aria-hidden="true"><svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 14l-7 7m0 0l-7-7m7 7V3"/></svg></span>
                                <span><span class="dz-new-menu__title">Despesa</span><span class="dz-new-menu__hint">Compra, conta ou pagamento</span></span>
                            </button>
                            <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#modalNewTransaction" data-tx-open-preset="income" title="Registrar uma receita">
                                <span class="dz-new-menu__icon dz-new-menu__icon--income" aria-hidden="true"><svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 10l7-7m0 0l7 7m-7-7v18"/></svg></span>
                                <span><span class="dz-new-menu__title">Receita</span><span class="dz-new-menu__hint">Salário, reembolso ou entrada</span></span>
                            </button>
                            @if (($canCreateAccountTransfer ?? false) === true)
                                <div class="dropdown-divider"></div>
                                <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#modalAccountTransfer" title="Transferência entre contas correntes">
                                    <span class="dz-new-menu__icon" aria-hidden="true"><svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg></span>
                                    <span><span class="dz-new-menu__title">Transferência</span><span class="dz-new-menu__hint">Entre contas correntes</span></span>
                                </button>
                            @endif
                        </div>
                    </div>
                    <span class="dz-bar-sep d-none d-sm-block" aria-hidden="true"></span>
                @endif
                <!-- Alternador de Tema -->
                <div class="dz-control-group dz-control-group--icons" role="group" aria-label="Tema" title="Alternar entre modo claro e escuro">
                    <button type="button" class="dz-btn-pill" data-dz-theme="light" aria-label="Modo claro">
                        <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                        <span class="visually-hidden">Claro</span>
                    </button>
                    <button type="button" class="dz-btn-pill" data-dz-theme="dark" aria-label="Modo escuro">
                        <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"/></svg>
                        <span class="visually-hidden">Escuro</span>
                    </button>
                </div>

                <!-- Modo Privacidade -->
                <div class="dz-control-group dz-control-group--icons" role="group" aria-label="Privacidade dos valores" title="Ocultar ou exibir valores">
                    <button type="button" class="dz-btn-pill" data-dz-privacy="false" aria-label="Exibir valores">
                        <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                        <span class="visually-hidden">Aberto</span>
                    </button>
                    <button type="button" class="dz-btn-pill" data-dz-privacy="true" aria-label="Ocultar valores">
                        <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/></svg>
                        <span class="visually-hidden">Oculto</span>
                    </button>
                </div>
            </div>
        </div>
    </header>

    <div class="dz-app-layout">

        <!-- MENU LATERAL (DESKTOP) -->
        <aside class="dz-sidebar" aria-label="Menu principal de navegação">
            <nav class="dz-sidebar-nav-wrap" style="flex: 1; overflow-y: auto;">
                @include('layouts.partials.nav-menu')
            </nav>

            <div class="dz-sidebar-footer">
                @include('layouts.partials.user-menu')
            </div>
        </aside>

        <!-- GAVETA DE NAVEGAÇÃO (MOBILE) -->
        <div id="dz-drawer-backdrop" class="dz-drawer-backdrop js-dz-close-drawer"></div>
        <aside id="dz-mobile-drawer" class="dz-mobile-drawer" aria-label="Menu móvel lateral">
            <div class="dz-mobile-drawer__head">
                <a href="{{ route('dashboard') }}" class="dz-topbar-brand">
                    <img src="{{ asset('images/duozen-logo.png') }}" alt="{{ config('app.name', 'DuoZen') }}">
                </a>
                <button type="button" class="dz-btn-icon js-dz-close-drawer" aria-label="Fechar menu">
                    <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            @if(isset($couple) && $couple)
                <div class="dz-drawer-couple">{{ $couple->name ?? ($user1Short . ($user2 ? ' & ' . $user2Short : '')) }}</div>
            @endif

            <nav style="flex: 1; overflow-y: auto;">
                @include('layouts.partials.nav-menu')
            </nav>

            <div class="dz-sidebar-footer">
                @include('layouts.partials.user-menu')
            </div>
        </aside>

        <!-- WORKSPACE PRINCIPAL -->
        <main class="dz-main">
            
            <!-- TOPBAR COM AÇÕES -->
            <div class="dz-topbar">
                <div class="dz-topbar__left">
                    @if ($dzCurrentGroup)
                        <div class="dz-eyebrow">{{ $dzCurrentGroup }}</div>
                    @endif
                    @isset($header)
                        <div class="d-flex align-items-center gap-3 flex-wrap">
                            {{ $header }}
                        </div>
                    @else
                        <div>
                            <h1 class="dz-page-title">{{ config('app.name', 'DuoZen') }}</h1>
                        </div>
                    @endisset
                </div>

                <div class="dz-topbar__right">
                    @isset($actions)
                        {{ $actions }}
                    @endisset
                </div>
            </div>

            <!-- CONTEÚDO PRINCIPAL DA PÁGINA -->
            <div class="dz-page-content-wrapper">
                {{ $slot }}
            </div>
        </main>

        <!-- BARRA DE NAVEGAÇÃO INFERIOR FIXA MOBILE -->
        <nav class="dz-bottom-nav" aria-label="Navegação móvel rápida">
            <a href="{{ route('dashboard') }}" class="dz-bottom-nav__item {{ request()->routeIs('dashboard*') ? 'active' : '' }}">
                <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                <span>Painel</span>
            </a>
            <a href="{{ route('transactions.index') }}" class="dz-bottom-nav__item {{ request()->routeIs('transactions*') ? 'active' : '' }}">
                <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/></svg>
                <span>Lançamentos</span>
            </a>
            @if(Auth::check() && Auth::user()->couple_id)
                <div class="dropup dz-bottom-nav__add-wrap" id="onboarding-tx-actions-mobile">
                    <button type="button" class="dz-bottom-nav__add" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Novo lançamento">
                        <svg width="22" height="22" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v14m7-7H5"/></svg>
                    </button>
                    <div class="dropdown-menu dz-new-menu">
                        <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#modalNewTransaction" data-tx-open-preset="expense">
                            <span class="dz-new-menu__icon dz-new-menu__icon--expense" aria-hidden="true"><svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 14l-7 7m0 0l-7-7m7 7V3"/></svg></span>
                            <span class="dz-new-menu__title">Despesa</span>
                        </button>
                        <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#modalNewTransaction" data-tx-open-preset="income">
                            <span class="dz-new-menu__icon dz-new-menu__icon--income" aria-hidden="true"><svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 10l7-7m0 0l7 7m-7-7v18"/></svg></span>
                            <span class="dz-new-menu__title">Receita</span>
                        </button>
                        @if (($canCreateAccountTransfer ?? false) === true)
                            <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#modalAccountTransfer">
                                <span class="dz-new-menu__icon" aria-hidden="true"><svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg></span>
                                <span class="dz-new-menu__title">Transferência</span>
                            </button>
                        @endif
                    </div>
                </div>
            @endif
            <a href="{{ route('accounts.index') }}" class="dz-bottom-nav__item {{ request()->routeIs('accounts*') ? 'active' : '' }}">
                <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M3 10h18M7 15h.01M11 15h2M5 6h14a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V8a2 2 0 012-2z"/></svg>
                <span>Contas</span>
            </a>
            <button type="button" class="dz-bottom-nav__item js-dz-open-drawer" aria-label="Mais opções">
                <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                <span>Menu</span>
            </button>
        </nav>
    </div>

    <!-- Tour de Onboarding se habilitado -->
    @if (!empty($showOnboardingTour))
        @php
            $onboardingTourJs = public_path('js/onboarding-tour.js');
            $onboardingTourConfig = [
                'dismissUrl' => route('onboarding.dismiss'),
                'csrf' => csrf_token(),
                'route' => optional(request()->route())->getName(),
                'steps' => [
                    [
                        'step' => 1,
                        'total' => 4,
                        'route' => 'dashboard',
                        'selector' => '.dashboard-title',
                        'title' => 'Bem-vindos ao DuoZen',
                        'body' => 'Este é o painel. Nos próximos passos vamos indicar onde cadastrar a primeira conta, criar uma categoria do jeito de vocês e registrar o primeiro lançamento.',
                        'prevUrl' => null,
                        'nextUrl' => route('accounts.index'),
                    ],
                    [
                        'step' => 2,
                        'total' => 4,
                        'route' => 'accounts.index',
                        'selector' => '#btn-new-account',
                        'title' => 'Primeira conta ou cartão',
                        'body' => 'Cadastrem aqui uma conta corrente (Pix, débito, etc.) ou um cartão de crédito. É preciso pelo menos uma conta para lançar movimentos em caixa.',
                        'prevUrl' => route('dashboard'),
                        'nextUrl' => route('categories.index'),
                    ],
                    [
                        'step' => 3,
                        'total' => 4,
                        'route' => 'categories.index',
                        'selector' => '#btn-new-category',
                        'title' => 'Categorias',
                        'body' => 'Já criamos categorias iniciais (Alimentação, Moradia, …). Vocês podem acrescentar as de vocês em Nova categoria ou usar as existentes nos lançamentos.',
                        'prevUrl' => route('accounts.index'),
                        'nextUrl' => route('dashboard') . '?onboarding=tx',
                    ],
                    [
                        'step' => 4,
                        'total' => 4,
                        'route' => 'dashboard',
                        'whenQuery' => ['onboarding' => 'tx'],
                        'selector' => '#onboarding-tx-actions, #onboarding-tx-actions-mobile',
                        'title' => 'Primeiro lançamento',
                        'body' => 'Use o botão Novo para registrar uma receita ou despesa. Escolham conta, categorias e valores — o painel e o orçamento atualizam a partir daqui.',
                        'prevUrl' => route('categories.index'),
                        'nextUrl' => null,
                    ],
                ],
            ];
        @endphp
        <script>
            window.__DUOZEN_ONBOARDING__ = @json($onboardingTourConfig);
        </script>
        <script src="{{ asset('js/onboarding-tour.js') }}?v={{ file_exists($onboardingTourJs) ? filemtime($onboardingTourJs) : 1 }}" defer></script>
    @endif

    <!-- Modais Globais de Lançamentos e Transferências -->
    @if(Auth::check() && Auth::user()->couple_id)
        @include('transactions.partials.transaction-modals')
        @include('accounts.partials.account-transfer-modal')
    @endif

    <!-- Scripts do sistema -->
    @include('layouts.partials.scripts')
    <script src="{{ asset('js/concept.js') }}?v={{ file_exists(public_path('js/concept.js')) ? filemtime(public_path('js/concept.js')) : 1 }}"></script>
    @stack('scripts')
</body>
</html>

