@php
    $openCofrinhoCreate = old('_cofrinho_form') === 'create' || (request()->boolean('novo') && old('_cofrinho_form') !== 'edit');
    $openCofrinhoEdit = old('_cofrinho_form') === 'edit';
    $fpCreateColor = old('color', '#0d9488');
    $prefillPayload = null;
    if (isset($prefillEditProject) && $prefillEditProject && old('_cofrinho_form') !== 'create') {
        $prefillPayload = [
            'id' => $prefillEditProject->id,
            'name' => $prefillEditProject->name,
            'asset_type' => $prefillEditProject->asset_type ?: 'fiat',
            'asset_code' => $prefillEditProject->asset_code ?: '',
            'asset_quantity' => $prefillEditProject->asset_quantity !== null ? (string) $prefillEditProject->asset_quantity : '',
            'asset_avg_price' => $prefillEditProject->asset_avg_price !== null ? (string) $prefillEditProject->asset_avg_price : '',
            'target_amount' => $prefillEditProject->target_amount !== null
                ? number_format((float) $prefillEditProject->target_amount, 2, ',', '.')
                : '',
            'color' => $prefillEditProject->color ?: '#0d9488',
            'is_active' => (bool) $prefillEditProject->is_active,
            'saved' => number_format((float) $prefillEditProject->savedProgress(), 2, ',', '.'),
        ];
    }

    $cofrinhoEditSavedForJs = '0,00';
    if (($errors ?? null)?->any() && old('_cofrinho_form') === 'edit' && old('cofrinho_id')) {
        $editProjForJs = $projects->firstWhere('id', (int) old('cofrinho_id'));
        if ($editProjForJs) {
            $cofrinhoEditSavedForJs = number_format((float) $editProjForJs->savedProgress(), 2, ',', '.');
        }
    }

    $jsOpenEditPayload = null;
    if ($openCofrinhoEdit) {
        $jsOpenEditPayload = [
            'id' => (int) old('cofrinho_id', 0),
            'name' => (string) old('name', ''),
            'asset_type' => (string) old('asset_type', 'fiat'),
            'asset_code' => (string) old('asset_code', ''),
            'asset_quantity' => old('asset_quantity') !== null ? (string) old('asset_quantity') : '',
            'asset_avg_price' => old('asset_avg_price') !== null ? (string) old('asset_avg_price') : '',
            'target_amount' => old('target_amount') !== null ? (string) old('target_amount') : '',
            'color' => (string) old('color', '#0d9488'),
            'is_active' => old('is_active', '1') === '1' || old('is_active') === 1 || old('is_active') === true,
            'saved' => $cofrinhoEditSavedForJs,
        ];
    }

    $cofrinhoRows = $projects->map(function ($project) use ($quotes) {
        $isAsset = $project->isCustomAsset();
        $quoteKey = "{$project->asset_type}:{$project->asset_code}";
        $quote = $isAsset ? ($quotes[$quoteKey] ?? null) : null;
        $quotePrice = $quote?->price;

        if ($isAsset) {
            $saved = (float) $project->currentEstimatedValue($quotePrice);
            $invested = (float) $project->totalInvestedBrl();
            $profit = $project->profitOrLoss($quotePrice);
            $profitPct = $project->profitOrLossPct($quotePrice);
        } else {
            $metrics = $project->fiatProfitMetrics();
            $saved = (float) $metrics['saved'];
            $invested = (float) $metrics['principal'];
            $profit = (float) $metrics['profit'];
            $profitPct = (float) $metrics['profit_pct'];
        }

        $target = $project->target_amount !== null ? (float) $project->target_amount : null;
        $remaining = $target !== null ? max(0.0, $target - $saved) : null;
        $pct = ($target !== null && $target > 0.00001) ? min(100.0, ($saved / $target) * 100.0) : null;

        return [
            'project' => $project,
            'is_asset' => $isAsset,
            'is_active' => (bool) $project->is_active,
            'quote' => $quote,
            'quote_price' => $quotePrice,
            'saved' => $saved,
            'invested' => $invested,
            'profit' => $profit,
            'profit_pct' => $profitPct,
            'target' => $target,
            'remaining' => $remaining,
            'pct' => $pct,
            'is_complete' => $pct !== null && $pct >= 100,
        ];
    });

    $totalSaved = (float) $cofrinhoRows->sum('saved');
    $activeRows = $cofrinhoRows->where('is_active', true);
    $inactiveRows = $cofrinhoRows->where('is_active', false);
    $activeCount = $activeRows->count();
    $inactiveCount = $inactiveRows->count();

    $activeTargetRows = $activeRows->filter(fn ($row) => $row['target'] !== null && (float) $row['target'] > 0);
    $projectsWithTarget = $activeTargetRows->count();
    $targetSaved = (float) $activeTargetRows->sum('saved');
    $totalTarget = (float) $activeTargetRows->sum(fn ($row) => (float) ($row['target'] ?? 0));
    $targetPct = $totalTarget > 0.00001 ? min(100.0, ($targetSaved / $totalTarget) * 100.0) : null;
