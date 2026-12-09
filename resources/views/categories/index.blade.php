@php
    $submittedForm = old('_form');
    $categoryModalOpen = $errors->any() && in_array($submittedForm, ['category-store', 'category-update'], true);
    $catFormMode = $categoryModalOpen ? $submittedForm : 'category-store';
    $editingCategoryId = $categoryModalOpen ? old('editing_category_id') : null;
    $formAction =
        $catFormMode === 'category-update' && $editingCategoryId
            ? route('categories.update', ['category' => $editingCategoryId])
            : route('categories.store');
    $typeOld = $categoryModalOpen ? old('type', 'expense') : 'expense';
    $colorOld = $categoryModalOpen ? (old('color') ?: '#000000') : '#000000';
    $budgetableExpenseCount = $categoriesExpense->filter(fn ($c) => ! $c->isReservedSystemCategory())->count();
    $reservedExpenseCount = $categoriesExpense->filter(fn ($c) => $c->isReservedSystemCategory())->count();
    $totalBudgeted = (float) $budgets->sum(fn ($budget) => (float) $budget->amount);
    $totalSpent = (float) collect($spentByCategory)->sum(fn ($amount) => (float) $amount);
    $coupleIncome = (float) (Auth::user()->couple->monthly_income ?? 0);
    $budgetUsagePct = $totalBudgeted > 0 ? min(100, ($totalSpent / $totalBudgeted) * 100) : 0;
