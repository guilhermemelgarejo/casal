<?php

namespace App\Support;

use App\Models\Account;
use App\Models\Category;
use App\Models\CreditCardStatement;
use App\Models\FinancialProject;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Regras para criar lançamentos, usadas pela tela e pelo MCP.
 */
class TransactionCreator
{
    /**
     * @return array{errors: array<string, array<int, string>>}|array{pairs: array<int, array{category_id: int, cents: int}>}
     */
    public function parseCategoryAllocations(mixed $raw, int $amountCents, string $type, int $coupleId): array
    {
        if ($amountCents < 1) {
            return ['errors' => ['amount' => ['Valor inválido.']]];
        }

        if (! is_array($raw)) {
            return ['errors' => ['category_allocations' => ['Dados de categorias inválidos.']]];
        }

        $pairs = [];
        $sum = 0;

        foreach ($raw as $row) {
            if (! is_array($row)) {
                return ['errors' => ['category_allocations' => ['Dados de categorias inválidos.']]];
            }
            $cid = isset($row['category_id']) ? (int) $row['category_id'] : 0;
            $amtStr = isset($row['amount']) ? trim((string) $row['amount']) : '';
            if ($cid < 1 && $amtStr === '') {
                continue;
            }
            if ($cid < 1 || $amtStr === '') {
                return ['errors' => ['category_allocations' => ['Cada linha utilizada precisa de categoria e valor maior que zero.']]];
            }
            $cRow = (int) round(((float) str_replace(',', '.', $amtStr)) * 100);
            if ($cRow < 1) {
                return ['errors' => ['category_allocations' => ['Cada linha utilizada precisa de categoria e valor maior que zero.']]];
            }

            $category = Category::find($cid);
            if (! $category || (int) $category->couple_id !== $coupleId) {
                return ['errors' => ['category_allocations' => ['Categoria inválida.']]];
            }
            if ($category->isCreditCardInvoicePayment()) {
                return ['errors' => ['category_allocations' => ['Não é possível usar a categoria de quitação de fatura neste lançamento.']]];
            }
            if ($category->isInternalTransferCategory()) {
                return ['errors' => ['category_allocations' => ['Não é possível usar categorias reservadas a transferências entre contas neste lançamento.']]];
            }
            if ($category->type !== $type) {
                return ['errors' => ['category_allocations' => ['Todas as categorias devem ser do mesmo tipo (Receita ou Despesa).']]];
            }

            $pairs[] = ['category_id' => $cid, 'cents' => $cRow];
            $sum += $cRow;
        }

        if (count($pairs) < 1) {
            return ['errors' => ['category_allocations' => ['Indique pelo menos uma categoria com valor.']]];
        }

        if (count($pairs) > 5) {
            return ['errors' => ['category_allocations' => ['No máximo 5 categorias por lançamento.']]];
        }

        if ($sum !== $amountCents) {
            return ['errors' => ['category_allocations' => ['A soma dos valores por categoria deve ser exatamente igual ao valor total do lançamento.']]];
        }

        return ['pairs' => $pairs];
    }

