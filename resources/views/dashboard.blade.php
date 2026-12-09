@php
    try {
        $carbonPeriod = \Carbon\Carbon::createFromFormat('Y-m', $period);
        $periodLabel = $carbonPeriod->locale(app()->getLocale())->translatedFormat('F \d\e Y');
        $prevPeriod = $carbonPeriod->copy()->subMonth()->format('Y-m');
        $nextPeriod = $carbonPeriod->copy()->addMonth()->format('Y-m');
    } catch (\Throwable $e) {
        $periodLabel = $period;
        $prevPeriod = date('Y-m', strtotime('-1 month'));
        $nextPeriod = date('Y-m', strtotime('+1 month'));
    }

    $money = fn ($value) => 'R$ ' . number_format((float) $value, 2, ',', '.');
    $spendingPressurePct = (float) (($plannedIncomeResolved ?? 0) > 0 ? (((float) $totalExpense / (float) $plannedIncomeResolved) * 100) : 0);
    $spendingPressureBar = $spendingPressurePct > 0 ? max(4, min(100, $spendingPressurePct)) : 0;
    
    $savingsRatePct = $totalIncome > 0 && $netResult > 0 ? round(($netResult / $totalIncome) * 100, 1) : 0;

    $totalAccountsBalance = (float) ($couple->accounts()->where('kind', '!=', 'credit_card')->sum('balance') ?? 0);
    
    // Nomes e dados do casal
    $user1Name = $user1 ? $user1->name : 'Você';
    $user1Short = $user1 ? explode(' ', $user1->name)[0] : 'Você';
    $user2Name = $user2 ? $user2->name : 'Parceiro(a)';
    $user2Short = $user2 ? explode(' ', $user2->name)[0] : 'Parceiro(a)';

    // Divisão percentual de despesas
    $totalUsersExpense = $user1Expense + $user2Expense;
    $user1Pct = $totalUsersExpense > 0 ? round(($user1Expense / $totalUsersExpense) * 100, 1) : 50;
    $user2Pct = $totalUsersExpense > 0 ? (100 - $user1Pct) : 50;
    
    // Sugestão de compensação 50/50
    $halfTarget = $totalUsersExpense / 2;
    $settlementAmount = abs($user1Expense - $halfTarget);
    $settlementDebtor = $user1Expense < $user2Expense ? $user1Short : $user2Short;
    $settlementCreditor = $user1Expense < $user2Expense ? $user2Short : $user1Short;