@endphp
<x-app-layout>
    <x-slot name="header">
        <div>
            <h1 class="dz-page-title">Cofrinhos & Metas</h1>
            <div style="font-size: 0.85rem; color: var(--dz-text-secondary); margin-top: 0.15rem;">
                Metas, reservas e investimentos com cotações ao vivo
            </div>
        </div>
    </x-slot>

    <x-slot name="actions">
        <button type="button" class="dz-btn dz-btn-primary" data-bs-toggle="modal" data-bs-target="#modalCofrinhoCreate">
            <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
            Novo Cofrinho
        </button>
    </x-slot>

    <div class="container-xxl py-4 px-3 px-lg-4 cofrinhos-page">
        @if (session('success'))
            <x-alert type="success" class="mb-4" :message="session('success')" />
        @endif
        @if (session('error'))
            <x-alert type="danger" class="mb-4" :message="session('error')" />
        @endif
        @if ($errors->any() && (old('_cofrinho_form') === 'create' || old('_cofrinho_form') === 'edit'))
            <x-alert type="danger" class="mb-4" message="Não foi possível salvar o cofrinho. Verifique os campos com erro." />
        @endif

        <!-- TOP KPIS DUOZEN 2.0 -->
        <section class="dz-kpi-grid mb-4">
            <!-- Patrimônio Total -->
            <div class="dz-card dz-kpi-card">
                <div class="dz-kpi-card__head">
                    <span class="dz-kpi-card__label">Patrimônio Total</span>
                    <div class="dz-kpi-card__icon-box dz-kpi-card__icon-box--primary">
                        <x-dz-icon name="coin" />
                    </div>
                </div>
                <div>
                    <div class="dz-kpi-card__value text-primary dz-privacy-blur">
                        R$ {{ number_format($totalSaved, 2, ',', '.') }}
                    </div>
                    <div class="dz-kpi-card__footer">
                        <span>Soma de todos os cofrinhos</span>
                    </div>
                </div>
            </div>

            <!-- Cofrinhos Ativos -->
            <div class="dz-card dz-kpi-card">
                <div class="dz-kpi-card__head">
                    <span class="dz-kpi-card__label">Cofrinhos Ativos</span>
                    <div class="dz-kpi-card__icon-box dz-kpi-card__icon-box--success">
                        <x-dz-icon name="target" />
                    </div>
                </div>
                <div>
                    <div class="dz-kpi-card__value" style="color: var(--dz-text-title);">
                        {{ $activeCount }}
                    </div>
                    <div class="dz-kpi-card__footer">
                        <span>{{ $projectsWithTarget }} com meta definida</span>
                        @if($inactiveCount > 0)
                            <span class="text-secondary">({{ $inactiveCount }} inativo)</span>
                        @endif
                    </div>
                </div>
            </div>

            <!-- Patrimônio das Metas -->
            <div class="dz-card dz-kpi-card">
                <div class="dz-kpi-card__head">
                    <span class="dz-kpi-card__label">Patrimônio das Metas</span>
                    <div class="dz-kpi-card__icon-box" style="background: rgba(47, 107, 79, 0.15); color: #275C43;">
                        <x-dz-icon name="flag" />
                    </div>
                </div>
                <div>
                    <div class="dz-kpi-card__value text-success dz-privacy-blur">
                        R$ {{ number_format($targetSaved, 2, ',', '.') }}
                    </div>
                    @if($targetPct !== null)
                        <div class="dz-progress-bar">
                            <div class="dz-progress-bar__fill dz-progress-bar__fill--success" style="width: {{ $targetPct }}%;"></div>
                        </div>
                        <div class="dz-kpi-card__footer" style="margin-top: 0.5rem;">
                            <span>{{ number_format($targetPct, 1, ',', '.') }}% concluído</span>
                            <span class="dz-privacy-blur">Meta: R$ {{ number_format($totalTarget, 2, ',', '.') }}</span>
                        </div>
                    @else
                        <div class="dz-kpi-card__footer">
                            <span>Nenhuma meta ativa definida</span>
                        </div>
                    @endif
                </div>
            </div>

            <!-- Tipos de Investimento -->
            <div class="dz-card dz-kpi-card">
                <div class="dz-kpi-card__head">
                    <span class="dz-kpi-card__label">Aplicações & Cripto</span>
                    <div class="dz-kpi-card__icon-box dz-kpi-card__icon-box--warning">
                        ₿
                    </div>
                </div>
                <div>
                    <div class="dz-kpi-card__value" style="color: var(--dz-text-title);">
                        {{ $cofrinhoRows->where('is_asset', true)->count() }}
                    </div>
                    <div class="dz-kpi-card__footer">
                        <span>Cotações em tempo real</span>
                        <button type="button" class="btn btn-link p-0 fw-bold" style="color: var(--dz-primary); text-decoration: none; font-size: 0.8rem;" data-bs-toggle="modal" data-bs-target="#modalCofrinhoCreate">+ Novo</button>
                    </div>
                </div>
            </div>
        </section>

            {{-- Modal Novo Cofrinho --}}
            <div
                class="modal fade"
                id="modalCofrinhoCreate"
                tabindex="-1"
                aria-labelledby="modalCofrinhoCreateLabel"
                aria-hidden="true"
            >
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
                        <div class="modal-header cofrinhos-juros-modal-head border-0">
                            <h2 class="modal-title h5 mb-0" id="modalCofrinhoCreateLabel">Novo cofrinho</h2>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                        </div>
                        <form method="post" action="{{ route('cofrinhos.store') }}">
                            @csrf
                            <input type="hidden" name="_cofrinho_form" value="create">
                            <div class="modal-body vstack gap-3">
                                <div>
                                    <x-input-label for="fp-create-name" value="Nome do cofrinho / objetivo" />
                                    <x-text-input id="fp-create-name" name="name" class="mt-1 rounded-3" :value="old('_cofrinho_form') === 'create' ? old('name') : ''" placeholder="Ex: Reserva Bitcoin, Viagem, Aposentadoria" required />
                                    <x-input-error :messages="$errors->get('name')" class="mt-2" />
                                </div>

                                <div>
                                    <x-input-label for="fp-create-asset-type" value="Tipo de aplicação" />
                                    <select
                                        id="fp-create-asset-type"
                                        name="asset_type"
                                        class="form-select mt-1 rounded-3 js-asset-type-select"
                                        data-target-section="fp-create-asset-fields"
                                    >
                                        <option value="fiat" {{ old('asset_type', 'fiat') === 'fiat' ? 'selected' : '' }}>Moeda tradicional / Reserva livre (R$)</option>
                                        <option value="crypto" {{ old('asset_type') === 'crypto' ? 'selected' : '' }}>₿ Criptomoeda (Bitcoin, etc.)</option>
                                        <option value="stock" {{ old('asset_type') === 'stock' ? 'selected' : '' }}>Ação / ETF</option>
                                        <option value="fii" {{ old('asset_type') === 'fii' ? 'selected' : '' }}>Fundo Imobiliário (FII)</option>
                                        <option value="fixed_income" {{ old('asset_type') === 'fixed_income' ? 'selected' : '' }}>Tesouro Direto / Renda Fixa</option>
                                        <option value="other" {{ old('asset_type') === 'other' ? 'selected' : '' }}>Outro Ativo</option>
                                    </select>
                                    <x-input-error :messages="$errors->get('asset_type')" class="mt-2" />
                                </div>

                                <div id="fp-create-fiat-fields" class="vstack gap-2 p-3 rounded-3 border border-secondary-subtle bg-body-secondary {{ old('asset_type', 'fiat') === 'fiat' ? '' : 'd-none' }}">
                                    <div class="row g-2">
                                        <div class="col-sm-7">
                                            <x-input-label for="fp-create-initial-balance" value="Saldo inicial (R$, opcional)" />
                                            <x-text-input data-money inputmode="decimal" id="fp-create-initial-balance" name="initial_balance" type="text" class="mt-1 rounded-3" :value="old('_cofrinho_form') === 'create' ? old('initial_balance') : ''" placeholder="0,00" />
                                            <x-input-error :messages="$errors->get('initial_balance')" class="mt-2" />
                                        </div>
                                        <div class="col-sm-5">
                                            <x-input-label for="fp-create-initial-balance-date" value="Data do saldo inicial" />
                                            <x-text-input id="fp-create-initial-balance-date" name="initial_balance_date" type="text" data-duozen-flatpickr="date" autocomplete="off" class="mt-1 rounded-3" :value="old('_cofrinho_form') === 'create' ? old('initial_balance_date', now()->toDateString()) : now()->toDateString()" />
                                            <x-input-error :messages="$errors->get('initial_balance_date')" class="mt-2" />
                                        </div>
                                    </div>
                                    <span class="small text-secondary mt-1 d-block">
                                        <x-dz-icon name="lightbulb" /> Este valor entra como saldo inicial no cofrinho e <strong>não debita</strong> de nenhuma conta bancária.
                                    </span>
                                </div>

                                <div id="fp-create-asset-fields" class="vstack gap-3 p-3 rounded-3 border border-secondary-subtle bg-body-secondary {{ old('asset_type', 'fiat') === 'fiat' ? 'd-none' : '' }}">
                                    <div>
                                        <x-input-label for="fp-create-asset-code" value="Código / Ticker do ativo" />
                                        <x-text-input id="fp-create-asset-code" name="asset_code" class="mt-1 rounded-3 text-uppercase" :value="old('_cofrinho_form') === 'create' ? old('asset_code') : 'BTC'" placeholder="Ex: BTC, ETH, PETR4, Tesouro Selic 2029" />
                                        <span class="small text-secondary mt-1 d-block">Para Bitcoin, utilize <strong>BTC</strong>.</span>
                                        <x-input-error :messages="$errors->get('asset_code')" class="mt-2" />
                                    </div>

                                    <div class="row g-2">
                                        <div class="col-6">
                                            <x-input-label for="fp-create-quantity" value="Quantidade inicial" />
                                            <x-text-input id="fp-create-quantity" name="asset_quantity" type="number" step="0.00000001" min="0" class="mt-1 rounded-3" :value="old('_cofrinho_form') === 'create' ? old('asset_quantity') : ''" placeholder="0.00000000" />
                                            <x-input-error :messages="$errors->get('asset_quantity')" class="mt-2" />
                                        </div>
                                        <div class="col-6">
                                            <x-input-label for="fp-create-avg-price" value="Preço médio inicial (R$)" />
                                            <x-text-input data-money inputmode="decimal" id="fp-create-avg-price" name="asset_avg_price" type="text" data-money-min="0" class="mt-1 rounded-3" :value="old('_cofrinho_form') === 'create' ? old('asset_avg_price') : ''" placeholder="0,00" />
                                            <x-input-error :messages="$errors->get('asset_avg_price')" class="mt-2" />
                                        </div>
                                    </div>
                                </div>

                                <div>
                                    <x-input-label for="fp-create-target" value="Meta financeira (R$, opcional)" />
                                    <x-text-input data-money inputmode="decimal" id="fp-create-target" name="target_amount" type="text" class="mt-1 rounded-3" :value="old('_cofrinho_form') === 'create' ? old('target_amount') : ''" placeholder="0,00" />
                                    <x-input-error :messages="$errors->get('target_amount')" class="mt-2" />
                                </div>
                                <div>
                                    <x-input-label for="fp-create-color" value="Cor de identificação" />
                                    <input
                                        type="color"
                                        id="fp-create-color"
                                        name="color"
                                        value="{{ old('_cofrinho_form') === 'create' ? old('color', '#f59e0b') : '#f59e0b' }}"
                                        class="form-control form-control-color w-100 mt-1 rounded-3 category-form-color-input"
                                    >
                                    <x-input-error :messages="$errors->get('color')" class="mt-2" />
                                </div>

                                <div class="form-check form-switch pt-1">
                                    <input type="hidden" name="is_active" value="0">
                                    <input class="form-check-input" type="checkbox" name="is_active" id="fp-create-is-active" value="1" @checked(old('_cofrinho_form') === 'create' ? old('is_active', true) : true)>
                                    <label class="form-check-label fw-semibold" for="fp-create-is-active">Cofrinho ativo</label>
                                    <div class="form-text mt-0">Cofrinhos desativados não aparecem em novos lançamentos e aportes.</div>
                                </div>
                            </div>
                            <div class="modal-footer border-secondary-subtle">
                                <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">Cancelar</button>
                                <x-primary-button class="rounded-pill px-4">Salvar cofrinho</x-primary-button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            {{-- Modal Editar Cofrinho --}}
            <div
                class="modal fade"
                id="modalCofrinhoEdit"
                tabindex="-1"
                aria-labelledby="modalCofrinhoEditLabel"
                aria-hidden="true"
                data-cofrinhos-base-url="{{ url('/cofrinhos') }}"
            >
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
                        <div class="modal-header cofrinhos-juros-modal-head border-0">
                            <h2 class="modal-title h5 mb-0" id="modalCofrinhoEditLabel">Editar cofrinho</h2>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                        </div>
                        <form id="cofrinho-edit-form" method="post" action="">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="_cofrinho_form" value="edit">
                            <input type="hidden" name="cofrinho_id" id="fp-edit-cofrinho-id" value="{{ old('_cofrinho_form') === 'edit' ? old('cofrinho_id') : '' }}">
                            <div class="modal-body vstack gap-3">
                                <div>
                                    <x-input-label for="fp-edit-name" value="Nome do cofrinho" />
                                    <x-text-input id="fp-edit-name" name="name" class="mt-1 rounded-3" value="{{ old('_cofrinho_form') === 'edit' ? old('name') : '' }}" required />
                                    <x-input-error :messages="$errors->get('name')" class="mt-2" />
                                </div>

                                <div>
                                    <x-input-label for="fp-edit-asset-type" value="Tipo de aplicação" />
                                    <select
                                        id="fp-edit-asset-type"
                                        name="asset_type"
                                        class="form-select mt-1 rounded-3 js-asset-type-select"
                                        data-target-section="fp-edit-asset-fields"
                                    >
                                        <option value="fiat">Moeda tradicional / Reserva livre (R$)</option>
                                        <option value="crypto">₿ Criptomoeda (Bitcoin, etc.)</option>
                                        <option value="stock">Ação / ETF</option>
                                        <option value="fii">Fundo Imobiliário (FII)</option>
                                        <option value="fixed_income">Tesouro Direto / Renda Fixa</option>
                                        <option value="other">Outro Ativo</option>
                                    </select>
                                    <x-input-error :messages="$errors->get('asset_type')" class="mt-2" />
                                </div>

                                <div id="fp-edit-asset-fields" class="vstack gap-3 p-3 rounded-3 border border-secondary-subtle bg-body-secondary">
                                    <div>
                                        <x-input-label for="fp-edit-asset-code" value="Código / Ticker do ativo" />
                                        <x-text-input id="fp-edit-asset-code" name="asset_code" class="mt-1 rounded-3 text-uppercase" value="" placeholder="Ex: BTC, ETH, PETR4" />
                                        <x-input-error :messages="$errors->get('asset_code')" class="mt-2" />
                                    </div>

                                    <div class="row g-2">
                                        <div class="col-6">
                                            <x-input-label for="fp-edit-quantity" value="Quantidade acumulada" />
                                            <x-text-input id="fp-edit-quantity" name="asset_quantity" type="number" step="0.00000001" min="0" class="mt-1 rounded-3" value="" placeholder="0.00000000" />
                                            <x-input-error :messages="$errors->get('asset_quantity')" class="mt-2" />
                                        </div>
                                        <div class="col-6">
                                            <x-input-label for="fp-edit-avg-price" value="Preço médio (R$)" />
                                            <x-text-input data-money inputmode="decimal" id="fp-edit-avg-price" name="asset_avg_price" type="text" data-money-min="0" class="mt-1 rounded-3" value="" placeholder="0,00" />
                                            <x-input-error :messages="$errors->get('asset_avg_price')" class="mt-2" />
                                        </div>
                                    </div>
                                </div>

                                <div>
                                    <x-input-label for="fp-edit-target" value="Meta financeira (R$, opcional)" />
                                    <x-text-input data-money inputmode="decimal" id="fp-edit-target" name="target_amount" type="text" class="mt-1 rounded-3" value="{{ old('_cofrinho_form') === 'edit' ? old('target_amount') : '' }}" placeholder="0,00" />
                                    <x-input-error :messages="$errors->get('target_amount')" class="mt-2" />
                                </div>
                                <div>
                                    <x-input-label for="fp-edit-color" value="Cor" />
                                    <input
                                        type="color"
                                        id="fp-edit-color"
                                        name="color"
                                        value="{{ old('_cofrinho_form') === 'edit' ? old('color', '#0d9488') : '#0d9488' }}"
                                        class="form-control form-control-color w-100 mt-1 rounded-3 category-form-color-input"
                                    >
                                    <x-input-error :messages="$errors->get('color')" class="mt-2" />
                                </div>

                                <div class="form-check form-switch pt-1">
                                    <input type="hidden" name="is_active" value="0">
                                    <input class="form-check-input" type="checkbox" name="is_active" id="fp-edit-is-active" value="1" @checked(old('_cofrinho_form') === 'edit' ? old('is_active', true) : true)>
                                    <label class="form-check-label fw-semibold" for="fp-edit-is-active">Cofrinho ativo</label>
                                    <div class="form-text mt-0">Cofrinhos desativados não aparecem em novos lançamentos e aportes.</div>
                                </div>

                                <div class="rounded-3 border border-secondary-subtle bg-body-secondary p-3">
                                    <p class="dz-stat-label mb-1">Histórico em conta (R$)</p>
                                    <p class="h5 mb-0 fw-semibold" id="fp-edit-saved">R$ 0,00</p>
                                </div>
                            </div>
                            <div class="modal-footer border-secondary-subtle">
                                <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">Cancelar</button>
                                <x-primary-button class="rounded-pill px-4">Atualizar cofrinho</x-primary-button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            {{-- Grid de Cofrinhos Ativos --}}
            <div class="row g-4 cofrinhos-grid">
                @forelse($activeRows as $row)
                    @include('financial-projects.partials.project-card', ['row' => $row])
                @empty
                    @if($inactiveRows->isEmpty())
                        <div class="col-12">
                            <x-cofrinho-promo variant="hero" :centered="true" class="mb-2" />
                        </div>
                    @else
                        <div class="col-12">
                            <div class="card border-0 shadow-sm p-4 p-md-5 text-center bg-body-secondary rounded-4">
                                <div class="mb-3 fs-1 opacity-50"><x-dz-icon name="lock" /></div>
                                <h4 class="h5 fw-bold mb-2">Nenhum cofrinho ativo no momento</h4>
                                <p class="text-secondary mb-3 small">Todos os seus cofrinhos estão desativados. Você pode reativá-los abaixo ou criar um novo cofrinho.</p>
                                <div>
                                    <button type="button" class="btn btn-primary rounded-pill px-4 py-2" data-bs-toggle="modal" data-bs-target="#modalCofrinhoCreate">
                                        Novo cofrinho
                                    </button>
                                </div>
                            </div>
                        </div>
                    @endif
                @endforelse
            </div>

            {{-- Bloco Fechado de Cofrinhos Desativados --}}
            @if($inactiveRows->isNotEmpty())
                <div class="cofrinhos-inactive-section mt-5 pt-4 border-top border-secondary-subtle">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <button
                            class="btn btn-link text-decoration-none p-0 d-flex align-items-center gap-2 text-secondary fw-semibold cofrinhos-collapse-toggle collapsed"
                            type="button"
                            data-bs-toggle="collapse"
                            data-bs-target="#cofrinhos-desativados-collapse"
                            aria-expanded="false"
                            aria-controls="cofrinhos-desativados-collapse"
                        >
                            <svg class="cofrinhos-collapse-toggle__arrow" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                <polyline points="9 18 15 12 9 6"></polyline>
                            </svg>
                            <span class="fs-6">Cofrinhos desativados</span>
                            <span class="badge rounded-pill bg-secondary-subtle text-secondary border border-secondary-subtle px-2 py-1">{{ $inactiveRows->count() }}</span>
                        </button>
                    </div>

                    <div class="collapse" id="cofrinhos-desativados-collapse">
                        <div class="row g-4 cofrinhos-grid pt-2">
                            @foreach($inactiveRows as $row)
                                @include('financial-projects.partials.project-card', ['row' => $row])
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </div>

    @push('scripts')
        <script>
            (function () {
                const editModal = document.getElementById('modalCofrinhoEdit');
                const editForm = document.getElementById('cofrinho-edit-form');
                const createModal = document.getElementById('modalCofrinhoCreate');
                const bs = window.bootstrap;

                // Toggle dos campos de ativo no create/edit conforme tipo
                document.querySelectorAll('.js-asset-type-select').forEach(function (select) {
                    const targetId = select.getAttribute('data-target-section');
                    const targetSection = document.getElementById(targetId);
                    if (!targetSection) return;

                    const fiatSection = document.getElementById('fp-create-fiat-fields');

                    select.addEventListener('change', function () {
                        if (this.value === 'fiat') {
                            targetSection.classList.add('d-none');
                            if (fiatSection && this.id === 'fp-create-asset-type') {
                                fiatSection.classList.remove('d-none');
                            }
                        } else {
                            targetSection.classList.remove('d-none');
                            if (fiatSection && this.id === 'fp-create-asset-type') {
                                fiatSection.classList.add('d-none');
                            }
                            if (this.value === 'crypto') {
                                const codeInput = targetSection.querySelector('input[name="asset_code"]');
                                if (codeInput && !codeInput.value) codeInput.value = 'BTC';
                            }
                        }
                    });
                });

                function setCofrinhoEditAction(id) {
                    if (!editForm || !editModal) return;
                    const base = editModal.getAttribute('data-cofrinhos-base-url') || '';
                    editForm.action = base.replace(/\/$/, '') + '/' + encodeURIComponent(String(id));
                }

                function fillCofrinhoEditFromPayload(p) {
                    if (!editForm || !p) return;
                    const idEl = document.getElementById('fp-edit-cofrinho-id');
                    const nameEl = document.getElementById('fp-edit-name');
                    const assetTypeEl = document.getElementById('fp-edit-asset-type');
                    const assetCodeEl = document.getElementById('fp-edit-asset-code');
                    const assetQuantityEl = document.getElementById('fp-edit-quantity');
                    const assetAvgPriceEl = document.getElementById('fp-edit-avg-price');
                    const targetEl = document.getElementById('fp-edit-target');
                    const colorEl = document.getElementById('fp-edit-color');
                    const isActiveEl = document.getElementById('fp-edit-is-active');
                    const savedEl = document.getElementById('fp-edit-saved');
                    const assetSection = document.getElementById('fp-edit-asset-fields');

                    if (idEl) idEl.value = String(p.id);
                    if (nameEl) nameEl.value = p.name || '';
                    if (assetTypeEl) {
                        assetTypeEl.value = p.asset_type || 'fiat';
                        if (assetSection) {
                            if (p.asset_type && p.asset_type !== 'fiat') {
                                assetSection.classList.remove('d-none');
                            } else {
                                assetSection.classList.add('d-none');
                            }
                        }
                    }
                    if (assetCodeEl) assetCodeEl.value = p.asset_code || (p.asset_type === 'crypto' ? 'BTC' : '');
                    if (assetQuantityEl) assetQuantityEl.value = p.asset_quantity != null ? String(p.asset_quantity) : '';
                    if (assetAvgPriceEl) assetAvgPriceEl.value = p.asset_avg_price != null ? String(p.asset_avg_price) : '';
                    if (targetEl) targetEl.value = p.target_amount != null && p.target_amount !== '' ? String(p.target_amount) : '';
                    if (colorEl) colorEl.value = p.color || '#0d9488';
                    if (isActiveEl) {
                        isActiveEl.checked = p.is_active === undefined ? true : (p.is_active === true || p.is_active === 1 || p.is_active === '1');
                    }
                    if (savedEl) savedEl.textContent = 'R$ ' + String(p.saved || '0,00');
                    setCofrinhoEditAction(p.id);
                }

                if (editModal && editForm) {
                    editModal.addEventListener('show.bs.modal', function (ev) {
                        const btn = ev.relatedTarget;
                        if (!btn || !btn.classList || !btn.classList.contains('js-cofrinho-edit-open')) return;
                        fillCofrinhoEditFromPayload({
                            id: btn.getAttribute('data-cofrinho-id'),
                            name: btn.getAttribute('data-cofrinho-name') || '',
                            asset_type: btn.getAttribute('data-cofrinho-asset-type') || 'fiat',
                            asset_code: btn.getAttribute('data-cofrinho-asset-code') || '',
                            asset_quantity: btn.getAttribute('data-cofrinho-asset-quantity') || '',
                            asset_avg_price: btn.getAttribute('data-cofrinho-asset-avg-price') || '',
                            target_amount: btn.getAttribute('data-cofrinho-target') || '',
                            color: btn.getAttribute('data-cofrinho-color') || '#0d9488',
                            is_active: btn.getAttribute('data-cofrinho-is-active') !== '0',
                            saved: btn.getAttribute('data-cofrinho-saved') || '0,00',
                        });
                    });
                }

                // Toggle conta bancaria nos modais de aporte/venda de ativos
                document.querySelectorAll('.js-toggle-account-tx').forEach(function (toggle) {
                    toggle.addEventListener('change', function () {
                        const container = this.closest('.modal-body') || this.closest('form');
                        const fields = container ? container.querySelector('.js-account-tx-fields') : null;
                        const select = container ? container.querySelector('select[name="account_id"]') : null;
                        if (fields) {
                            if (this.checked) {
                                fields.classList.remove('d-none');
                            } else {
                                fields.classList.add('d-none');
                                if (select) select.value = '';
                            }
                        }
                    });
                });

                // Sincronizador de Aportes em Ativos e Simulador de Preço Médio
                document.querySelectorAll('.js-asset-aporte-form').forEach(function (form) {
                    const cofrinhoId = form.getAttribute('data-cofrinho-id');
                    const amountInput = form.querySelector('.js-aporte-amount');
                    const priceInput = form.querySelector('.js-aporte-price');
                    const quantityInput = form.querySelector('.js-aporte-quantity');

                    const curQtyEl = document.getElementById('sim-cur-qty-' + cofrinhoId);
                    const curPmEl = document.getElementById('sim-cur-pm-' + cofrinhoId);
                    const newQtyEl = document.getElementById('sim-new-qty-' + cofrinhoId);
                    const newPmEl = document.getElementById('sim-new-pm-' + cofrinhoId);

                    let q0 = parseFloat(form.getAttribute('data-cur-quantity')) || 0;
                    let pm0 = parseFloat(form.getAttribute('data-cur-pm')) || 0;

                    if (!q0 && curQtyEl) {
                        const txt = curQtyEl.textContent.trim().split(' ')[0].replace(/\./g, '').replace(',', '.');
                        q0 = parseFloat(txt) || 0;
                    }
                    if (!pm0 && curPmEl) {
                        const txt = curPmEl.textContent.replace('R$', '').trim().replace(/\./g, '').replace(',', '.');
                        pm0 = parseFloat(txt) || 0;
                    }

                    function parseInputNumber(val) {
                        if (val === null || val === undefined) return 0;
                        let s = String(val).trim().replace(/[^\d.,]/g, '');
                        if (!s) return 0;
                        if (s.includes(',') && s.includes('.')) {
                            if (s.lastIndexOf(',') > s.lastIndexOf('.')) {
                                s = s.replace(/\./g, '').replace(',', '.');
                            } else {
                                s = s.replace(/,/g, '');
                            }
                        } else if (s.includes(',')) {
                            s = s.replace(',', '.');
                        } else if (s.includes('.')) {
                            const parts = s.split('.');
                            if (parts.length > 2) {
                                s = s.replace(/\./g, '');
                            } else if (parts[0] !== '0' && parts[1].length === 3) {
                                s = s.replace('.', '');
                            }
                        }
                        const n = parseFloat(s);
                        return isNaN(n) ? 0 : n;
                    }

                    function updateQuotePrice() {
                        const amt = parseInputNumber(amountInput.value);
                        const qty = parseInputNumber(quantityInput.value);
                        if (amt > 0 && qty > 0) {
                            const newPrc = amt / qty;
                            priceInput.value = newPrc >= 1 ? newPrc.toFixed(2) : newPrc.toFixed(4);
                            return true;
                        }
                        return false;
                    }

                    function recomputeSim() {
                        const amt = parseInputNumber(amountInput.value);
                        const qty = parseInputNumber(quantityInput.value);

                        if (amt > 0 && qty > 0) {
                            let newQty = q0 + qty;
                            let newTotal = (q0 * pm0) + amt;
                            let newPm = newQty > 0 ? (newTotal / newQty) : 0;

                            if (newQtyEl) newQtyEl.textContent = newQty.toLocaleString('pt-BR', { maximumFractionDigits: 8 });
                            if (newPmEl) newPmEl.textContent = 'R$ ' + newPm.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                        } else {
                            if (newQtyEl) newQtyEl.textContent = '—';
                            if (newPmEl) newPmEl.textContent = '—';
                        }
                    }

                    if (amountInput && priceInput && quantityInput) {
                        const onAmountChange = function () {
                            const qty = parseInputNumber(quantityInput.value);
                            if (qty > 0) {
                                updateQuotePrice();
                            } else {
                                const amt = parseInputNumber(amountInput.value);
                                const prc = parseInputNumber(priceInput.value);
                                if (amt > 0 && prc > 0) {
                                    quantityInput.value = (amt / prc).toFixed(8).replace(/\.?0+$/, '');
                                }
                            }
                            recomputeSim();
                        };
                        amountInput.addEventListener('input', onAmountChange);
                        amountInput.addEventListener('change', onAmountChange);

                        const onQuantityChange = function () {
                            updateQuotePrice();
                            recomputeSim();
                        };
                        quantityInput.addEventListener('input', onQuantityChange);
                        quantityInput.addEventListener('change', onQuantityChange);

                        const onPriceChange = function () {
                            const prc = parseInputNumber(priceInput.value);
                            const amt = parseInputNumber(amountInput.value);
                            if (amt > 0 && prc > 0) {
                                quantityInput.value = (amt / prc).toFixed(8).replace(/\.?0+$/, '');
                            }
                            recomputeSim();
                        };
                        priceInput.addEventListener('input', onPriceChange);
                        priceInput.addEventListener('change', onPriceChange);
                    }
                });

                // Sincronizador de Vendas em Ativos e Simulador de Saldo Restante
                document.querySelectorAll('.js-asset-venda-form').forEach(function (form) {
                    const cofrinhoId = form.getAttribute('data-cofrinho-id');
                    const amountInput = form.querySelector('.js-venda-amount');
                    const priceInput = form.querySelector('.js-venda-price');
                    const quantityInput = form.querySelector('.js-venda-quantity');

                    const curQtyEl = document.getElementById('sim-venda-cur-qty-' + cofrinhoId);
                    const newQtyEl = document.getElementById('sim-venda-new-qty-' + cofrinhoId);

                    let q0 = parseFloat(form.getAttribute('data-cur-quantity')) || 0;
                    if (!q0 && curQtyEl) {
                        const txt = curQtyEl.textContent.trim().split(' ')[0].replace(/\./g, '').replace(',', '.');
                        q0 = parseFloat(txt) || 0;
                    }

                    function updateQuotePrice() {
                        const amt = parseInputNumber(amountInput.value);
                        const qty = parseInputNumber(quantityInput.value);
                        if (amt > 0 && qty > 0) {
                            const newPrc = amt / qty;
                            priceInput.value = newPrc >= 1 ? newPrc.toFixed(2) : newPrc.toFixed(4);
                            return true;
                        }
                        return false;
                    }

                    function recomputeSim() {
                        const qty = parseInputNumber(quantityInput.value);
                        if (qty > 0) {
                            if (qty > q0 + 0.00000001) {
                                if (newQtyEl) {
                                    newQtyEl.textContent = 'Saldo insuficiente';
                                    newQtyEl.className = 'fs-6 text-danger fw-bold';
                                }
                            } else {
                                let newQty = Math.max(0, q0 - qty);
                                if (newQtyEl) {
                                    newQtyEl.textContent = newQty.toLocaleString('pt-BR', { maximumFractionDigits: 8 });
                                    newQtyEl.className = 'fs-6 text-danger';
                                }
                            }
                        } else {
                            if (newQtyEl) {
                                newQtyEl.textContent = '—';
                                newQtyEl.className = 'fs-6 text-danger';
                            }
                        }
                    }

                    if (amountInput && priceInput && quantityInput) {
                        const onAmountChange = function () {
                            const qty = parseInputNumber(quantityInput.value);
                            if (qty > 0) {
                                updateQuotePrice();
                            } else {
                                const amt = parseInputNumber(amountInput.value);
                                const prc = parseInputNumber(priceInput.value);
                                if (amt > 0 && prc > 0) {
                                    quantityInput.value = (amt / prc).toFixed(8).replace(/\.?0+$/, '');
                                }
                            }
                            recomputeSim();
                        };
                        amountInput.addEventListener('input', onAmountChange);
                        amountInput.addEventListener('change', onAmountChange);

                        const onQuantityChange = function () {
                            updateQuotePrice();
                            recomputeSim();
                        };
                        quantityInput.addEventListener('input', onQuantityChange);
                        quantityInput.addEventListener('change', onQuantityChange);

                        const onPriceChange = function () {
                            const prc = parseInputNumber(priceInput.value);
                            const amt = parseInputNumber(amountInput.value);
                            if (amt > 0 && prc > 0) {
                                quantityInput.value = (amt / prc).toFixed(8).replace(/\.?0+$/, '');
                            }
                            recomputeSim();
                        };
                        priceInput.addEventListener('input', onPriceChange);
                        priceInput.addEventListener('change', onPriceChange);
                    }
                });

                // Atualizacao de Cotacao via AJAX
                document.querySelectorAll('.js-btn-refresh-quote').forEach(function (btn) {
                    btn.addEventListener('click', function (e) {
                        if (e) {
                            e.preventDefault();
                            e.stopPropagation();
                        }
                        const type = this.getAttribute('data-asset-type') || 'crypto';
                        const code = this.getAttribute('data-asset-code') || 'BTC';
                        const targetPriceId = this.getAttribute('data-target-price-id');
                        const cofrinhoId = this.getAttribute('data-cofrinho-id');
                        const qty = parseFloat(this.getAttribute('data-asset-quantity')) || 0;
                        const pm = parseFloat(this.getAttribute('data-asset-avg-price')) || 0;
                        const priceEl = document.getElementById(targetPriceId);

                        this.classList.add('fa-spin');
                        fetch(`{{ route('cofrinhos.quote') }}?type=${encodeURIComponent(type)}&code=${encodeURIComponent(code)}&fresh=1`)
                            .then(res => res.json())
                            .then(res => {
                                if (res.success && res.data) {
                                    const newPrice = res.data.price;
                                    if (priceEl) priceEl.textContent = res.data.formatted_price;

                                    // 1. Atualiza patrimonio estimado
                                    const estValEl = document.getElementById('estimated-val-' + cofrinhoId);
                                    if (estValEl && qty > 0) {
                                        const newEst = qty * newPrice;
                                        estValEl.textContent = 'R$ ' + newEst.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                                    }

                                    // 2. Atualiza rentabilidade
                                    const profitEl = document.getElementById('profit-badge-' + cofrinhoId);
                                    const profitContainer = document.getElementById('profit-container-' + cofrinhoId);
                                    if (profitEl && qty > 0 && pm > 0) {
                                        const profit = (newPrice - pm) * qty;
                                        const profitPct = ((newPrice / pm) - 1) * 100;
                                        const prefix = profit >= 0 ? '+' : '';
                                        profitEl.textContent = `${prefix}R$ ${Math.abs(profit).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} (${prefix}${profitPct.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}%)`;
                                        profitEl.className = `small fw-bold ${profit >= 0 ? 'text-success' : 'text-danger'}`;
                                        if (profitContainer) {
                                            profitContainer.className = `d-flex align-items-center justify-content-between rounded-3 border p-2 px-3 ${profit >= 0 ? 'border-success-subtle bg-success-subtle' : 'border-danger-subtle bg-danger-subtle'}`;
                                        }
                                    }

                                    // 3. Atualiza preco pre-preenchido no modal de aporte e no modal de venda
                                    const modalPriceInput = document.getElementById('asset_price_' + cofrinhoId);
                                    if (modalPriceInput) {
                                        modalPriceInput.value = newPrice.toFixed(2);
                                        modalPriceInput.dispatchEvent(new Event('input'));
                                    }
                                    const modalVendaPriceInput = document.getElementById('asset_venda_price_' + cofrinhoId);
                                    if (modalVendaPriceInput) {
                                        modalVendaPriceInput.value = newPrice.toFixed(2);
                                        modalVendaPriceInput.dispatchEvent(new Event('input'));
                                    }
                                }
                            })
                            .catch(err => console.debug('Quote fetch failed:', err))
                            .finally(() => this.classList.remove('fa-spin'));
                    });
                });

                // Navegacao ao clicar na regiao do card do cofrinho
                document.addEventListener('click', function (e) {
                    if (e.target.closest('button, input, select, textarea, form, .dropdown, [data-bs-toggle], [data-bs-target], .accounts-action-btn, .js-btn-refresh-quote')) {
                        return;
                    }

                    const card = e.target.closest('.cofrinhos-project-card');
                    if (!card) return;

                    if (e.target.closest('a')) {
                        return;
                    }

                    const url = card.getAttribute('data-cofrinho-url');
                    if (url) {
                        window.location.href = url;
                    }
                });

                if (bs && bs.Modal) {
                    @if ($openCofrinhoCreate)
                        const m = createModal ? bs.Modal.getOrCreateInstance(createModal) : null;
                        if (m) m.show();
                    @endif
                    @if ($openCofrinhoEdit && $jsOpenEditPayload)
                        fillCofrinhoEditFromPayload(@json($jsOpenEditPayload));
                        const em = editModal ? bs.Modal.getOrCreateInstance(editModal) : null;
                        if (em) em.show();
                    @endif
                    @if ($prefillPayload && ! $openCofrinhoEdit && ! $openCofrinhoCreate)
                        fillCofrinhoEditFromPayload(@json($prefillPayload));
                        const em2 = editModal ? bs.Modal.getOrCreateInstance(editModal) : null;
                        if (em2) em2.show();
                    @endif
                }
            })();
        </script>
    @endpush
</x-app-layout>
