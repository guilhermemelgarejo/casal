<?php

namespace App\Support;

use App\Models\Budget;
use App\Models\Category;
use App\Models\Couple;
use App\Models\TransactionCategorySplit;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Alertas de orçamento por categoria.
 *
 * Olha o mês atual e o seguinte (as compras no cartão de hoje caem na fatura do
 * mês seguinte) e devolve as categorias que cruzaram uma faixa ainda não avisada.
 * Cada faixa é avisada uma única vez por categoria e mês; quem marca é o cache
 * (CACHE_STORE=database em produção), sem tabela nova.
 */
class BudgetAlerts
{
    private const MONTHS = [
        1 => 'janeiro', 2 => 'fevereiro', 3 => 'março', 4 => 'abril', 5 => 'maio', 6 => 'junho',
        7 => 'julho', 8 => 'agosto', 9 => 'setembro', 10 => 'outubro', 11 => 'novembro', 12 => 'dezembro',
    ];

    /** @return list<int> */
    public static function thresholds(): array
    {
        $values = array_map('intval', (array) config('duozen.budget_alerts.thresholds', [80, 100]));
        $values = array_values(array_unique(array_filter($values, fn (int $v) => $v > 0)));
        sort($values);

        return $values;
    }

    /**
     * Alertas pendentes do casal: no máximo um por categoria e mês, com a maior faixa cruzada.
     *
     * @return Collection<int, array{category_id:int, category:string, year:int, month:int, month_label:string, is_next_month:bool, threshold:int, pct:float, spent:float, budget:float, remaining:float, keys:list<string>}>
     */
    public static function pendingFor(Couple $couple, CarbonInterface $now): Collection
    {
        $thresholds = self::thresholds();
        $alerts = collect();

        if ($thresholds === []) {
            return $alerts;
        }

        $current = $now->copy()->startOfMonth();
        foreach ([$current, $current->copy()->addMonthNoOverflow()] as $index => $anchor) {
            $year = (int) $anchor->year;
            $month = (int) $anchor->month;

            $budgets = Budget::effectiveQuery((int) $couple->id, $year, $month)
                ->where('amount', '>', 0)
                ->whereHas('category', fn ($q) => $q->where('is_active', true)
                    ->excludingCreditCardInvoicePayment()
                    ->excludingInternalTransferCategories()
                    // Aporte em cofrinho acima do planejado é bom sinal, não alerta.
                    ->where(fn ($q) => $q->whereNull('system_key')->orWhere('system_key', '!=', Category::SYSTEM_KEY_INVESTMENTS)))
                ->with('category')
                ->get();

            if ($budgets->isEmpty()) {
                continue;
            }

            $spent = self::spentByCategory((int) $couple->id, $year, $month);

            foreach ($budgets as $budget) {
                $budgetAmount = (float) $budget->amount;
                $spentAmount = (float) ($spent[$budget->category_id] ?? 0);
                $pct = $budgetAmount > 0 ? ($spentAmount / $budgetAmount) * 100 : 0;

                $crossed = array_values(array_filter($thresholds, fn (int $t) => $pct + 0.00001 >= $t));
                if ($crossed === []) {
                    continue;
                }

                $keys = array_map(fn (int $t) => self::key((int) $couple->id, (int) $budget->category_id, $year, $month, $t), $crossed);
                $highest = max($crossed);
                if (Cache::has(self::key((int) $couple->id, (int) $budget->category_id, $year, $month, $highest))) {
                    continue;
                }

                $alerts->push([
                    'category_id' => (int) $budget->category_id,
                    'category' => (string) $budget->category->name,
                    'year' => $year,
                    'month' => $month,
                    'month_label' => self::MONTHS[$month].'/'.$year,
                    'is_next_month' => $index === 1,
                    'threshold' => $highest,
                    'pct' => round($pct, 1),
                    'spent' => round($spentAmount, 2),
                    'budget' => round($budgetAmount, 2),
                    'remaining' => round($budgetAmount - $spentAmount, 2),
                    'keys' => $keys,
                ]);
            }
        }

        return $alerts->sortByDesc('pct')->values();
    }

    /** Marca as faixas como avisadas até bem depois do fim do mês do orçamento. */
    public static function markSent(Collection $alerts, CarbonInterface $now): void
    {
        foreach ($alerts as $alert) {
            $expires = $now->copy()->setDate($alert['year'], $alert['month'], 1)->addMonthsNoOverflow(3);
            foreach ($alert['keys'] as $key) {
                Cache::put($key, true, $expires);
            }
        }
    }

    public static function key(int $coupleId, int $categoryId, int $year, int $month, int $threshold): string
    {
        return "budget-alert:{$coupleId}:{$categoryId}:{$year}-{$month}:{$threshold}";
    }

    /** @return array<int, float> */
    private static function spentByCategory(int $coupleId, int $year, int $month): array
    {
        return TransactionCategorySplit::query()
            ->whereHas('transaction', function ($q) use ($coupleId, $month, $year) {
                $q->where('couple_id', $coupleId)
                    ->where('type', 'expense')
                    ->where('reference_month', $month)
                    ->where('reference_year', $year)
                    ->excludingCreditCardInvoicePayments()
                    ->excludingInternalTransfers();
            })
            ->selectRaw('category_id, SUM(amount) as total')
            ->groupBy('category_id')
            ->pluck('total', 'category_id')
            ->map(fn ($v) => (float) $v)
            ->all();
    }
}