    /**
     * @return array{errors: array<string, array<int, string>>}|array<string, mixed>
     */
    public function resolveContext(array $input, int $coupleId): array
    {
        $account = Account::find($input['account_id']);
        if (! $account || (int) $account->couple_id !== $coupleId) {
            abort(403);
        }

        $funding = ($input['funding'] ?? null);

        if ($funding === 'credit_card') {
            if (! $account->isCreditCard()) {
                return ['errors' => [
                    'account_id' => ['Selecione um cartão de crédito cadastrado.'],
                ]];
            }
            if (filled($input['payment_method'] ?? null)) {
                return ['errors' => [
                    'payment_method' => ['Em cartão de crédito não informe forma de pagamento separada; o cartão já identifica o meio.'],
                ]];
            }
            $paymentMethod = null;
        } else {
            if ($account->isCreditCard()) {
                return ['errors' => [
                    'account_id' => ['Para Pix, débito, dinheiro etc., escolha uma conta (não um cartão de crédito).'],
                ]];
            }
            if (! filled($input['payment_method'] ?? null)) {
                return ['errors' => [
                    'payment_method' => ['Selecione a forma de pagamento.'],
                ]];
            }
            if (! $account->allowsPaymentMethod($input['payment_method'])) {
                return ['errors' => [
                    'payment_method' => ['Esta forma de pagamento não está habilitada para a conta selecionada.'],
                ]];
            }
            $paymentMethod = $input['payment_method'];
        }

        $isCredit = $funding === 'credit_card';
        $installments = $isCredit ? (int) (array_key_exists('installments', $input) ? $input['installments'] : 1) : 1;
        if ($isCredit && $installments < 1) {
            return ['errors' => [
                'installments' => ['Informe a quantidade de parcelas.'],
            ]];
        }

        $amountNormalized = str_replace(',', '.', (string) $input['amount']);
        $amountCents = (int) round(((float) $amountNormalized) * 100);
        $baseCents = intdiv($amountCents, $installments);
        $remainderCents = $amountCents - ($baseCents * $installments);

        $startDate = Carbon::parse($input['date']);
        $startDateStr = $startDate->toDateString();
        $baseDescription = (string) $input['description'];

        if ($isCredit) {
            if (filled($input['reference_month'] ?? null) && filled($input['reference_year'] ?? null)) {
                $referenceMonth = (int) ($input['reference_month'] ?? null);
                $referenceYear = (int) ($input['reference_year'] ?? null);
            } else {
                $refDefault = Carbon::now()->startOfMonth()->addMonth();
                $referenceMonth = (int) $refDefault->month;
                $referenceYear = (int) $refDefault->year;
            }
        } else {
            $referenceMonth = (int) (($input['reference_month'] ?? null) ?: $startDate->month);
            $referenceYear = (int) (($input['reference_year'] ?? null) ?: $startDate->year);
        }
        $referenceBase = Carbon::createFromDate($referenceYear, $referenceMonth, 1);

        return [
            'account' => $account,
            'funding' => $funding,
            'paymentMethod' => $paymentMethod,
            'isCredit' => $isCredit,
            'installments' => $installments,
            'amountNormalized' => $amountNormalized,
            'amountCents' => $amountCents,
            'baseCents' => $baseCents,
            'remainderCents' => $remainderCents,
            'startDate' => $startDate,
            'startDateStr' => $startDateStr,
            'baseDescription' => $baseDescription,
            'referenceMonth' => $referenceMonth,
            'referenceYear' => $referenceYear,
            'referenceBase' => $referenceBase,
        ];
    }

    /**
     * @param  array<int, array{category_id: int, cents: int}>  $pairs
     * @return array{errors: array<string, array<int, string>>}|array{financial_project_id: int|null}
     */
    public function validateFinancialProject(
        array $input,
        array $ctx,
        array $pairs,
        int $coupleId,
        ?string $txTypeOverride = null,
        ?int $currentFpId = null
    ): array {
        $raw = ($input['financial_project_id'] ?? null);
        $fpId = ($raw === null || $raw === '') ? null : (int) $raw;

        $categoryIds = array_values(array_unique(array_map(fn ($p) => (int) $p['category_id'], $pairs)));
        $categories = Category::query()
            ->where('couple_id', $coupleId)
            ->whereIn('id', $categoryIds)
            ->get()
            ->keyBy('id');

        $hasInv = false;
        $hasW = false;
        foreach ($pairs as $p) {
            $c = $categories->get((int) $p['category_id']);
            if ($c?->isInvestmentsCategory()) {
                $hasInv = true;
            }
            if ($c?->isPiggyBankWithdrawalCategory()) {
                $hasW = true;
            }
        }

        if ($fpId !== null) {
            $project = FinancialProject::query()
                ->where('couple_id', $coupleId)
                ->whereKey($fpId)
                ->first();
            if (! $project) {
                return ['errors' => ['financial_project_id' => ['Cofrinho inválido.']]];
            }
            if (! $project->is_active && ($currentFpId === null || $currentFpId !== (int) $project->id)) {
                return ['errors' => ['financial_project_id' => ['Este cofrinho está desativado.']]];
            }
            if ($ctx['isCredit']) {
                return ['errors' => ['financial_project_id' => ['Cofrinho só em conta corrente (não em cartão).']]];
            }
            if (! $hasInv && ! $hasW) {
                return ['errors' => ['financial_project_id' => ['Use projeto só com as categorias Investimentos ou Retirada de cofrinho.']]];
            }
        }

        $txType = $txTypeOverride ?? (string) $input['type'];

        if ($hasInv) {
            if ($ctx['isCredit']) {
                return ['errors' => ['category_allocations' => ['Investimentos não se aplica em compras no cartão de crédito.']]];
            }
            if ($txType !== 'expense') {
                return ['errors' => ['category_allocations' => ['Investimentos exige um lançamento do tipo despesa.']]];
            }
        }
        if ($hasW) {
            if ($ctx['isCredit']) {
                return ['errors' => ['category_allocations' => ['Retirada de cofrinho não se aplica em compras no cartão de crédito.']]];
            }
            if ($txType !== 'income') {
                return ['errors' => ['category_allocations' => ['Retirada de cofrinho exige um lançamento do tipo receita.']]];
            }
            if ($fpId === null) {
                return ['errors' => ['financial_project_id' => ['Selecione o cofrinho para a retirada.']]];
            }
        }

        return ['financial_project_id' => $fpId];
    }

