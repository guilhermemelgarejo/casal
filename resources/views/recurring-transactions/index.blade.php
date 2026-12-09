@php
    /** @var \Illuminate\Support\Collection<int, \App\Models\RecurringTransaction> $items */
    $dummyRtId = 888888888;
    $rtUpdateUrlTemplate = route('recurring-transactions.update', ['recurringTransaction' => $dummyRtId]);
@endphp
<x-app-layout>
    <x-slot name="header">
        <div>
            <h1 class="dz-page-title">Lançamentos Recorrentes</h1>
            <div style="font-size: 0.85rem; color: var(--dz-text-secondary); margin-top: 0.15rem;">
                Modelos de despesas fixas e atalhos rápidos de lançamento
            </div>
        </div>
    </x-slot>

    <x-slot name="actions">
        <button
            type="button"
            class="dz-btn dz-btn-primary js-rt-open-new"
            title="Criar modelo de lançamento recorrente"
            data-bs-toggle="modal"
            data-bs-target="#modalRecurringForm"
            id="btnRtNew"
        >
            <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
            Novo Modelo
        </button>
    </x-slot>

    @php
        $rtTotal = $items->count();
        $rtActive = $items->where('is_active', true)->count();
        $rtPendingCount = $pendingReminders->count();
        $rtPendingIncomeCount = $pendingReminders->where('type', 'income')->count();
        $rtPendingExpenseCount = $pendingReminders->where('type', 'expense')->count();
        $rtIncomeTotal = (float) $items->where('type', 'income')->where('is_active', true)->sum(fn ($item) => (float) $item->amount);
        $rtExpenseTotal = (float) $items->where('type', 'expense')->where('is_active', true)->sum(fn ($item) => (float) $item->amount);
        $rtCardCount = $items->where('funding', \App\Models\RecurringTransaction::FUNDING_CREDIT_CARD)->count();
    @endphp

    <div class="container-xxl py-4 px-3 px-lg-4 rt-page">
        @if (session('success'))
            <x-alert type="success" class="mb-4" :message="session('success')" />
        @endif
        @if (session('error'))
            <x-alert type="danger" class="mb-4" :message="session('error')" />
        @endif

        <!-- TOP KPIS DUOZEN 2.0 -->
        <section class="dz-kpi-grid mb-4">
            <!-- Despesas Recorrentes -->
            <div class="dz-card dz-kpi-card">
                <div class="dz-kpi-card__head">
                    <span class="dz-kpi-card__label">Despesas Previstas</span>
                    <div class="dz-kpi-card__icon-box dz-kpi-card__icon-box--danger">
                        <span class="dz-dot dz-dot--danger" aria-hidden="true"></span>
                    </div>
                </div>
                <div>
                    <div class="dz-kpi-card__value text-danger dz-privacy-blur">
                        R$ {{ number_format($rtExpenseTotal, 2, ',', '.') }}
                    </div>
                    <div class="dz-kpi-card__footer">
                        <span>Previsão de saída mensal</span>
                    </div>
                </div>
            </div>

            <!-- Receitas Recorrentes -->
            <div class="dz-card dz-kpi-card">
                <div class="dz-kpi-card__head">
                    <span class="dz-kpi-card__label">Receitas Previstas</span>
                    <div class="dz-kpi-card__icon-box dz-kpi-card__icon-box--success">
                        <span class="dz-dot dz-dot--success" aria-hidden="true"></span>
                    </div>
                </div>
                <div>
                    <div class="dz-kpi-card__value text-success dz-privacy-blur">
                        R$ {{ number_format($rtIncomeTotal, 2, ',', '.') }}
                    </div>
                    <div class="dz-kpi-card__footer">
                        <span>Previsão de entrada mensal</span>
                    </div>
                </div>
            </div>

            <!-- Modelos Ativos -->
            <div class="dz-card dz-kpi-card">
                <div class="dz-kpi-card__head">
                    <span class="dz-kpi-card__label">Modelos Recorrentes</span>
                    <div class="dz-kpi-card__icon-box dz-kpi-card__icon-box--primary">
                        <x-dz-icon name="repeat" />
                    </div>
                </div>
                <div>
                    <div class="dz-kpi-card__value" style="color: var(--dz-text-title);">
                        {{ $rtTotal }}
                    </div>
                    <div class="dz-kpi-card__footer">
                        <span>{{ $rtActive }} ativo(s) • {{ $rtCardCount }} no cartão</span>
                    </div>
                </div>
            </div>

            <!-- Pendentes no Mês -->
            <div class="dz-card dz-kpi-card">
                <div class="dz-kpi-card__head">
                    <span class="dz-kpi-card__label">Lembretes Pendentes</span>
                    <div class="dz-kpi-card__icon-box dz-kpi-card__icon-box--warning">
                        <x-dz-icon name="bell" />
                    </div>
                </div>
                <div>
                    <div class="dz-kpi-card__value {{ $rtPendingCount > 0 ? 'text-warning' : 'text-success' }}">
                        {{ $rtPendingCount }}
                    </div>
                    <div class="dz-kpi-card__footer">
                        @if($rtPendingCount > 0)
                            <span>{{ $rtPendingExpenseCount }} despesa(s) • {{ $rtPendingIncomeCount }} receita(s)</span>
                        @else
                            <span>Todos lançados!</span>
                        @endif
                    </div>
                </div>
            </div>
        </section>

            <section class="card border-0 shadow-sm overflow-hidden tx-index-card rt-list-shell">
                <div class="tx-index-head px-4 py-3">
                    <div class="d-flex flex-wrap align-items-start justify-content-between gap-3">
                        <div class="rt-list-head-title min-w-0">
                            <span class="rt-list-head-icon" aria-hidden="true">
                                <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" /></svg>
                            </span>
                            <div class="min-w-0">
                                <span class="rt-section-kicker">Recorrência</span>
                                <h3 class="h5 mb-1 fw-semibold">Seus modelos</h3>
                                <p class="small text-secondary mb-0">O <strong class="fw-medium text-body">dia do mês</strong> sugere a data ao abrir o Painel; em meses curtos usa-se o último dia possível.</p>
                            </div>
                        </div>
                        @if($rtTotal > 0)
                            <div class="d-flex flex-wrap gap-2 justify-content-end flex-shrink-0" role="group" aria-label="Resumo dos modelos">
                                <span class="rt-stat-pill">
                                    <span class="rt-stat-pill__value">{{ $rtTotal }}</span>
                                    <span class="rt-stat-pill__label">{{ $rtTotal === 1 ? 'modelo' : 'modelos' }}</span>
                                </span>
                                <span class="rt-stat-pill rt-stat-pill--success">
                                    <span class="rt-stat-pill__value">{{ $rtActive }}</span>
                                    <span class="rt-stat-pill__label">ativos</span>
                                </span>
                                @if($rtPendingCount > 0)
                                    <span class="rt-stat-pill rt-stat-pill--warning">
                                        <span class="rt-stat-pill__value">{{ $rtPendingCount }}</span>
                                        <span class="rt-stat-pill__label">pendentes</span>
                                    </span>
                                @endif
                            </div>
                        @endif
                    </div>
                </div>

                <div class="rt-list-shell__body p-3 p-lg-4">
                    @if($items->isEmpty())
                        <div class="rt-empty text-center px-4 py-5">
                            <div class="rt-empty__icon mx-auto mb-3" aria-hidden="true">
                                <svg xmlns="http://www.w3.org/2000/svg" width="40" height="40" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" /></svg>
                            </div>
                            <p class="fw-semibold text-body mb-1">Nenhum modelo ainda</p>
                            <p class="small text-secondary mb-4 mx-auto" style="max-width: 22rem;">Crie o primeiro para aluguel, assinaturas ou salários — depois use o lembrete para lançar no mês.</p>
                            <button type="button" class="btn btn-primary rounded-pill px-4 js-rt-open-new" title="Criar modelo de lançamento recorrente" data-bs-toggle="modal" data-bs-target="#modalRecurringForm">
                                Criar primeiro modelo
                            </button>
                        </div>
                    @else
                        <div class="row g-3">
                            @foreach($items as $item)
                                @php
                                    $accent = $item->account?->color ?? ($item->type === 'income' ? '#198754' : '#0d6efd');
                                    $isMultiple = (bool) $item->is_multiple;
                                    $pendingThisMonth = $item->is_active && ! $isMultiple && ! $item->hasGeneratedForCalendarMonth(now()->year, now()->month);
                                    $monthCount = $isMultiple ? $item->generatedTransactions()->whereYear('date', now()->year)->whereMonth('date', now()->month)->count() : 0;
                                    $isCard = $item->funding === \App\Models\RecurringTransaction::FUNDING_CREDIT_CARD;
                                @endphp
                                <div class="col-12 col-lg-6">
                                    <article class="card border-0 rt-item-card shadow-sm overflow-hidden h-100" style="--rt-accent: {{ $accent }}">
                                <div class="rt-item-card__accent" aria-hidden="true"></div>
                                <div class="card-body p-0 d-flex flex-column h-100">
                                    <div class="rt-item-card__top px-3 px-sm-4 pt-3 pb-3">
                                        <div class="d-flex flex-wrap align-items-start justify-content-between gap-3">
                                            <div class="d-flex align-items-start gap-3 min-w-0 flex-grow-1">
                                                <div class="rt-item-card__avatar flex-shrink-0 text-white" style="background-color: {{ $accent }}">
                                                    @if($isCard)
                                                        <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z" /></svg>
                                                    @else
                                                        <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" /></svg>
                                                    @endif
                                                </div>
                                                <div class="min-w-0 flex-grow-1">
                                                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                                        <h3 class="rt-item-card__title mb-0 text-truncate">{{ $item->description }}</h3>
                                                        <span class="rt-item-card__type {{ $item->type === 'income' ? 'rt-item-card__type--income' : 'rt-item-card__type--expense' }}">
                                                            {{ $item->type === 'income' ? 'Receita' : 'Despesa' }}
                                                        </span>
                                                        @if($isMultiple)
                                                            <span class="badge rounded-pill text-bg-info text-dark-emphasis" style="font-size: 0.72rem;">Múltiplo</span>
                                                        @endif
                                                        @if($item->is_active)
                                                            <span class="rt-item-card__badge rt-item-card__badge--ok">Ativo</span>
                                                        @else
                                                            <span class="rt-item-card__badge">Inativo</span>
                                                        @endif
                                                        @if($isMultiple)
                                                            @if($monthCount > 0)
                                                                <span class="rt-item-card__badge rt-item-card__badge--done">{{ $monthCount }}x no mês</span>
                                                            @else
                                                                <span class="rt-item-card__badge rt-item-card__badge--pending">Disponível</span>
                                                            @endif
                                                        @elseif($pendingThisMonth)
                                                            <span class="rt-item-card__badge rt-item-card__badge--pending">Pendente no mês</span>
                                                        @elseif($item->is_active)
                                                            <span class="rt-item-card__badge rt-item-card__badge--done">Registrado no mês</span>
                                                        @endif
                                                    </div>
                                                    <p class="rt-item-card__meta small mb-0">
                                                        <span class="rt-item-card__amount">R$ {{ number_format((float) $item->amount, 2, ',', '.') }}</span>
                                                        @if($isMultiple)
                                                            <span class="text-secondary">· Atalho (dia atual)</span>
                                                        @else
                                                            <span class="text-secondary">· Dia {{ $item->day_of_month }}</span>
                                                        @endif
                                                        <span class="text-secondary">· {{ $item->account?->name ?? 'Conta' }}</span>
                                                        @if($item->funding === \App\Models\RecurringTransaction::FUNDING_ACCOUNT && $item->payment_method)
                                                            <span class="text-secondary">· {{ $item->payment_method }}</span>
                                                        @endif
                                                    </p>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="rt-item-card__body px-3 px-sm-4 pb-4 d-flex flex-column flex-grow-1">
                                        <p class="rt-item-card__cats-label small text-secondary text-uppercase fw-semibold mb-2">Categorias</p>

                                        <div class="d-flex flex-wrap align-items-center gap-2">
                                            <div class="rt-item-card__chips flex-grow-1 min-w-0">
                                                @forelse($item->categorySplits as $sp)
                                                    @php $c = $sp->category; @endphp
                                                    <span
                                                        class="rt-cat-chip"
                                                        @if($c?->color) style="--rt-cat-chip-color: {{ $c->color }}" @endif
                                                    >{{ $c?->name ?? '—' }}</span>
                                                @empty
                                                    <span class="rt-cat-chip rt-cat-chip--muted">Sem categorias</span>
                                                @endforelse
                                            </div>

                                            <div class="rt-item-card__toolbar d-flex flex-wrap align-items-center gap-2 justify-content-end flex-shrink-0 ms-auto">
                                                @if($isMultiple || !$item->hasGeneratedForCalendarMonth(now()->year, now()->month))
                                                    <a href="{{ route('dashboard', ['prefill_recurring' => $item->id, 'period' => now()->format('Y-m')]) }}" class="btn btn-sm rt-item-card__btn-primary rounded-pill px-3" data-bs-toggle="tooltip" data-bs-placement="top" title="Ir ao painel com este modelo pré-preenchido">Criar lançamento</a>
                                                @endif
                                                <button
                                                    type="button"
                                                    class="btn btn-sm rt-item-card__btn-edit rounded-pill px-3 btn-rt-edit"
                                                    data-bs-toggle="tooltip"
                                                    data-bs-placement="top"
                                                    title="Alterar valor, dia, conta ou categorias do modelo"
                                                    data-rt-edit-id="{{ $item->id }}"
                                                >Editar</button>
                                                <form method="POST" action="{{ route('recurring-transactions.destroy', $item) }}" class="d-inline" data-confirm-title="Remover modelo" data-confirm="Remover este modelo? Lançamentos já gerados não serão apagados." data-confirm-accept="Sim, remover" data-confirm-cancel="Cancelar">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-sm rt-item-card__btn-delete rounded-pill px-3" data-bs-toggle="tooltip" data-bs-placement="top" title="Remover este modelo (os lançamentos já criados permanecem no histórico)">Excluir</button>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                    </article>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </section>
        </div>
    </div>

    @php
        $isEditingRt = (bool) (old('recurring_id') || old('_method') === 'PUT');
        $editRtId = old('recurring_id');
        $rtFormAction = $isEditingRt && $editRtId
            ? route('recurring-transactions.update', ['recurringTransaction' => $editRtId])
            : route('recurring-transactions.store');

        $rtAllocVisibleRows = 1;
        for ($r = 0; $r < 5; $r++) {
            $ov = old('category_allocations.'.$r.'.category_id');
            $oa = old('category_allocations.'.$r.'.amount');
            if (($ov !== null && $ov !== '') || ($oa !== null && $oa !== '')) {
                $rtAllocVisibleRows = max($rtAllocVisibleRows, $r + 1);
            }
        }
    @endphp
    <div class="modal fade" id="modalRecurringForm" tabindex="-1" aria-labelledby="modalRecurringFormLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
            <div class="modal-content border-0 shadow rt-modal-content">
                <div class="modal-header border-0 pb-0 rt-modal-head">
                    <div>
                        <h2 class="h5 mb-0 fw-semibold" id="modalRecurringFormLabel">{{ $isEditingRt ? 'Editar modelo' : 'Modelo recorrente' }}</h2>
                        <p class="small text-secondary mb-0" id="rt-modal-subtitle">Preencha os dados e as categorias (soma = valor total).</p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body pt-3">
                    @if ($errors->any() && old('_form') === 'recurring-transactions')
                        <div class="alert alert-danger py-2 px-3 small mb-3" id="rt-modal-error-alert" role="alert">
                            <div class="fw-semibold mb-1">Não foi possível salvar o modelo:</div>
                            <ul class="mb-0 ps-3">
                                @foreach ($errors->all() as $err)
                                    <li>{{ $err }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                    <div class="alert alert-danger py-2 px-3 small mb-3 d-none" id="rt-modal-client-alert" role="alert"></div>

                    <form method="POST" action="{{ $rtFormAction }}" id="formRecurring" class="vstack gap-3">
                        @csrf
                        <input type="hidden" name="_form" value="recurring-transactions">
                        <input type="hidden" name="recurring_id" id="rt-recurring-id" value="{{ old('recurring_id') }}">
                        <div id="rt-method-wrap">
                            @if ($isEditingRt)
                                @method('PUT')
                            @endif
                        </div>

                        <div class="row g-3">
                            <div class="col-md-8">
                                <label class="form-label" for="rt-description">Descrição</label>
                                <input type="text" name="description" id="rt-description" class="form-control @error('description') is-invalid @enderror" value="{{ old('description') }}" required maxlength="255">
                                @error('description')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="rt-amount">Valor total</label>
                                <input data-money inputmode="decimal" type="text" data-money-min="0.01" name="amount" id="rt-amount" class="form-control @error('amount') is-invalid @enderror" value="{{ old('amount') }}" required placeholder="0,00">
                                @error('amount')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            </div>
                        </div>

                        <div class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label" for="rt-type">Tipo</label>
                                <select name="type" id="rt-type" class="form-select @error('type') is-invalid @enderror" required>
                                    <option value="expense" @selected(old('type', 'expense') === 'expense')>Despesa</option>
                                    <option value="income" @selected(old('type') === 'income')>Receita</option>
                                </select>
                                @error('type')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="rt-funding">Origem</label>
                                <select name="funding" id="rt-funding" class="form-select @error('funding') is-invalid @enderror" required>
                                    <option value="{{ \App\Models\RecurringTransaction::FUNDING_ACCOUNT }}" @selected(old('funding', \App\Models\RecurringTransaction::FUNDING_ACCOUNT) === \App\Models\RecurringTransaction::FUNDING_ACCOUNT)>Conta corrente</option>
                                    <option value="{{ \App\Models\RecurringTransaction::FUNDING_CREDIT_CARD }}" @selected(old('funding') === \App\Models\RecurringTransaction::FUNDING_CREDIT_CARD)>Cartão de crédito</option>
                                </select>
                                @error('funding')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="rt-is-multiple">Frequência</label>
                                <select name="is_multiple" id="rt-is-multiple" class="form-select @error('is_multiple') is-invalid @enderror">
                                    <option value="0" @selected(old('is_multiple', '0') === '0')>Mensal (1x no mês)</option>
                                    <option value="1" @selected(old('is_multiple') === '1')>Recorrente múltiplo</option>
                                </select>
                                @error('is_multiple')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-3" id="rt-day-wrap">
                                <label class="form-label" for="rt-day">Dia do mês</label>
                                <input type="number" name="day_of_month" id="rt-day" class="form-control @error('day_of_month') is-invalid @enderror" min="1" max="31" value="{{ old('day_of_month', 5) }}" required>
                                @error('day_of_month')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            </div>
                        </div>

                        <div class="form-text mt-n1" id="rt-day-hint">Em meses mais curtos, o sistema usa o último dia possível.</div>
                        <div class="form-text mt-n1 d-none text-primary-emphasis" id="rt-multiple-hint">
                            <span class="badge rounded-pill text-bg-info text-dark-emphasis me-1">Múltiplo</span>
                            Atalho contínuo para lançar várias vezes no mês. Ao abrir o formulário, a data padrão virá preenchida no <strong>dia atual</strong>.
                        </div>

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label" for="rt-account">Conta / cartão</label>
                                <select name="account_id" id="rt-account" class="form-select @error('account_id') is-invalid @enderror" required>
                                    <option value="">Selecione…</option>
                                    @foreach($regularAccounts as $a)
                                        <option value="{{ $a->id }}" data-kind="regular" @selected((string) old('account_id') === (string) $a->id)>{{ $a->name }} (conta)</option>
                                    @endforeach
                                    @foreach($cardAccounts as $a)
                                        <option value="{{ $a->id }}" data-kind="credit_card" @selected((string) old('account_id') === (string) $a->id)>{{ $a->name }} (cartão)</option>
                                    @endforeach
                                </select>
                                @error('account_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-6" id="rt-payment-wrap">
                                <label class="form-label" for="rt-payment-method">Forma de pagamento</label>
                                <select name="payment_method" id="rt-payment-method" class="form-select @error('payment_method') is-invalid @enderror">
                                    <option value="">Selecione…</option>
                                    @foreach($paymentMethods as $pm)
                                        <option value="{{ $pm }}" @selected(old('payment_method') === $pm)>{{ $pm }}</option>
                                    @endforeach
                                </select>
                                @error('payment_method')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            </div>
                        </div>

                        <div class="form-check">
                            <input type="hidden" name="is_active" value="0">
                            <input class="form-check-input" type="checkbox" name="is_active" id="rt-active" value="1" @checked(old('is_active', true))>
                            <label class="form-check-label" for="rt-active">Modelo ativo</label>
                        </div>

                        <div class="border rounded-3 p-3 bg-body-tertiary rt-form-cats">
                            <h3 class="h6 fw-semibold text-secondary mb-1 text-uppercase rt-form-cats__title" id="rt-section-categories-heading">Categorias e valores</h3>
                            <p class="small text-secondary mb-2">Até 5 linhas. A soma deve ser igual ao valor total.</p>
                            <div id="rt-category-allocations-wrap">
                                @for($i = 0; $i < 5; $i++)
                                    <div class="rt-cat-alloc-row row g-2 mb-2 align-items-end {{ $i < $rtAllocVisibleRows ? '' : 'd-none' }}" data-rt-alloc-row="{{ $i }}">
                                        <div class="col-12 col-md-6 min-w-0">
                                            <label class="form-label small text-secondary mb-0" for="rt-split-cat-{{ $i }}">Categoria {{ $i + 1 }}</label>
                                            <select
                                                id="rt-split-cat-{{ $i }}"
                                                name="category_allocations[{{ $i }}][category_id]"
                                                class="form-select form-select-sm mt-1 rt-cat-select @error('category_allocations.'.$i.'.category_id') is-invalid @enderror"
                                            >
                                                <option value="" {{ old('category_allocations.'.$i.'.category_id') ? '' : 'selected' }}>Selecione…</option>
                                                @foreach($categories as $cat)
                                                    <option
                                                        value="{{ $cat->id }}"
                                                        data-type="{{ $cat->type }}"
                                                        {{ (string) old('category_allocations.'.$i.'.category_id') === (string) $cat->id ? 'selected' : '' }}
                                                    >
                                                        {{ $cat->name }} {{ ! $cat->is_active ? '(inativa)' : '' }}
                                                    </option>
                                                @endforeach
                                            </select>
                                            @error('category_allocations.'.$i.'.category_id')
                                                <div class="invalid-feedback d-block">{{ $message }}</div>
                                            @enderror
                                        </div>
                                        <div class="col-12 col-sm-6 col-md-4">
                                            <label class="form-label small text-secondary mb-0" for="rt-split-amt-{{ $i }}">Valor (R$)</label>
                                            <input data-money inputmode="decimal"
                                                type="text"
                                                data-money-min="0.01"
                                                name="category_allocations[{{ $i }}][amount]"
                                                id="rt-split-amt-{{ $i }}"
                                                class="form-control form-control-sm mt-1 rt-cat-amount @if($errors->has('category_allocations.'.$i.'.amount') || $errors->has('category_allocations')) is-invalid @endif"
                                                value="{{ old('category_allocations.'.$i.'.amount') }}"
                                                placeholder="0,00"
                                            >
                                            @error('category_allocations.'.$i.'.amount')
                                                <div class="invalid-feedback d-block">{{ $message }}</div>
                                            @enderror
                                        </div>
                                        <div class="col-12 col-sm-6 col-md-2 col-lg-auto d-flex align-items-end justify-content-sm-end justify-content-md-start">
                                            <button
                                                type="button"
                                                class="btn btn-outline-danger btn-sm js-rt-remove-alloc-row w-100 w-sm-auto"
                                                data-bs-toggle="tooltip"
                                                data-bs-placement="top"
                                                title="Remover esta linha de categoria"
                                                aria-label="Remover esta categoria"
                                            >
                                                Remover
                                            </button>
                                        </div>
                                    </div>
                                @endfor
                            </div>
                            <div class="d-flex flex-wrap gap-2 mb-1">
                                <button type="button" class="btn btn-outline-secondary btn-sm" id="rt-add-cat-row" data-bs-toggle="tooltip" data-bs-placement="top" title="Mostrar mais uma linha de categoria (até 5)">Adicionar categoria</button>
                            </div>
                            @if ($errors->has('category_allocations') || $errors->has('category_allocations.*'))
                                <div class="text-danger small mt-2">
                                    @foreach ($errors->get('category_allocations') as $catErr)
                                        <div>{{ $catErr }}</div>
                                    @endforeach
                                    @foreach ($errors->get('category_allocations.*') as $catErrList)
                                        @foreach ((array) $catErrList as $catErrItem)
                                            <div>{{ $catErrItem }}</div>
                                        @endforeach
                                    @endforeach
                                </div>
                            @endif
                        </div>

                        <div class="modal-footer border-0 px-0 pb-0 pt-2">
                            <button type="button" class="btn btn-outline-secondary rounded-pill px-3" title="Fechar sem salvar" data-bs-dismiss="modal">Cancelar</button>
                            <button type="submit" class="btn btn-primary rounded-pill px-4" id="rt-submit-btn" data-bs-toggle="tooltip" data-bs-placement="top" title="Criar ou atualizar o modelo recorrente">{{ $isEditingRt ? 'Atualizar' : 'Salvar' }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
        <script>
            window.__RT_EDIT_BY_ID__ = @json($recurringEditPayloadsById);
        </script>
        <script>
            (function () {
                const modalEl = document.getElementById('modalRecurringForm');
                if (!modalEl) return;

                const form = document.getElementById('formRecurring');
                const methodWrap = document.getElementById('rt-method-wrap');
                const fundingEl = document.getElementById('rt-funding');
                const isMultipleEl = document.getElementById('rt-is-multiple');
                const dayWrap = document.getElementById('rt-day-wrap');
                const dayInput = document.getElementById('rt-day');
                const dayHint = document.getElementById('rt-day-hint');
                const multipleHint = document.getElementById('rt-multiple-hint');
                const paymentWrap = document.getElementById('rt-payment-wrap');
                const paymentSelect = document.getElementById('rt-payment-method');
                const accountSelect = document.getElementById('rt-account');
                const typeSelect = document.getElementById('rt-type');
                const storeUrl = @json(route('recurring-transactions.store'));
                const updateUrlTemplate = @json($rtUpdateUrlTemplate);
                const dummyId = {{ (int) $dummyRtId }};
                const rawEditMap = window.__RT_EDIT_BY_ID__;
                const editById =
                    rawEditMap && typeof rawEditMap === 'object' && !Array.isArray(rawEditMap) ? rawEditMap : {};
                const amountInput = document.getElementById('rt-amount');

                function syncMultipleUi() {
                    if (!isMultipleEl) return;
                    const isMultiple = isMultipleEl.value === '1';
                    if (dayWrap) dayWrap.classList.toggle('d-none', isMultiple);
                    if (dayHint) dayHint.classList.toggle('d-none', isMultiple);
                    if (multipleHint) multipleHint.classList.toggle('d-none', !isMultiple);
                    if (dayInput) {
                        dayInput.required = !isMultiple;
                    }
                }

                function setFundingUi() {
                    const funding = fundingEl.value;
                    const isCard = funding === @json(\App\Models\RecurringTransaction::FUNDING_CREDIT_CARD);
                    paymentWrap.classList.toggle('d-none', isCard);
                    paymentSelect.disabled = isCard;
                    if (isCard) {
                        paymentSelect.value = '';
                    }
                    filterAccounts();
                    filterCategoryOptions();
                }

                function filterAccounts() {
                    const funding = fundingEl.value;
                    const want = funding === @json(\App\Models\RecurringTransaction::FUNDING_CREDIT_CARD) ? 'credit_card' : 'regular';
                    const options = accountSelect.querySelectorAll('option[data-kind]');
                    let firstVisible = null;
                    options.forEach((opt) => {
                        const ok = opt.getAttribute('data-kind') === want;
                        opt.hidden = !ok;
                        opt.disabled = !ok;
                        if (ok && !firstVisible) firstVisible = opt;
                    });
                    const cur = accountSelect.options[accountSelect.selectedIndex];
                    if (!cur || cur.disabled || cur.hidden) {
                        accountSelect.value = firstVisible ? firstVisible.value : '';
                    }
                }

                function filterCategoryOptions() {
                    const t = typeSelect.value;
                    document.querySelectorAll('.rt-cat-select').forEach((sel) => {
                        const val = sel.value;
                        Array.from(sel.options).forEach((opt) => {
                            if (!opt.value) return;
                            const ot = opt.getAttribute('data-type');
                            opt.hidden = ot !== t;
                            opt.disabled = ot !== t;
                        });
                        const selected = sel.options[sel.selectedIndex];
                        if (selected && (selected.hidden || selected.disabled)) {
                            sel.value = '';
                        }
                    });
                }

                const allocWrap = document.getElementById('rt-category-allocations-wrap');
                const addCatBtn = document.getElementById('rt-add-cat-row');

                const allocRows = () => (allocWrap ? Array.from(allocWrap.querySelectorAll('.rt-cat-alloc-row')) : []);
                const visibleAllocRows = () => allocRows().filter((row) => !row.classList.contains('d-none'));

                function syncRemoveButtons() {
                    const vis = visibleAllocRows();
                    const hideAll = vis.length <= 1;
                    allocRows().forEach((row) => {
                        const btn = row.querySelector('.js-rt-remove-alloc-row');
                        if (!btn) return;
                        const rowHidden = row.classList.contains('d-none');
                        if (rowHidden || hideAll) {
                            btn.classList.add('d-none');
                            btn.setAttribute('disabled', 'disabled');
                        } else {
                            btn.classList.remove('d-none');
                            btn.removeAttribute('disabled');
                        }
                    });
                    if (addCatBtn) {
                        const hasHidden = allocRows().some((row) => row.classList.contains('d-none'));
                        addCatBtn.classList.toggle('d-none', !hasHidden);
                    }
                }

                function removeAllocRow(rowEl) {
                    const vis = visibleAllocRows();
                    if (vis.length <= 1) return;
                    const pos = vis.indexOf(rowEl);
                    if (pos === -1) return;

                    for (let i = pos; i < vis.length - 1; i += 1) {
                        const cur = vis[i];
                        const next = vis[i + 1];
                        const curCat = cur.querySelector('.rt-cat-select');
                        const nextCat = next.querySelector('.rt-cat-select');
                        const curAmt = cur.querySelector('.rt-cat-amount');
                        const nextAmt = next.querySelector('.rt-cat-amount');
                        if (curCat && nextCat) curCat.value = nextCat.value;
                        if (curAmt && nextAmt) curAmt.value = nextAmt.value;
                    }

                    const last = vis[vis.length - 1];
                    last.classList.add('d-none');
                    const lastCat = last.querySelector('.rt-cat-select');
                    const lastAmt = last.querySelector('.rt-cat-amount');
                    if (lastCat) lastCat.value = '';
                    if (lastAmt) lastAmt.value = '';

                    filterCategoryOptions();
                    syncRemoveButtons();
                }

                if (addCatBtn) {
                    addCatBtn.addEventListener('click', () => {
                        const hidden = allocRows().find((row) => row.classList.contains('d-none'));
                        if (!hidden) return;
                        hidden.classList.remove('d-none');
                        filterCategoryOptions();
                        syncRemoveButtons();
                    });
                }

                if (allocWrap) {
                    allocWrap.addEventListener('click', (e) => {
                        const btn = e.target.closest('.js-rt-remove-alloc-row');
                        if (!btn || !allocWrap.contains(btn)) return;
                        const row = btn.closest('.rt-cat-alloc-row');
                        if (row) removeAllocRow(row);
                    });
                }

                function resetCategoryRows() {
                    allocRows().forEach((row, idx) => {
                        const cat = row.querySelector('.rt-cat-select');
                        const amt = row.querySelector('.rt-cat-amount');
                        if (cat) cat.value = '';
                        if (amt) amt.value = '';
                        if (idx === 0) {
                            row.classList.remove('d-none');
                        } else {
                            row.classList.add('d-none');
                        }
                    });
                    syncRemoveButtons();
                }

                function fillCategoryRows(splits) {
                    resetCategoryRows();
                    const rows = allocRows();
                    const safeSplits = Array.isArray(splits) ? splits : [];
                    if (safeSplits.length === 0) {
                        if (rows[0]) rows[0].classList.remove('d-none');
                    } else {
                        safeSplits.slice(0, rows.length).forEach((sp, idx) => {
                            const row = rows[idx];
                            if (!row) return;
                            row.classList.remove('d-none');
                            const cat = row.querySelector('.rt-cat-select');
                            const amt = row.querySelector('.rt-cat-amount');
                            if (cat) cat.value = String(sp.category_id || '');
                            if (amt) amt.value = sp.amount != null ? String(sp.amount) : '';
                        });
                    }
                    syncRemoveButtons();
                }

                function parseMoneyToCents(raw) {
                    const input = String(raw || '').trim();
                    if (input === '') return null;

                    const lastComma = input.lastIndexOf(',');
                    const lastDot = input.lastIndexOf('.');
                    let normalized = input.replace(/\s+/g, '');

                    if (lastComma !== -1 && lastDot !== -1) {
                        const commaIsDecimal = lastComma > lastDot;
                        if (commaIsDecimal) {
                            normalized = normalized.replace(/\./g, '').replace(',', '.');
                        } else {
                            normalized = normalized.replace(/,/g, '');
                        }
                    } else if (lastComma !== -1) {
                        normalized = normalized.replace(/\./g, '').replace(',', '.');
                    } else {
                        normalized = normalized.replace(/,/g, '');
                    }

                    const n = Number.parseFloat(normalized);
                    if (!Number.isFinite(n) || n <= 0) return null;
                    return Math.round(n * 100);
                }

                function formatCentsToMoney(cents) {
                    return window.DuozenMoney.format((Math.round(cents) / 100).toFixed(2));
                }

                function distributeAmountToCategories(totalCents) {
                    if (totalCents == null || totalCents < 1) return;
                    const rows = visibleAllocRows();
                    const mapped = rows
                        .map((row) => {
                            const cat = row.querySelector('.rt-cat-select');
                            const amt = row.querySelector('.rt-cat-amount');
                            const amtCents = amt ? parseMoneyToCents(amt.value) : null;
                            return { row, cat, amt, amtCents };
                        })
                        .filter((x) => x.amt);

                    if (mapped.length < 1) return;

                    const selected = mapped.filter((x) => x.cat && String(x.cat.value || '').trim() !== '');

                    if (selected.length < 1) {
                        const target = mapped[0]?.amt;
                        if (target) target.value = formatCentsToMoney(totalCents);
                        return;
                    }

                    if (selected.length === 1) {
                        selected[0].amt.value = formatCentsToMoney(totalCents);
                        return;
                    }

                    const filled = selected.filter((x) => x.amtCents != null && x.amtCents > 0);
                    const sumFilled = filled.reduce((acc, x) => acc + (x.amtCents || 0), 0);
                    if (sumFilled < 1) {
                        const base = Math.floor(totalCents / selected.length);
                        const rem = totalCents - base * selected.length;
                        selected.forEach((x, idx) => {
                            const c = base + (idx === selected.length - 1 ? rem : 0);
                            x.amt.value = formatCentsToMoney(c);
                        });
                        return;
                    }

                    let allocated = 0;
                    for (let i = 0; i < selected.length; i += 1) {
                        const isLast = i === selected.length - 1;
                        const rowCents = selected[i].amtCents || 0;
                        const newCents = isLast
                            ? totalCents - allocated
                            : Math.floor((totalCents * rowCents) / sumFilled);
                        allocated += newCents;
                        if (selected[i].amt) selected[i].amt.value = formatCentsToMoney(newCents);
                    }
                }

                const rtRecurringIdEl = document.getElementById('rt-recurring-id');
                const clientAlertEl = document.getElementById('rt-modal-client-alert');

                function showClientAlert(msg) {
                    if (!clientAlertEl) return;
                    clientAlertEl.textContent = msg;
                    clientAlertEl.classList.remove('d-none');
                    clientAlertEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                }

                function clearClientAlert() {
                    if (!clientAlertEl) return;
                    clientAlertEl.textContent = '';
                    clientAlertEl.classList.add('d-none');
                }

                if (allocWrap) {
                    allocWrap.addEventListener('input', (e) => {
                        if (e.target && e.target.classList.contains('rt-cat-amount')) {
                            if (visibleAllocRows().length === 1 && amountInput) {
                                amountInput.value = e.target.value;
                            }
                        }
                    });
                    allocWrap.addEventListener('change', (e) => {
                        if (e.target && e.target.classList.contains('rt-cat-amount')) {
                            if (visibleAllocRows().length === 1 && amountInput) {
                                amountInput.value = e.target.value;
                            }
                        }
                    });
                }

                function openNew() {
                    form.action = storeUrl;
                    methodWrap.innerHTML = '';
                    if (rtRecurringIdEl) rtRecurringIdEl.value = '';
                    clearClientAlert();
                    document.getElementById('modalRecurringFormLabel').textContent = 'Novo modelo recorrente';
                    document.getElementById('rt-submit-btn').textContent = 'Criar';
                    form.reset();
                    document.getElementById('rt-type').value = 'expense';
                    document.getElementById('rt-funding').value = @json(\App\Models\RecurringTransaction::FUNDING_ACCOUNT);
                    if (isMultipleEl) isMultipleEl.value = '0';
                    document.getElementById('rt-day').value = '5';
                    document.getElementById('rt-active').checked = true;
                    resetCategoryRows();
                    setFundingUi();
                    syncMultipleUi();
                }

                function openEdit(payload) {
                    const url = updateUrlTemplate.replace(String(dummyId), String(payload.id));
                    form.action = url;
                    methodWrap.innerHTML = '<input type="hidden" name="_method" value="PUT">';
                    if (rtRecurringIdEl) rtRecurringIdEl.value = String(payload.id);
                    clearClientAlert();
                    document.getElementById('modalRecurringFormLabel').textContent = 'Editar modelo';
                    document.getElementById('rt-submit-btn').textContent = 'Atualizar';
                    document.getElementById('rt-description').value = payload.description || '';
                    document.getElementById('rt-amount').value = payload.amount || '';
                    document.getElementById('rt-type').value = payload.type || 'expense';
                    document.getElementById('rt-funding').value = payload.funding || @json(\App\Models\RecurringTransaction::FUNDING_ACCOUNT);
                    if (isMultipleEl) isMultipleEl.value = Number(payload.is_multiple) === 1 ? '1' : '0';
                    document.getElementById('rt-day').value = payload.day_of_month ? String(payload.day_of_month) : '5';
                    document.getElementById('rt-active').checked = Number(payload.is_active) === 1;
                    setFundingUi();
                    syncMultipleUi();
                    accountSelect.value = String(payload.account_id || '');
                    if (paymentSelect) {
                        paymentSelect.value = payload.payment_method || '';
                    }
                    fillCategoryRows(payload.splits || []);
                    filterCategoryOptions();
                }

                fundingEl.addEventListener('change', () => {
                    setFundingUi();
                });
                typeSelect.addEventListener('change', () => {
                    filterCategoryOptions();
                });
                if (isMultipleEl) {
                    isMultipleEl.addEventListener('change', syncMultipleUi);
                }

                if (amountInput) {
                    const onAmountChange = () => {
                        const vis = visibleAllocRows();
                        if (vis.length === 1) {
                            const amt = vis[0].querySelector('.rt-cat-amount');
                            if (amt && amt !== document.activeElement) {
                                amt.value = amountInput.value;
                            }
                            return;
                        }
                        const cents = parseMoneyToCents(amountInput.value);
                        if (cents == null) return;
                        distributeAmountToCategories(cents);
                    };
                    amountInput.addEventListener('input', onAmountChange);
                    amountInput.addEventListener('change', onAmountChange);
                    amountInput.addEventListener('blur', onAmountChange);
                }

                form.addEventListener('submit', (ev) => {
                    clearClientAlert();
                    const vis = visibleAllocRows();

                    if (vis.length === 1) {
                        const row = vis[0];
                        const cat = row.querySelector('.rt-cat-select');
                        const amt = row.querySelector('.rt-cat-amount');

                        if (amt && amt.value && (!amountInput.value || amountInput.value.trim() === '')) {
                            amountInput.value = amt.value;
                        } else if (amountInput && amountInput.value && (!amt || !amt.value || amt.value.trim() === '')) {
                            if (amt) amt.value = amountInput.value;
                        } else if (amt && amountInput && amt.value && amountInput.value) {
                            const totalC = parseMoneyToCents(amountInput.value);
                            const catC = parseMoneyToCents(amt.value);
                            if (totalC && catC && totalC !== catC) {
                                amt.value = formatCentsToMoney(totalC);
                            }
                        }
                    } else if (vis.length > 1) {
                        const totalCents = parseMoneyToCents(amountInput.value);
                        let sumCents = 0;
                        let anyMissingCat = false;
                        let anyMissingAmt = false;
                        let usedCount = 0;

                        vis.forEach((r) => {
                            const cat = r.querySelector('.rt-cat-select');
                            const amt = r.querySelector('.rt-cat-amount');
                            const hasCat = Boolean(cat && cat.value && cat.value.trim() !== '');
                            const hasAmt = Boolean(amt && amt.value && amt.value.trim() !== '');

                            if (hasCat && !hasAmt) anyMissingAmt = true;
                            if (!hasCat && hasAmt) anyMissingCat = true;
                            if (hasCat || hasAmt) usedCount++;
                            if (hasAmt) {
                                const c = parseMoneyToCents(amt.value);
                                if (c != null) sumCents += c;
                            }
                        });

                        if (usedCount === 0) {
                            ev.preventDefault();
                            showClientAlert('Informe pelo menos uma categoria com valor.');
                            return;
                        }
                        if (anyMissingCat || anyMissingAmt) {
                            ev.preventDefault();
                            showClientAlert('Cada linha utilizada precisa ter a categoria selecionada e o valor informado.');
                            return;
                        }
                        if (totalCents && sumCents !== totalCents) {
                            ev.preventDefault();
                            showClientAlert(`A soma dos valores por categoria (R$ ${(sumCents / 100).toFixed(2).replace('.', ',')}) deve ser exatamente igual ao valor total (R$ ${(totalCents / 100).toFixed(2).replace('.', ',')}).`);
                            return;
                        }
                    }
                });

                document.addEventListener('click', (ev) => {
                    const btn = ev.target.closest('.btn-rt-edit');
                    if (!btn) {
                        return;
                    }
                    ev.preventDefault();
                    const rawId = btn.getAttribute('data-rt-edit-id');
                    const id = rawId != null && rawId !== '' ? String(rawId) : '';
                    const payload = id !== '' ? editById[id] : null;
                    if (payload) {
                        openEdit(payload);
                    } else {
                        openNew();
                    }
                    if (typeof bootstrap !== 'undefined') {
                        bootstrap.Modal.getOrCreateInstance(modalEl).show();
                    }
                });

                modalEl.addEventListener('show.bs.modal', (ev) => {
                    const btn = ev.relatedTarget;
                    if (btn && btn.classList && btn.classList.contains('js-rt-open-new')) {
                        openNew();
                    }
                });

                syncRemoveButtons();

                @if ($errors->any() && old('_form') === 'recurring-transactions')
                    setFundingUi();
                    syncMultipleUi();
                    const m = new bootstrap.Modal(modalEl);
                    m.show();
                @else
                    setFundingUi();
                    syncMultipleUi();
                @endif
            })();
        </script>
    @endpush
</x-app-layout>