@endphp
<x-app-layout :installment-groups-modal-payload="$installmentGroupsModalPayload ?? []" :tx-cofrinho-prefill="$txCofrinhoPrefill ?? null" :tx-recurring-prefill="$txRecurringPrefill ?? null">
    <x-slot name="header">
        <div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <h1 class="dz-page-title dashboard-title mb-0">Painel Financeiro</h1>
                @if ($showAlert)
                    <button type="button" id="dashboard-spending-alert-badge" class="badge rounded-pill bg-danger-subtle text-danger border border-danger-subtle d-inline-flex align-items-center gap-1.5 text-decoration-none shadow-none" style="font-size: 0.72rem; font-weight: 600; padding: 0.25rem 0.6rem; cursor: pointer; display: none;" title="Atenção aos gastos: {{ number_format($thresholdPercentage, 0) }}% da renda atingida. Clique para ver detalhes.">
                        <span style="font-size: 0.78rem;"><x-dz-icon name="alert" /></span>
                        <span>Alerta de gastos</span>
                        <svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" style="opacity: 0.7;"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <script>
                        try {
                            if (localStorage.getItem('duozen_spending_alert_collapsed') === 'true') {
                                document.getElementById('dashboard-spending-alert-badge').style.display = 'inline-flex';
                            }
                        } catch (e) {}
                    </script>
                @endif
            </div>
            <div style="font-size: 0.85rem; color: var(--dz-text-secondary); margin-top: 0.15rem;">
                Visão geral para <span class="fw-semibold text-body">{{ $couple->name ?? 'o casal' }}</span>
            </div>
        </div>
    </x-slot>


    <!-- ALERTAS DO SISTEMA -->
    @if (session('success'))
        <x-alert type="success" class="mb-3" :message="session('success')" />
    @endif
    @if (session('error'))
        <x-alert type="danger" class="mb-3" :message="session('error')" />
    @endif
    @if (! empty($txRecurringPrefillBlockedReason ?? null))
        <x-alert type="warning" class="mb-3">
            <p class="small mb-0">{{ $txRecurringPrefillBlockedReason }}</p>
        </x-alert>
    @endif
    @if (! empty($txCofrinhoPrefillBlockedReason ?? null))
        <x-alert type="warning" class="mb-3">
            <p class="small mb-0">{{ $txCofrinhoPrefillBlockedReason }}</p>
        </x-alert>
    @endif
    @if (! empty($focusTransactionId))
        <div class="alert alert-info border-0 shadow-sm mb-3 d-flex align-items-center justify-content-between gap-2 rounded-4">
            <p class="small mb-0">
                A mostrar apenas o lançamento aberto a partir da fatura.
                <a href="{{ route('dashboard', array_filter(['period' => $period, 'account_id' => $filterAccountId])) }}" class="fw-semibold text-decoration-underline">Ver todos os lançamentos deste filtro</a>.
            </p>
        </div>
    @endif
    @if ($filteredRegularAccountBalance !== null)
        <div class="dz-card p-3 mb-4 d-flex align-items-center gap-3" style="background: var(--dz-bg-card); border-radius: var(--dz-radius-lg); border: 1px solid var(--dz-border);">
            <div style="font-size: 1.5rem;"><x-dz-icon name="bank" /></div>
            <div class="min-w-0">
                <span class="small text-secondary d-block">Saldo da conta</span>
                <strong class="h5 mb-0 fw-bold dz-privacy-blur {{ $filteredRegularAccountBalance >= 0 ? 'text-success' : 'text-danger' }}">
                    R$ {{ number_format($filteredRegularAccountBalance, 2, ',', '.') }}
                </strong>
                <span class="small text-secondary d-block" style="font-size: 0.75rem;">Considera todos os lançamentos da conta, não apenas o período selecionado.</span>
            </div>
        </div>
    @endif
    @if ($showAlert)
        <!-- Alerta de Limite de Gastos: Versão Completa (Padrão) -->
        <div id="dashboard-spending-alert-full" class="alert alert-danger border-0 shadow-sm mb-4 d-flex align-items-start gap-3 rounded-4" role="alert">
            <div class="rounded-3 bg-danger-subtle text-danger d-flex align-items-center justify-content-center flex-shrink-0 p-2">
                <svg width="24" height="24" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
            </div>
            <div class="flex-grow-1 min-w-0">
                <h3 class="h6 text-danger-emphasis mb-1 fw-bold">Atenção com os gastos do mês!</h3>
                <p class="small mb-0 text-danger">
                    Vocês atingiram <strong>{{ number_format($thresholdPercentage, 0) }}%</strong> da renda planejada (R$ <span class="duozen-privacy-blur">{{ number_format($thresholdAmount, 2, ',', '.') }}</span>). Gastos atuais somam <strong class="duozen-privacy-blur">R$ {{ number_format($totalExpense, 2, ',', '.') }}</strong>.
                </p>
            </div>
            <button type="button" class="btn-close flex-shrink-0 ms-auto mt-1" id="btn-collapse-spending-alert" aria-label="Minimizar aviso" title="Minimizar aviso"></button>
        </div>

        <script>
            (function() {
                var fullAlert = document.getElementById('dashboard-spending-alert-full');
                var badgeAlert = document.getElementById('dashboard-spending-alert-badge');
                var btnCollapse = document.getElementById('btn-collapse-spending-alert');

                // Aplicar estado salvo no navegador imediatamente para evitar flickering
                try {
                    if (localStorage.getItem('duozen_spending_alert_collapsed') === 'true') {
                        if (fullAlert) {
                            fullAlert.style.display = 'none';
                            fullAlert.classList.remove('d-flex');
                        }
                        if (badgeAlert) {
                            badgeAlert.style.display = 'inline-flex';
                        }
                    }
                } catch (e) {}

                // Minimizar para badge no topo ao clicar no 'X'
                if (btnCollapse && fullAlert) {
                    btnCollapse.addEventListener('click', function (e) {
                        e.preventDefault();
                        e.stopPropagation();
                        fullAlert.style.display = 'none';
                        fullAlert.classList.remove('d-flex');
                        if (badgeAlert) {
                            badgeAlert.style.display = 'inline-flex';
                        }
                        try {
                            localStorage.setItem('duozen_spending_alert_collapsed', 'true');
                        } catch (err) {}
                    });
                }

                // Expandir para versão completa ao clicar no badge do título
                if (badgeAlert && fullAlert) {
                    badgeAlert.addEventListener('click', function (e) {
                        e.preventDefault();
                        e.stopPropagation();
                        badgeAlert.style.display = 'none';
                        fullAlert.style.display = 'flex';
                        fullAlert.classList.add('d-flex');
                        try {
                            localStorage.removeItem('duozen_spending_alert_collapsed');
                        } catch (err) {}
                    });
                }
            })();
        </script>
    @endif

    <!-- 1. CARDS DE KPIS & MÉTRICAS -->
    <section class="dz-kpi-grid">
        <!-- KPI 1: Saldo em Contas -->
        <div class="dz-card dz-kpi-card">
            <div class="dz-kpi-card__head">
                <span class="dz-kpi-card__label">Saldo em Contas</span>
                <div class="dz-kpi-card__icon-box dz-kpi-card__icon-box--primary">
                    <x-dz-icon name="bank" />
                </div>
            </div>
            <div>
                <div class="dz-kpi-card__value dz-privacy-blur">{{ $money($totalAccountsBalance) }}</div>
                <div class="dz-kpi-card__footer">
                    <span>Total em Contas Correntes</span>
                    <a href="{{ route('accounts.index') }}" title="Ver contas" style="color: var(--dz-primary); font-weight: 700; text-decoration: none;">Ver contas <x-dz-icon name="chevron" class="dz-link-chevron" /></a>
                </div>
            </div>
        </div>

        <!-- KPI 2: Receitas do Mês -->
        <div class="dz-card dz-kpi-card">
            <div class="dz-kpi-card__head">
                <span class="dz-kpi-card__label">Entradas</span>
                <div class="dz-kpi-card__icon-box dz-kpi-card__icon-box--success">
                    <span class="dz-dot dz-dot--success" aria-hidden="true"></span>
                </div>
            </div>
            <div>
                <div class="dz-kpi-card__value text-success dz-privacy-blur" id="dz-kpi-income">{{ $money($totalIncome) }}</div>
                @php
                    $incomePct = ($plannedIncomeResolved ?? 0) > 0 ? min(100, round(($totalIncome / $plannedIncomeResolved) * 100, 1)) : 100;
                @endphp
                <div class="dz-progress-bar">
                    <div class="dz-progress-bar__fill dz-progress-bar__fill--success" style="width: {{ $incomePct }}%;"></div>
                </div>
                <div class="dz-kpi-card__footer" style="margin-top: 0.5rem;">
                    <span>Planejado: <strong class="dz-privacy-blur">{{ $money($plannedIncomeResolved ?? 0) }}</strong></span>
                    <span style="font-weight: 700; color: var(--dz-success);">{{ $incomePct }}%</span>
                </div>
            </div>
        </div>

        <!-- KPI 3: Despesas do Mês -->
        <div class="dz-card dz-kpi-card">
            <div class="dz-kpi-card__head">
                <span class="dz-kpi-card__label">Saídas & Gastos</span>
                <div class="dz-kpi-card__icon-box dz-kpi-card__icon-box--danger">
                    <span class="dz-dot dz-dot--danger" aria-hidden="true"></span>
                </div>
            </div>
            <div>
                <div class="dz-kpi-card__value text-danger dz-privacy-blur" id="dz-kpi-expense">{{ $money($totalExpense) }}</div>
                <div class="dz-progress-bar">
                    <div class="dz-progress-bar__fill {{ $spendingPressurePct >= $thresholdPercentage ? 'dz-progress-bar__fill--danger' : ($spendingPressurePct >= 60 ? 'dz-progress-bar__fill--warning' : 'dz-progress-bar__fill--success') }}" 
                         id="dz-kpi-pressure-bar" 
                         style="width: {{ $spendingPressureBar }}%;"></div>
                </div>
                <div class="dz-kpi-card__footer" style="margin-top: 0.5rem;">
                    <span id="dz-kpi-pressure">{{ number_format($spendingPressurePct, 1, ',', '.') }}% da renda</span>
                    <span style="font-size: 0.72rem; color: var(--dz-warning); font-weight: 700;">Alerta em {{ number_format($thresholdPercentage, 0) }}%</span>
                </div>
            </div>
        </div>

        <!-- KPI 4: Resultado Líquido -->
        <div class="dz-card dz-kpi-card">
            <div class="dz-kpi-card__head">
                <span class="dz-kpi-card__label">Resultado do Mês</span>
                <div class="dz-kpi-card__icon-box dz-kpi-card__icon-box--warning">
                    <x-dz-icon name="star" />
                </div>
            </div>
            <div>
                <div class="dz-kpi-card__value {{ $netResult >= 0 ? 'text-success' : 'text-danger' }} dz-privacy-blur" id="dz-kpi-result">
                    {{ $money($netResult) }}
                </div>
                <div class="dz-kpi-card__footer">
                    <span style="font-weight: 700; color: {{ $netResult >= 0 ? 'var(--dz-success)' : 'var(--dz-danger)' }};">
                        {{ $netResult >= 0 ? 'Poupança: ' . $savingsRatePct . '%' : 'Déficit no período' }}
                    </span>
                    <span>{{ $periodTransactionCount }} lançamento(s)</span>
                </div>
            </div>
        </div>

        <!-- KPI 5: Orçamento Diário Restante -->
        @if ($dailyBudgetForecast)
            @php
                $dbfStatus = $dailyBudgetForecast['status'];
                $dbfAccentColor = match($dbfStatus) {
                    'healthy' => 'var(--dz-success)',
                    'warning' => 'var(--dz-warning)',
                    'deficit' => 'var(--dz-danger)',
                    default => 'var(--dz-primary)',
                };
                $dbfValueClass = match($dbfStatus) {
                    'healthy' => 'text-success',
                    'warning' => 'text-warning',
                    'deficit' => 'text-danger',
                    default => 'text-primary',
                };
            @endphp
            <div class="dz-card dz-kpi-card dz-forecast-card">
                <div class="dz-kpi-card__head">
                    <span class="dz-kpi-card__label">Orçamento Diário</span>
                    <div class="dz-kpi-card__icon-box" style="background: rgba(31, 58, 95, 0.12); color: var(--dz-primary);">
                        <x-dz-icon name="target" />
                    </div>
                </div>
                <div>
                    <div class="d-flex align-items-baseline gap-1">
                        <div class="dz-kpi-card__value {{ $dbfValueClass }} dz-privacy-blur">
                            {{ $money($dailyBudgetForecast['daily_budget']) }}
                        </div>
                        <span style="font-size: 0.8rem; font-weight: 600; color: var(--dz-text-secondary);">/ dia</span>
                    </div>
                    <div class="dz-progress-bar" style="margin-top: 0.45rem;">
                        <div class="dz-progress-bar__fill" style="background: {{ $dbfAccentColor }}; width: {{ min(100, $dailyBudgetForecast['committed_pct']) }}%;"></div>
                    </div>
                    <div class="dz-kpi-card__footer" style="margin-top: 0.5rem;">
                        <span>
                            @if ($dbfStatus === 'deficit')
                                <span class="text-danger fw-bold">Déficit previsto</span>
                            @else
                                <strong class="dz-privacy-blur">{{ $money($dailyBudgetForecast['free_amount']) }}</strong> livre
                            @endif
                        </span>
                        <span class="badge rounded-pill bg-light text-secondary border dz-kpi-days" style="font-size: 0.65rem; padding: 0.15rem 0.4rem;" title="{{ $dailyBudgetForecast['days_remaining_current_month'] }} dias restantes em {{ ucfirst($dailyBudgetForecast['current_month_label']) }} (contando hoje)">
                            {{ $dailyBudgetForecast['days_remaining_current_month'] }}d rest.
                        </span>
                        <button type="button" class="btn btn-link p-0 text-decoration-none" title="Ver composição do orçamento diário" style="color: var(--dz-primary); font-weight: 700; font-size: 0.78rem;" data-bs-toggle="modal" data-bs-target="#modalDailyBudgetForecast">
                            Ver composição <x-dz-icon name="chevron" class="dz-link-chevron" />
                        </button>
                    </div>
                </div>
            </div>
        @endif
    </section>

    <!-- 2/3. ÁREA PRINCIPAL (lembretes e lançamentos) + COLUNA LATERAL (contas, cartões e cofrinhos) -->
    <div class="dz-dash-layout">
        <div class="dz-dash-main">
            <!-- 2a. LEMBRETES & PRÓXIMOS VENCIMENTOS -->
            <div class="mb-4">
                @include('partials.rt-reminder-panel', [
                    'reminders' => $recurringReminders ?? collect(),
                    'invoiceReminders' => $creditCardInvoiceReminders ?? collect(),
                    'debtReminders' => $debtReminders ?? collect(),
                    'month' => $month,
                    'year' => $year,
                    'embedded' => true,
                ])
            </div>

            <!-- 2b. ÚLTIMOS LANÇAMENTOS (ATÉ 20 REGISTROS) -->
            @php
                $dashList = !empty($focusTransactionId) ? $transactions : ($recentTransactions ?? $transactions->take(20));
            @endphp
            <div id="lancamentos" class="dz-card dz-anchor-target" style="padding: 1.5rem;">
                <div class="dz-section-head" style="margin-bottom: 1.25rem;">
                    <div>
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <h3 class="dz-section-title">
                                <span><x-dz-icon name="list" /> {{ !empty($focusTransactionId) ? 'Lançamento Selecionado' : 'Últimos Lançamentos' }}</span>
                            </h3>
                            @if($filterAccountId)
                                @php
                                    $activeFilteredAcc = $couple->accounts()->find($filterAccountId);
                                @endphp
                                @if($activeFilteredAcc)
                                    <span class="badge d-inline-flex align-items-center gap-1" style="background: var(--dz-primary-subtle); color: var(--dz-primary); font-size: 0.75rem; padding: 0.35rem 0.65rem; border-radius: 9999px; border: 1px solid var(--dz-primary-border);">
                                        <span>Conta: <strong>{{ $activeFilteredAcc->name }}</strong></span>
                                        <a href="{{ route('dashboard', array_diff_key(request()->query(), ['account_id' => ''])) }}#lancamentos" style="color: var(--dz-primary); text-decoration: none; font-weight: 800; margin-left: 4px;" title="Remover filtro de conta">✕</a>
                                    </span>
                                @endif
                            @endif
                        </div>
                        <span style="font-size: 0.8rem; color: var(--dz-text-secondary); display: block; margin-top: 0.2rem;">
                            {{ count($dashList) }} {{ !empty($focusTransactionId) ? 'lançamento selecionado' : 'último(s) lançamento(s)' }} • {{ ucfirst($periodLabel) }}
                        </span>
                    </div>
                    <a href="{{ route('transactions.index', request()->query()) }}" class="dz-btn dz-btn-primary" style="font-size: 0.82rem; padding: 0.45rem 1rem; text-decoration: none; white-space: nowrap;">
                        Ver todos os lançamentos <x-dz-icon name="chevron" class="dz-link-chevron" />
                    </a>
                </div>

                <!-- Lista de Lançamentos -->
                <div class="list-group list-group-flush" role="list">
                    @include('transactions.partials.transaction-list-rows', [
                        'transactions' => $dashList,
                        'emptyTitle' => 'Nenhum lançamento neste período',
                        'emptyHint' => 'Registre um novo lançamento pelo botão <strong class="fw-medium text-body">Novo</strong>, ou visualize o mês completo.',
                    ])
                </div>
            </div>
        </div>

        <aside class="dz-dash-rail" aria-label="Contas, cartões e cofrinhos">
            <!-- 3a. CONTAS BANCÁRIAS E SALDOS -->
            @php
                $regAccountsList = ($regularAccounts ?? collect(($dashboardAccounts ?? $couple->accounts()->get()))->filter(fn($a) => !$a->isCreditCard()))->sortByDesc(fn($a) => (float) $a->balance)->values();
                $ccAccountsList = $creditCardAccounts ?? collect(($dashboardAccounts ?? $couple->accounts()->get()))->filter(fn($a) => $a->isCreditCard());
            @endphp

            @php
                $dzFilterId = (int) ($filterAccountId ?? 0);
                $dzClearFilterUrl = route('dashboard', array_diff_key(request()->query(), ['account_id' => ''])) . '#lancamentos';
            @endphp

            @if($regAccountsList->isNotEmpty())
                <section class="dz-rail-card">
                    <header class="dz-rail-card__head">
                        <h3 class="dz-rail-card__title">Contas</h3>
                        <span class="dz-rail-card__total dz-privacy-blur">{{ $money($regAccountsList->sum(fn ($a) => (float) $a->balance)) }}</span>
                    </header>
                    <ul class="dz-rail-list">
                        @foreach ($regAccountsList as $acc)
                            @php $isFiltered = $dzFilterId === (int) $acc->id; @endphp
                            <li class="dz-rail-row {{ $isFiltered ? 'is-active' : '' }}">
                                <a class="dz-rail-row__link" href="{{ $isFiltered ? $dzClearFilterUrl : route('dashboard', array_merge(request()->query(), ['account_id' => $acc->id])) . '#lancamentos' }}" title="{{ $isFiltered ? 'Remover filtro desta conta' : 'Filtrar lançamentos desta conta' }}">
                                    <span class="dz-rail-row__mark" style="--mark: {{ $acc->color ?: '#8E8E96' }};" aria-hidden="true"></span>
                                    <span class="dz-rail-row__main">
                                        <span class="dz-rail-row__name">{{ $acc->name }}</span>
                                        <span class="dz-rail-row__meta">
                                            @if ($isFiltered)
                                                Filtrando lançamentos · limpar
                                            @else
                                                Conta corrente{{ $acc->yieldsInterest() ? ' · rende juros' : '' }}
                                            @endif
                                        </span>
                                    </span>
                                    <span class="dz-rail-row__value dz-privacy-blur {{ (float) $acc->balance >= 0 ? '' : 'text-danger' }}">{{ $money($acc->balance) }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                    <footer class="dz-rail-card__foot">
                        @if(($canCreateAccountTransfer ?? false) === true)
                            <button type="button" class="dz-rail-card__action" data-bs-toggle="modal" data-bs-target="#modalAccountTransfer">Transferir</button>
                        @endif
                        <a class="dz-rail-card__action ms-auto" href="{{ route('accounts.index') }}">Gerenciar contas</a>
                    </footer>
                </section>
            @endif

            @if($ccAccountsList->isNotEmpty())
                <section class="dz-rail-card">
                    <header class="dz-rail-card__head">
                        <h3 class="dz-rail-card__title">Cartões de crédito</h3>
                    </header>
                    <ul class="dz-rail-list">
                        @foreach ($ccAccountsList as $acc)
                            @php
                                $hasLimit = $acc->tracksCreditCardLimit();
                                $limitTot = $hasLimit ? (float) $acc->credit_card_limit_total : 0;
                                $limitAvail = $hasLimit ? (float) ($acc->credit_card_limit_available ?? 0) : 0;
                                $limitUsed = max(0, $limitTot - $limitAvail);
                                $percentUsed = $limitTot > 0 ? min(100, round(($limitUsed / $limitTot) * 100)) : 0;

                                $invoiceSummary = $acc->currentOpenInvoiceSummary();
                                $currentInvoice = $invoiceSummary ? (float) ($invoiceSummary['amount'] ?? 0) : (float) $acc->currentInvoiceAmount();
                                if ($currentInvoice <= 0.001) {
                                    $currentInvoice = (float) $transactionsForPeriod->where('account_id', $acc->id)->where('type', 'expense')->sum('amount');
                                }
                                $isFiltered = $dzFilterId === (int) $acc->id;
                            @endphp
                            <li class="dz-rail-row {{ $isFiltered ? 'is-active' : '' }}">
                                <a class="dz-rail-row__link" href="{{ $isFiltered ? $dzClearFilterUrl : route('dashboard', array_merge(request()->query(), ['account_id' => $acc->id])) . '#lancamentos' }}" title="{{ $isFiltered ? 'Remover filtro deste cartão' : 'Filtrar compras deste cartão' }}">
                                    <span class="dz-rail-row__mark" style="--mark: {{ $acc->color ?: '#8E8E96' }};" aria-hidden="true"></span>
                                    <span class="dz-rail-row__main">
                                        <span class="dz-rail-row__name">{{ $acc->name }}</span>
                                        <span class="dz-rail-row__meta">
                                            @if ($isFiltered)
                                                Filtrando compras · limpar
                                            @else
                                                Fatura atual{{ $acc->credit_card_invoice_due_day ? ' · vence dia ' . $acc->credit_card_invoice_due_day : '' }}
                                            @endif
                                        </span>
                                    </span>
                                    <span class="dz-rail-row__value dz-privacy-blur">{{ $money($currentInvoice) }}</span>
                                </a>
                                @if ($hasLimit)
                                    <div class="dz-rail-row__extra">
                                        <div class="dz-rail-bar" role="img" aria-label="{{ $percentUsed }}% do limite usado"><span style="width: {{ $percentUsed }}%;"></span></div>
                                        <span class="dz-rail-row__extra-text">Disponível <strong class="dz-privacy-blur">{{ $money($limitAvail) }}</strong> de <span class="dz-privacy-blur">{{ $money($limitTot) }}</span></span>
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    <footer class="dz-rail-card__foot">
                        <a class="dz-rail-card__action ms-auto" href="{{ route('credit-card-statements.index') }}">Ver faturas</a>
                    </footer>
                </section>
            @endif

            @if($ccAccountsList->isEmpty() && $regAccountsList->isEmpty())
                <section class="dz-rail-card dz-rail-card--empty">
                    <p class="text-secondary mb-2">Nenhuma conta ou cartão cadastrado ainda.</p>
                    <a href="{{ route('accounts.index') }}" class="dz-btn dz-btn-primary">+ Cadastrar Primeira Conta</a>
                </section>
            @endif

            @if(count($cofrinhoRows ?? []) > 0)
                <section class="dz-rail-card">
                    <header class="dz-rail-card__head">
                        <h3 class="dz-rail-card__title">Cofrinhos e metas</h3>
                    </header>
                    <ul class="dz-rail-list">
                        @foreach ($cofrinhoRows as $row)
                            @php
                                $p = $row['project'];
                                $isAsset = $row['is_asset'];
                                $saved = (float) $row['saved'];
                                $invested = (float) $row['invested'];
                                $target = $row['target'] !== null ? (float) $row['target'] : null;
                                $pct = $row['pct'];
                            @endphp
                            <li class="dz-rail-row">
                                <a class="dz-rail-row__link" href="{{ route('cofrinhos.index') }}" title="Aportar ou ver detalhes">
                                    <span class="dz-rail-row__glyph" aria-hidden="true">
                                        @if($p->isBitcoin()) ₿ @elseif($p->asset_type === 'crypto') ⟠ @elseif($p->asset_type === 'stock') <x-dz-icon name="trend-up" /> @elseif($p->asset_type === 'fii') <x-dz-icon name="building" /> @else <x-dz-icon name="coin" /> @endif
                                    </span>
                                    <span class="dz-rail-row__main">
                                        <span class="dz-rail-row__name">{{ $p->name }}</span>
                                        <span class="dz-rail-row__meta">
                                            @if ($isAsset)
                                                {{ rtrim(rtrim(number_format((float) $p->asset_quantity, 8, ',', '.'), '0'), ',') ?: '0' }} {{ $p->assetUnitLabel() }} · investido <span class="dz-privacy-blur">{{ $money($invested) }}</span>
                                            @elseif ($target !== null && $pct !== null)
                                                {{ number_format($pct, 1, ',', '.') }}% de <span class="dz-privacy-blur">{{ $money($target) }}</span>
                                            @else
                                                Sem meta fixa
                                            @endif
                                        </span>
                                    </span>
                                    <span class="dz-rail-row__value dz-privacy-blur">{{ $money($saved) }}</span>
                                </a>
                                @if (! $isAsset && $target !== null && $pct !== null)
                                    <div class="dz-rail-row__extra">
                                        <div class="dz-rail-bar" role="img" aria-label="{{ number_format($pct, 0) }}% da meta"><span style="width: {{ $pct }}%;"></span></div>
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    <footer class="dz-rail-card__foot">
                        <a class="dz-rail-card__action ms-auto" href="{{ route('cofrinhos.index') }}">Ver todos</a>
                    </footer>
                </section>
            @endif
        </aside>
    </div>

    @if (! empty($focusTransactionId))
        @push('scripts')
            <script>
                document.addEventListener('DOMContentLoaded', function () {
                    const row = document.getElementById('dashboard-tx-{{ (int) $focusTransactionId }}');
                    if (row) {
                        row.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    }
                });
            </script>
        @endpush
    @endif
    @include('partials.daily-budget-forecast-modal')
</x-app-layout>