    /**
     * Ciclos de fatura (mês e ano) que a compra ocupa, um por parcela.
     *
     * @param  array<string, mixed>  $ctx
     * @return list<array{m: int, y: int}>
     */
    public function cycles(array $ctx): array
    {
        $cycles = [];
        for ($i = 0; $i < (int) $ctx['installments']; $i++) {
            $ref = $ctx['referenceBase']->copy()->addMonths($i);
            $cycles[] = ['m' => (int) $ref->month, 'y' => (int) $ref->year];
        }

        return $cycles;
    }

    /** @param  array<string, mixed>  $ctx */
    public function hasAvulsaStatement(array $ctx): bool
    {
        return $this->statementsFor($ctx)->contains(fn (CreditCardStatement $s) => (bool) $s->is_avulsa);
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @return Collection<int, CreditCardStatement>
     */
    public function statementsFor(array $ctx): Collection
    {
        return CreditCardStatement::query()
            ->where('couple_id', $ctx['account']->couple_id)
            ->where('account_id', $ctx['account']->id)
            ->where(function ($q) use ($ctx) {
                foreach ($this->cycles($ctx) as $c) {
                    $q->orWhere(fn ($qq) => $qq->where('reference_month', $c['m'])->where('reference_year', $c['y']));
                }
            })
            ->get();
    }

    /**
     * Grava o lançamento, com um registro por parcela. As regras acima devem ter sido conferidas antes.
     *
     * @param  array<string, mixed>  $ctx  retorno de resolveContext()
     * @param  array<int, array{category_id: int, cents: int}>  $pairs
     * @return list<Transaction>
     */
    public function create(
        User $user,
        array $ctx,
        array $pairs,
        string $type,
        ?int $financialProjectId = null,
        ?int $recurringTemplateId = null,
        bool $isRefund = false,
        ?int $refundOfId = null,
    ): array {
        return DB::transaction(function () use ($user, $ctx, $pairs, $type, $financialProjectId, $recurringTemplateId, $isRefund, $refundOfId) {
            $installmentParentId = null;
            $transactions = [];
            $installments = $ctx['installments'];
            $baseCents = $ctx['baseCents'];
            $remainderCents = $ctx['remainderCents'];
            $startDate = $ctx['startDate'];
            $referenceBase = $ctx['referenceBase'];
            $baseDescription = $ctx['baseDescription'];
            $paymentMethod = $ctx['paymentMethod'];
            $sign = $isRefund ? -1 : 1;

            $parcelCentsList = [];
            for ($j = 0; $j < $installments; $j++) {
                $parcelCentsList[] = $baseCents + ($j === $installments - 1 ? $remainderCents : 0);
            }

            $perParcelSplits = TransactionCategorySplitDistribution::perParcel(
                $ctx['amountCents'],
                $pairs,
                $parcelCentsList
            );

            for ($i = 0; $i < $installments; $i++) {
                $parcelIndex = $i + 1;
                $cents = $parcelCentsList[$i];
                $parcelAmount = number_format(($cents * $sign) / 100, 2, '.', '');

                $ref = $referenceBase->copy()->addMonths($i);
                $data = [
                    'couple_id' => $user->couple_id,
                    'user_id' => $user->id,
                    'account_id' => $ctx['account']->id,
                    'description' => $installments > 1
                        ? $baseDescription.' (Parcela '.$parcelIndex.'/'.$installments.')'
                        : $baseDescription,
                    'amount' => $parcelAmount,
                    'payment_method' => $paymentMethod,
                    'type' => $type,
                    'date' => $startDate->toDateString(),
                    'reference_month' => (int) $ref->month,
                    'reference_year' => (int) $ref->year,
                    'financial_project_id' => $financialProjectId,
                ];

                if ($refundOfId !== null) {
                    $data['refund_of_transaction_id'] = $refundOfId;
                }

                if ($installments === 1 && $recurringTemplateId !== null && $parcelIndex === 1) {
                    $data['recurring_transaction_id'] = $recurringTemplateId;
                }

                if ($installments > 1) {
                    if ($i === 0) {
                        $data['installment_parent_id'] = null;
                    } else {
                        $data['installment_parent_id'] = $installmentParentId;
                    }
                }

                $created = Transaction::create($data);

                $splitRows = [];
                foreach ($perParcelSplits[$i] as $line) {
                    $splitRows[] = [
                        'category_id' => $line['category_id'],
                        'amount' => number_format(($line['cents'] * $sign) / 100, 2, '.', ''),
                    ];
                }
                $created->syncCategorySplits($splitRows);

                if ($installments > 1 && $i === 0) {
                    $installmentParentId = $created->id;
                }

                $transactions[] = $created;
            }

            return $transactions;
        });
    }
}
