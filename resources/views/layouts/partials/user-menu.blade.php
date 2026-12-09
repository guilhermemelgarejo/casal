@if (Auth::check())
    <div class="dz-user-block">
        <span class="dz-user-block__initial" aria-hidden="true">{{ mb_strtoupper(mb_substr(Auth::user()->name, 0, 1)) }}</span>
        <div class="dz-user-block__text">
            <div class="dz-user-block__name text-truncate" title="{{ Auth::user()->name }}">{{ Auth::user()->name }}</div>
            <div class="dz-user-block__email text-truncate" title="{{ Auth::user()->email }}">{{ Auth::user()->email }}</div>
        </div>
        <form method="POST" action="{{ route('logout') }}" class="m-0 p-0 ms-auto flex-shrink-0">
            @csrf
            <button type="submit" class="dz-user-logout" title="Sair da conta" aria-label="Sair da conta">
                <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
            </button>
        </form>
    </div>
    <div class="dz-user-links">
        <a href="{{ route('profile.edit') }}" class="dz-user-link">
            <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
            Perfil
        </a>
        @if (Auth::user()->couple_id && Auth::user()->passesCoupleBillingGate())
            <form action="{{ route('onboarding.restart') }}" method="POST" class="d-inline m-0 p-0">
                @csrf
                <button type="submit" class="dz-user-link" title="Iniciar tour guiado do DuoZen">
                    <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    Tour
                </button>
            </form>
        @endif
        @if (Auth::user()->isCasalAdmin())
            <a href="{{ route('admin.subscriptions.index') }}" class="dz-user-link">
                <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                Admin
            </a>
        @endif
    </div>
@endif
