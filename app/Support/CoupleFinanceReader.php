<?php

namespace App\Support;

use App\Models\Account;
use App\Models\Budget;
use App\Models\Couple;
use App\Models\CreditCardStatement;
use App\Models\Debt;
use App\Models\DebtInstallment;
use App\Models\FinancialProject;
use App\Models\RecurringTransaction;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Consultas somente leitura usadas pelo servidor MCP, sempre dentro de um casal.
 * Reaproveita as regras do painel, dos orçamentos e das faturas para os números baterem com as telas.
 */
class CoupleFinanceReader
{
    public function __construct(private readonly Couple $couple) {}

    public static function month(?string $value): Carbon
    {
        return $value === null || $value === ''
            ? Carbon::now()->startOfMonth()
            : Carbon::createFromFormat('!Y-m', $value)->startOfMonth();
    }

    /** @return array<string, mixed> */
    public function monthSummary(Carbon $month): array
    {
        $totals = $this->couple->transactions()
            ->whereMatchesDashboardPeriod($month->month, $month->year)
            ->selectRaw('type, SUM(amount) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        $income = round((float) ($totals['income'] ?? 0), 2);
        $expense = round((float) ($totals['expense'] ?? 0), 2);
        $planned = $this->couple->resolvePlannedMonthlyIncomeForMonth($month->year, $month->month);

        $summary = [
            'mes' => $month->format('Y-m'),
            'entradas' => $income,
            'saidas' => $expense,
            'resultado' => round($income - $expense, 2),
            'renda_planejada' => round($planned, 2),
            'saidas_pct_da_renda' => $planned > 0 ? round($expense / $planned * 100, 1) : null,
            'contas' => $this->couple->accounts()->where('kind', Account::KIND_REGULAR)->orderBy('name')->get()
                ->map(fn (Account $a) => ['nome' => $a->name, 'saldo_atual' => (float) $a->balance])->all(),
            'cofrinhos' => $this->savings(),
            'dividas' => $this->debts(),
        ];

        if ($month->isSameMonth(Carbon::now())) {
            $forecast = DailyBudgetForecast::calculateForNextMonth($this->couple);
            $summary['livre_para_gastar'] = [
                'explicacao' => 'Renda planejada do próximo mês menos faturas, recorrentes e dívidas já contratadas, dividida pelos dias que faltam no mês atual.',
                'mes_que_paga' => sprintf('%04d-%02d', $forecast['target_year'], $forecast['target_month']),
                'renda' => $forecast['planned_income'],
                'faturas' => $forecast['card_invoices_total'],
                'recorrentes' => $forecast['recurring_expenses_total'],
                'dividas' => $forecast['debt_installments_total'],
                'livre' => $forecast['free_amount'],
                'dias_restantes' => $forecast['days_remaining_current_month'],
                'por_dia' => $forecast['daily_budget'],
            ];
        }

        return $summary;
    }

    /** @return list<array<string, mixed>> */
    public function savings(): array
    {
        return $this->couple->financialProjects()->active()->orderBy('name')->get()
            ->map(fn (FinancialProject $p) => [
                'nome' => $p->name,
                'saldo' => $p->isCustomAsset() ? $p->totalInvestedBrl() : $p->savedProgress(),
                'meta' => $p->target_amount !== null ? (float) $p->target_amount : null,
                'observacao' => $p->isCustomAsset() ? 'Ativo com cotação: o saldo é o valor investido, não o de mercado.' : null,
            ])->all();
    }

    /** @return array<string, mixed> */
    public function budget(Carbon $month): array
    {
        $spent = BudgetAlerts::spentByCategory((int) $this->couple->id, $month->year, $month->month);
        $budgets = Budget::effectiveQuery((int) $this->couple->id, $month->year, $month->month)->get()->keyBy('category_id');

        $rows = $this->couple->categories()
            ->where('type', 'expense')
            ->excludingCreditCardInvoicePayment()
            ->excludingInternalTransferCategories()
            ->get()
            ->map(function ($category) use ($spent, $budgets) {
                $limit = (float) ($budgets->get($category->id)?->amount ?? 0);
                $used = round((float) ($spent[$category->id] ?? 0), 2);

                return [
                    'categoria' => $category->name,
                    'orcamento' => $limit > 0 ? round($limit, 2) : null,
                    'gasto' => $used,
                    'restante' => $limit > 0 ? round($limit - $used, 2) : null,
                    'usado_pct' => $limit > 0 ? round($used / $limit * 100, 1) : null,
                ];
            })
            ->filter(fn (array $row) => $row['orcamento'] !== null || abs($row['gasto']) > 0.004)
            ->sortByDesc(fn (array $row) => $row['usado_pct'] ?? -1)
            ->values();

        return [
            'mes' => $month->format('Y-m'),
            'orcamento_total' => round((float) $rows->sum('orcamento'), 2),
            'gasto_nas_categorias_com_orcamento' => round((float) $rows->whereNotNull('orcamento')->sum('gasto'), 2),
            'categorias' => $rows->all(),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function invoices(Carbon $from, int $months): array
    {
        $cards = $this->couple->accounts()->where('kind', Account::KIND_CREDIT_CARD)->orderBy('name')->get();

        return collect(range(0, $months - 1))->map(function (int $offset) use ($from, $cards) {
            $month = $from->copy()->addMonths($offset);
            $purchases = $this->cardPurchases($month);
            $statements = CreditCardStatement::query()
                ->where('couple_id', $this->couple->id)
                ->where('reference_year', $month->year)
                ->where('reference_month', $month->month)
                ->get()->keyBy('account_id');

            $rows = $cards->map(function (Account $card) use ($purchases, $statements) {
                $split = self::splitInstallments($purchases->where('account_id', $card->id));
                $statement = $statements->get($card->id);
                // Fatura avulsa tem total próprio, sem compras lançadas.
                $total = $statement?->isAvulsa() ? (float) $statement->spent_total : $split['total'];

                return [
                    'cartao' => $card->name,
                    'total' => round($total, 2),
                    'parcelas' => $split['parcelas'],
                    'a_vista' => $split['a_vista'],
                    'situacao' => $statement?->isPaid() ? 'paga' : 'em aberto',
                    'falta_pagar' => $statement === null ? round($total, 2) : ($statement->isPaid() ? 0.0 : $statement->remainingToPay()),
                    'vencimento' => $statement?->due_date?->toDateString(),
                ];
            })->filter(fn (array $row) => abs($row['total']) > 0.004)->values();

            return [
                'mes' => $month->format('Y-m'),
                'total' => round((float) $rows->sum('total'), 2),
                'parcelas' => round((float) $rows->sum('parcelas'), 2),
                'a_vista' => round((float) $rows->sum('a_vista'), 2),
                'falta_pagar' => round((float) $rows->sum('falta_pagar'), 2),
                'cartoes' => $rows->all(),
            ];
        })->all();
    }

    /**
     * @param  array{mes?: ?string, data_inicial?: ?string, data_final?: ?string, categoria?: ?string, conta?: ?string, texto?: ?string, tipo?: ?string, limite?: ?int, pagina?: ?int}  $filters
     * @return array<string, mixed>
     */
    public function transactions(array $filters): array
    {
        $limit = (int) ($filters['limite'] ?? 50);
        $page = (int) ($filters['pagina'] ?? 1);

        $query = $this->couple->transactions()
            ->excludingInternalTransfers()
            ->when($filters['mes'] ?? null, function (Builder $q, string $value) {
                $month = self::month($value);
                $q->where('reference_year', $month->year)->where('reference_month', $month->month);
            })
            ->when($filters['data_inicial'] ?? null, fn (Builder $q, string $v) => $q->whereDate('date', '>=', $v))
            ->when($filters['data_final'] ?? null, fn (Builder $q, string $v) => $q->whereDate('date', '<=', $v))
            ->when($filters['tipo'] ?? null, fn (Builder $q, string $v) => $q->where('type', $v === 'entrada' ? 'income' : 'expense'))
            ->when($filters['texto'] ?? null, fn (Builder $q, string $v) => $q->where('description', 'like', self::contains($v)))
            ->when($filters['categoria'] ?? null, fn (Builder $q, string $v) => $q->whereHas('categorySplits.category', fn (Builder $c) => $c->where('name', 'like', self::contains($v))))
            ->when($filters['conta'] ?? null, fn (Builder $q, string $v) => $q->whereHas('accountModel', fn (Builder $a) => $a->where('name', 'like', self::contains($v))));

        $totals = (clone $query)->selectRaw('type, COUNT(*) as n, SUM(amount) as total')->groupBy('type')->get()->keyBy('type');
        $count = (int) $totals->sum('n');

        return [
            'encontrados' => $count,
            'total_entradas' => round((float) ($totals->get('income')?->total ?? 0), 2),
            'total_saidas' => round((float) ($totals->get('expense')?->total ?? 0), 2),
            'observacao' => 'Os totais somam o valor inteiro de cada lançamento encontrado, inclusive cofrinhos e pagamentos de fatura. Transferências entre contas ficam de fora.',
            'pagina' => $page,
            'paginas' => (int) max(1, ceil($count / $limit)),
            'lancamentos' => $query->with(['accountModel', 'categorySplits.category', 'user', 'creditCardStatementsPaidFor'])
                ->orderByDesc('date')->orderByDesc('id')->forPage($page, $limit)->get()
                ->map(fn (Transaction $t) => $this->presentTransaction($t))->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function changesSince(Carbon $since, int $limit): array
    {
        $query = $this->couple->transactions()->excludingInternalTransfers()
            ->where(fn (Builder $q) => $q->where('created_at', '>=', $since)->orWhere('updated_at', '>=', $since));
        $count = (clone $query)->count();

        return [
            'desde' => $since->format('Y-m-d H:i'),
            'encontrados' => $count,
            'incompleto' => $count > $limit,
            'observacao' => 'Mostra lançamentos criados ou alterados. Lançamentos excluídos não aparecem.',
            'lancamentos' => $query->with(['accountModel', 'categorySplits.category', 'user', 'creditCardStatementsPaidFor'])
                ->orderByDesc('updated_at')->orderByDesc('id')->limit($limit)->get()
                ->map(fn (Transaction $t) => $this->presentTransaction($t) + [
                    'mudanca' => $t->created_at?->gte($since) ? 'novo' : 'alterado',
                    'criado_em' => $t->created_at?->format('Y-m-d H:i'),
                ])->all(),
        ];
    }

    /**
     * Projeta a reserva a partir do próximo mês.
     *
     * @param  list<array{mes: string, valor: float|int, descricao?: ?string}>  $adjustments
     * @return array<string, mixed>
     */
    public function projection(float $startingReserve, float $monthlySpending, int $months, float $monthlyHelp, array $adjustments): array
    {
        $recurring = $this->couple->recurringTransactions()
            ->where('is_active', true)
            ->where('funding', RecurringTransaction::FUNDING_ACCOUNT)
            ->where(fn ($q) => $q->where('is_multiple', false)->orWhereNull('is_multiple'))
            ->orderByDesc('amount')->get();
        $fixed = round((float) $recurring->where('type', 'expense')->sum('amount'), 2);
        $extraIncome = round((float) $recurring->where('type', 'income')->sum('amount'), 2);

        $balance = round($startingReserve, 2);
        $first = Carbon::now()->startOfMonth()->addMonth();
        $rows = [];

        for ($i = 0; $i < $months; $i++) {
            $month = $first->copy()->addMonths($i);
            $key = $month->format('Y-m');
            $card = self::splitInstallments($this->cardPurchases($month));
            // O que já foi comprado à vista para esta fatura consome o gasto variável do mês.
            $variable = round(max($monthlySpending, $card['a_vista']), 2);
            $debts = round((float) DebtInstallment::query()
                ->where('couple_id', $this->couple->id)
                ->where('status', DebtInstallment::STATUS_PENDING)
                ->whereHas('debt', fn ($q) => $q->where('is_active', true))
                ->whereYear('due_date', $month->year)->whereMonth('due_date', $month->month)
                ->sum('amount'), 2);
            $adjustment = round((float) collect($adjustments)->where('mes', $key)->sum('valor'), 2);
            $income = round($this->couple->resolvePlannedMonthlyIncomeForMonth($month->year, $month->month) + $extraIncome, 2);

            $result = round($income + $monthlyHelp + $adjustment - $fixed - $card['parcelas'] - $variable - $debts, 2);
            $balance = round($balance + $result, 2);

            $rows[] = [
                'mes' => $key,
                'renda' => $income,
                'ajuda' => round($monthlyHelp, 2),
                'ajustes' => $adjustment,
                'fixas' => $fixed,
                'parcelas_do_cartao' => $card['parcelas'],
                'gasto_variavel' => $variable,
                'dividas' => $debts,
                'resultado' => $result,
                'reserva_no_fim' => $balance,
            ];
        }

        $lowest = collect($rows)->sortBy('reserva_no_fim')->first();

        return [
            'reserva_inicial' => round($startingReserve, 2),
            'menor_reserva' => ['mes' => $lowest['mes'], 'valor' => $lowest['reserva_no_fim']],
            'meses' => $rows,
            'contas_fixas_consideradas' => $recurring->where('type', 'expense')
                ->map(fn (RecurringTransaction $r) => ['descricao' => $r->description, 'valor' => (float) $r->amount])->values()->all(),
            'premissas' => [
                'Começa no próximo mês: o que ainda vai entrar ou sair no mês atual não está incluído.',
                'Contas fixas são os recorrentes ativos pagos pela conta. Recorrentes no cartão e os lançados várias vezes no mês devem caber no gasto variável.',
                'Parcelas são só as já lançadas; compras parceladas futuras não entram.',
                'A renda é a planejada no DuoZen. Aumentos futuros devem ir em ajustes.',
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function debts(): array
    {
        return $this->couple->debts()->where('is_active', true)->with('installments')->orderBy('name')->get()
            ->map(function (Debt $debt) {
                $pending = $debt->installments->where('status', DebtInstallment::STATUS_PENDING);

                return [
                    'nome' => $debt->name,
                    'parcelas_pendentes' => $pending->count(),
                    'valor_pendente' => round((float) $pending->sum('amount'), 2),
                    'ultimo_vencimento' => $pending->max('due_date')?->toDateString(),
                ];
            })->all();
    }

    /** @return Collection<int, Transaction> */
    private function cardPurchases(Carbon $month): Collection
    {
        return $this->couple->transactions()
            ->where('type', 'expense')
            ->where('reference_year', $month->year)
            ->where('reference_month', $month->month)
            ->whereHas('accountModel', fn (Builder $a) => $a->where('kind', Account::KIND_CREDIT_CARD))
            ->get();
    }

    /**
     * @param  Collection<int, Transaction>  $purchases
     * @return array{total: float, parcelas: float, a_vista: float}
     */
    private static function splitInstallments(Collection $purchases): array
    {
        $total = round((float) $purchases->sum('amount'), 2);
        $installments = round((float) $purchases->filter(fn (Transaction $t) => $t->installment_parent_id !== null
            || $t->installmentParcelSuffixFromDescription() !== null)->sum('amount'), 2);

        return ['total' => $total, 'parcelas' => $installments, 'a_vista' => round($total - $installments, 2)];
    }

    /** @return array<string, mixed> */
    private function presentTransaction(Transaction $t): array
    {
        return [
            'id' => (int) $t->id,
            'data' => Carbon::parse($t->date)->toDateString(),
            'mes_de_referencia' => sprintf('%04d-%02d', $t->reference_year, $t->reference_month),
            'tipo' => $t->type === 'income' ? 'entrada' : 'saida',
            'descricao' => $t->description,
            'valor' => (float) $t->amount,
            'conta' => $t->accountModel?->name,
            'categorias' => $t->categorySplits
                ->map(fn ($s) => ['nome' => $s->category?->name, 'valor' => (float) $s->amount])->all(),
            'lancado_por' => $t->user?->firstGivenName(),
            'natureza' => match (true) {
                $t->financial_project_id !== null => 'cofrinho',
                $t->creditCardStatementsPaidFor->isNotEmpty() => 'pagamento de fatura',
                default => 'comum',
            },
        ];
    }

    private static function contains(string $value): string
    {
        return '%'.addcslashes($value, '%_\\').'%';
    }
}