@endphp
<x-app-layout>
    <x-slot name="header">
        <div>
            <h1 class="dz-page-title">Categorias & Orçamento</h1>
            <div style="font-size: 0.85rem; color: var(--dz-text-secondary); margin-top: 0.15rem;">
                Organização por tipos, cores e metas mensais de despesa
            </div>
        </div>
    </x-slot>

    <x-slot name="actions">
        <button
            type="button"
            class="dz-btn dz-btn-primary"
            id="btn-new-category"
            title="Criar uma nova categoria de receita ou despesa"
            data-bs-toggle="modal"
            data-bs-target="#modalCategoryForm"
        >
            <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
            Nova Categoria
        </button>
    </x-slot>

    <div class="container-xxl py-4 px-3 px-lg-4 categories-page cat-page budgets-page">
        @if (session('success'))
            <x-alert type="success" class="mb-4" :message="session('success')" />
        @endif
        @if ($errors->any() && ! $categoryModalOpen && old('_form') !== 'budget-store')
            <x-alert type="danger" class="mb-4" :title="$errors->has('category') || old('_form') === 'category-destroy' ? 'Não foi possível excluir a categoria' : 'Não foi possível salvar'">
                <ul class="mb-0 ps-3 small">
                    @foreach ($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </x-alert>
        @endif

        <!-- TOP KPIS DUOZEN 2.0 -->
        <section class="dz-kpi-grid mb-4">
            <!-- Metas Planejadas -->
            <div class="dz-card dz-kpi-card">
                <div class="dz-kpi-card__head">
                    <span class="dz-kpi-card__label">Metas de Orçamento</span>
                    <div class="dz-kpi-card__icon-box dz-kpi-card__icon-box--primary">
                        <x-dz-icon name="target" />
                    </div>
                </div>
                <div>
                    <div class="dz-kpi-card__value text-primary dz-privacy-blur">
                        R$ {{ number_format($totalBudgeted, 2, ',', '.') }}
                    </div>
                    <div class="dz-kpi-card__footer">
                        <span>{{ $budgetableExpenseCount }} categorias planejáveis</span>
                    </div>
                </div>
            </div>

            <!-- Gasto Real do Mês -->
            <div class="dz-card dz-kpi-card">
                <div class="dz-kpi-card__head">
                    <span class="dz-kpi-card__label">Gasto Real no Mês</span>
                    <div class="dz-kpi-card__icon-box dz-kpi-card__icon-box--warning">
                        <x-dz-icon name="chart" />
                    </div>
                </div>
                <div>
                    <div class="dz-kpi-card__value text-warning dz-privacy-blur">
                        R$ {{ number_format($totalSpent, 2, ',', '.') }}
                    </div>
                    @if($totalBudgeted > 0)
                        <div class="dz-progress-bar">
                            <div class="dz-progress-bar__fill" style="width: {{ $budgetUsagePct }}%; background: #8A6116;"></div>
                        </div>
                        <div class="dz-kpi-card__footer" style="margin-top: 0.5rem;">
                            <span>{{ number_format($budgetUsagePct, 1, ',', '.') }}% do planejado</span>
                        </div>
                    @else
                        <div class="dz-kpi-card__footer">
                            <span>Defina metas nas categorias abaixo</span>
                        </div>
                    @endif
                </div>
            </div>

            <!-- Categorias de Despesa -->
            <div class="dz-card dz-kpi-card">
                <div class="dz-kpi-card__head">
                    <span class="dz-kpi-card__label">Despesas</span>
                    <div class="dz-kpi-card__icon-box dz-kpi-card__icon-box--danger">
                        <span class="dz-dot dz-dot--danger" aria-hidden="true"></span>
                    </div>
                </div>
                <div>
                    <div class="dz-kpi-card__value" style="color: var(--dz-text-title);">
                        {{ $categoriesExpense->count() }}
                    </div>
                    <div class="dz-kpi-card__footer">
                        <span>{{ $reservedExpenseCount }} reservada(s) do sistema</span>
                    </div>
                </div>
            </div>

            <!-- Categorias de Receita -->
            <div class="dz-card dz-kpi-card">
                <div class="dz-kpi-card__head">
                    <span class="dz-kpi-card__label">Receitas</span>
                    <div class="dz-kpi-card__icon-box dz-kpi-card__icon-box--success">
                        <span class="dz-dot dz-dot--success" aria-hidden="true"></span>
                    </div>
                </div>
                <div>
                    <div class="dz-kpi-card__value" style="color: var(--dz-text-title);">
                        {{ $categoriesIncome->count() }}
                    </div>
                    <div class="dz-kpi-card__footer">
                        <span>Categorias de entrada</span>
                        <button type="button" class="btn btn-link p-0 fw-bold" style="color: var(--dz-primary); text-decoration: none; font-size: 0.8rem;" data-bs-toggle="modal" data-bs-target="#modalCategoryForm">+ Nova</button>
                    </div>
                </div>
            </div>
        </section>

            <div id="orcamento" class="budgets-page mb-4">
                @include('budgets.partials.embedded')
            </div>

            <div class="row g-4 g-lg-3 gx-lg-4 align-items-start cat-lists-row">
                <div class="col-12 col-lg-6">
                    <section class="h-100" aria-labelledby="cat-income-heading">
                        <div class="cat-list-header cat-list-header--income d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                            <div class="cat-list-header__title-wrap min-w-0">
                                <span class="cat-list-header__icon cat-list-header__icon--income" aria-hidden="true">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m7-7H5" /></svg>
                                </span>
                                <div class="min-w-0">
                                    <span class="cat-section-kicker">Entradas</span>
                                    <h3 class="h5 mb-0" id="cat-income-heading">Receitas</h3>
                                </div>
                            </div>
                            <div class="d-flex flex-wrap align-items-center gap-2 flex-shrink-0">
                                @if ($categoriesIncome->isNotEmpty())
                                    <span class="cat-list-header__count badge bg-success-subtle text-success-emphasis border border-success-subtle">
                                        {{ $categoriesIncome->count() }} {{ $categoriesIncome->count() === 1 ? 'categoria' : 'categorias' }}
                                    </span>
                                @endif
                                @include('budgets.partials.income-toolbar')
                            </div>
                        </div>

                        <div class="cat-mosaic" role="list">
                            @forelse ($categoriesIncome as $cat)
                                @include('categories.partials.category-card', ['category' => $cat])
                            @empty
                                <div class="cat-empty text-center py-4 px-3">
                                    <div class="rounded-3 bg-white bg-opacity-50 d-inline-flex align-items-center justify-content-center p-3 mb-3 shadow-sm">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="40" height="40" fill="none" viewBox="0 0 24 24" stroke="rgb(var(--bs-success-rgb))" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 4v16m7-7H5" /></svg>
                                    </div>
                                    <p class="fw-semibold text-body mb-1">Nenhuma categoria de receita</p>
                                    <p class="small text-secondary mb-0 mx-auto" style="max-width: 18rem;">Use <strong>Nova categoria</strong> e tipo <strong>Receita</strong>.</p>
                                </div>
                            @endforelse
                        </div>
                    </section>
                </div>

                <div class="col-12 col-lg-6">
                    <section class="h-100" aria-labelledby="cat-expense-heading">
                        <div class="cat-list-header cat-list-header--expense d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                            <div class="cat-list-header__title-wrap min-w-0">
                                <span class="cat-list-header__icon cat-list-header__icon--expense" aria-hidden="true">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 12H4" /></svg>
                                </span>
                                <div class="min-w-0">
                                    <span class="cat-section-kicker">Saídas</span>
                                    <h3 class="h5 mb-0" id="cat-expense-heading">Despesas</h3>
                                </div>
                            </div>
                            @if ($categoriesExpense->isNotEmpty())
                                <span class="cat-list-header__count badge bg-danger-subtle text-danger-emphasis border border-danger-subtle flex-shrink-0">
                                    {{ $categoriesExpense->count() }} {{ $categoriesExpense->count() === 1 ? 'categoria' : 'categorias' }}
                                </span>
                            @endif
                        </div>

                        <div class="cat-mosaic" role="list">
                            @forelse ($categoriesExpense as $cat)
                                @include('categories.partials.category-card', [
                                    'category' => $cat,
                                    'budgetRow' => $cat->isReservedSystemCategory() ? null : $budgets->firstWhere('category_id', $cat->id),
                                    'spentInMonth' => $cat->isReservedSystemCategory() ? null : (float) ($spentByCategory[$cat->id] ?? 0),
                                    'coupleIncome' => $cat->isReservedSystemCategory() ? null : (float) (Auth::user()->couple->monthly_income ?? 0),
                                ])
                            @empty
                                <div class="cat-empty text-center py-4 px-3">
                                    <div class="rounded-3 bg-white bg-opacity-50 d-inline-flex align-items-center justify-content-center p-3 mb-3 shadow-sm">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="40" height="40" fill="none" viewBox="0 0 24 24" stroke="rgb(var(--bs-danger-rgb))" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M20 12H4" /></svg>
                                    </div>
                                    <p class="fw-semibold text-body mb-1">Nenhuma categoria de despesa</p>
                                    <p class="small text-secondary mb-0 mx-auto" style="max-width: 18rem;">Use <strong>Nova categoria</strong> com tipo <strong>Despesa</strong>.</p>
                                </div>
                            @endforelse
                        </div>
                    </section>
                </div>
            </div>

            @if (isset($categoriesInactive) && $categoriesInactive->isNotEmpty())
                <div class="cat-inactive-section mt-5 pt-4 border-top border-secondary-subtle">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <button
                            class="btn btn-link text-decoration-none p-0 d-flex align-items-center gap-2 text-secondary fw-semibold cat-collapse-toggle collapsed"
                            type="button"
                            data-bs-toggle="collapse"
                            data-bs-target="#categories-desativadas-collapse"
                            aria-expanded="false"
                            aria-controls="categories-desativadas-collapse"
                        >
                            <svg class="cat-collapse-toggle__arrow" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                <polyline points="9 18 15 12 9 6"></polyline>
                            </svg>
                            <span class="fs-6">Categorias desativadas</span>
                            <span class="badge rounded-pill bg-secondary-subtle text-secondary border border-secondary-subtle px-2 py-1">{{ $categoriesInactive->count() }}</span>
                        </button>
                    </div>

                    <div class="collapse" id="categories-desativadas-collapse">
                        <div class="row g-3 row-cols-1 row-cols-md-2 row-cols-lg-3 pt-2">
                            @foreach ($categoriesInactive as $cat)
                                <div class="col">
                                    @include('categories.partials.category-card', ['category' => $cat])
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif
        </div>

    <div
        class="modal fade"
        id="modalCategoryForm"
        tabindex="-1"
        aria-labelledby="modalCategoryFormLabel"
        aria-hidden="true"
        data-open-on-load="{{ $categoryModalOpen ? '1' : '0' }}"
    >
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-cat-form">
            <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
                <form
                    id="category-form"
                    action="{{ $formAction }}"
                    method="POST"
                    class="d-flex flex-column"
                    data-store-url="{{ route('categories.store') }}"
                >
                    @csrf
                    @if ($catFormMode === 'category-update' && $editingCategoryId)
                        @method('PUT')
                    @endif
                    <input type="hidden" name="_form" id="category-form-mode" value="{{ $catFormMode }}">
                    <input type="hidden" name="editing_category_id" id="category-editing-id" value="{{ $editingCategoryId }}">

                    <div class="modal-header align-items-start cat-modal-form-head">
                        <div class="pe-3">
                            <h2 class="modal-title h5 mb-1" id="modalCategoryFormLabel">
                                <span
                                    id="category-form-title"
                                    data-title-new="Nova categoria"
                                    data-title-edit="Editar categoria"
                                >{{ $catFormMode === 'category-update' ? 'Editar categoria' : 'Nova categoria' }}</span>
                            </h2>
                            <p class="small text-secondary mb-0 fw-normal">Nome, tipo e cor.</p>
                        </div>
                        <button type="button" class="btn-close flex-shrink-0 mt-1" data-bs-dismiss="modal" aria-label="Fechar"></button>
                    </div>

                    <div class="modal-body vstack gap-3 py-3">
                        <div>
                            <x-input-label for="name" value="Nome" />
                            <x-text-input id="name" name="name" type="text" class="mt-1" required placeholder="Ex.: Alimentação, Salário…" value="{{ $categoryModalOpen ? old('name') : '' }}" />
                            <x-input-error :messages="$errors->get('name')" class="mt-2" />
                        </div>
                        <div class="row g-3 align-items-end">
                            <div class="col-sm-7">
                                <x-input-label for="type" value="Tipo" />
                                <select id="type" name="type" class="form-select mt-1">
                                    <option value="expense" {{ $typeOld === 'expense' ? 'selected' : '' }}>Despesa</option>
                                    <option value="income" {{ $typeOld === 'income' ? 'selected' : '' }}>Receita</option>
                                </select>
                                <x-input-error :messages="$errors->get('type')" class="mt-2" />
                            </div>
                            <div class="col-sm-5">
                                <x-input-label for="color" value="Cor" />
                                <input
                                    type="color"
                                    id="color"
                                    name="color"
                                    value="{{ $colorOld }}"
                                    class="form-control form-control-color w-100 mt-1 category-form-color-input"
                                >
                                <x-input-error :messages="$errors->get('color')" class="mt-2" />
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer flex-wrap gap-2 justify-content-between border-top">
                        <x-secondary-button type="button" id="category-cancel-edit" class="rounded-pill px-4 {{ $catFormMode === 'category-update' ? '' : 'd-none' }}" data-bs-toggle="tooltip" data-bs-placement="top" title="Descartar edição e fechar o formulário">
                            Cancelar
                        </x-secondary-button>
                        <div class="ms-auto">
                            <x-primary-button type="submit" class="rounded-pill px-4" data-bs-toggle="tooltip" data-bs-placement="top" title="Salvar a categoria com os dados indicados">
                                <span id="category-submit-label">{{ $catFormMode === 'category-update' ? 'Atualizar' : 'Salvar' }}</span>
                            </x-primary-button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
