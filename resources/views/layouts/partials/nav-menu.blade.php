@foreach ($dzNavGroups as $dzGroupLabel => $dzGroupItems)
    <div class="dz-nav-section">{{ $dzGroupLabel }}</div>
    <ul class="dz-nav-menu">
        @foreach ($dzGroupItems as $dzItem)
            <li class="dz-nav-item">
                <a href="{{ route($dzItem['route']) }}" class="dz-nav-link {{ request()->routeIs($dzItem['match']) ? 'active' : '' }}" @if (request()->routeIs($dzItem['match'])) aria-current="page" @endif>
                    <span class="dz-nav-link__icon">
                        <svg width="17" height="17" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="{{ $dzItem['icon'] }}"/></svg>
                    </span>
                    <span>{{ $dzItem['label'] }}</span>
                    @if (($dzItem['badge'] ?? 0) > 0)
                        <span class="dz-nav-link__badge" title="Faturas com lembrete">{{ $dzItem['badge'] }}</span>
                    @endif
                </a>
            </li>
        @endforeach
    </ul>
@endforeach
