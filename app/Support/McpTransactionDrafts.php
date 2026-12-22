<?php

namespace App\Support;

use App\Models\Account;
use App\Models\Category;
use App\Models\CreditCardStatement;
use App\Models\McpToken;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Lançamentos pedidos pelo MCP, em duas etapas: prepare() confere e resume sem gravar; confirm() grava.
 */
class McpTransactionDrafts
{
    public const MINUTES = 30;

    private readonly User $user;

    private readonly int $coupleId;

    public function __construct(private readonly McpToken $token, private readonly TransactionCreator $creator = new TransactionCreator)
    {
        $this->user = $token->user;
        $this->coupleId = (int) $token->couple_id;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    public function prepare(array $items): array
    {
        // Congela data e fatura: o que foi mostrado é o que será gravado, mesmo se o dia virar.
        $entries = $this->resolve($items);
        $items = array_map(fn (array $item, array $entry) => array_merge($item, [
            'data' => $entry['ctx']['startDateStr'],
            'mes_referencia' => $this->month($entry['ctx']['referenceBase']),
        ]), $items, $entries);

        $summary = $this->summary($entries);
        $code = Str::random(20);
        Cache::put($this->key($code), ['items' => $items, 'summary' => $summary], now()->addMinutes(self::MINUTES));

        return [
            'situacao' => 'Nada foi gravado. Mostre este resumo ao usuário e só confirme depois do ok dele.',
            'codigo' => $code,
            'validade_minutos' => self::MINUTES,
        ] + $summary;
    }

    /** @return array<string, mixed> */
    public function confirm(string $code): array
    {
        // Um por vez no casal: duas confirmações simultâneas não gravam em dobro.
        return Cache::lock('mcp-draft-couple:'.$this->coupleId, 60)->block(10, function () use ($code) {
            $draft = Cache::get($this->key($code));
            if ($draft === null) {
                $this->fail('Código inválido ou vencido. Prepare os lançamentos de novo.');
            }
            if (isset($draft['result'])) {
                return ['situacao' => 'Já estava gravado. Nada foi repetido.'] + $draft['result'];
            }

            $entries = $this->resolve($draft['items']);
            if ($this->summary($entries) !== $draft['summary']) {
                $this->fail('Os dados do casal mudaram desde o resumo. Nada foi gravado. Prepare de novo e mostre o novo resumo.');
            }

            return DB::transaction(function () use ($code, $draft, $entries) {
                $created = [];
                foreach ($entries as $entry) {
                    $rows = $this->creator->create($this->user, $entry['ctx'], $entry['pairs'], $entry['type']);
                    $created[] = [
                        'ids' => array_map(fn (Transaction $t) => (int) $t->id, $rows),
                        'descricao' => $entry['ctx']['baseDescription'],
                        'valor' => $entry['ctx']['amountCents'] / 100,
                    ];
                }

                $result = ['gravados' => $created];
                Cache::put($this->key($code), $draft + ['result' => $result], now()->addDay());

                return ['situacao' => 'Gravado.'] + $result;
            });
        });
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array{type: string, ctx: array<string, mixed>, pairs: array<int, array{category_id: int, cents: int}>, categories: list<array<string, mixed>>}>
     */
    private function resolve(array $items): array
    {
        $accounts = Account::query()->where('couple_id', $this->coupleId)->orderBy('name')->get();
        $categories = Category::query()->active()->where('couple_id', $this->coupleId)->orderBy('name')->get()
            ->reject(fn (Category $c) => $c->isReservedSystemCategory() || $c->isCofrinhoSystemCategory());

        $entries = [];
        foreach (array_values($items) as $i => $item) {
            $entries[] = $this->resolveOne($item, $accounts, $categories, 'Lançamento '.($i + 1).': ');
        }

        return $entries;
    }

    private function resolveOne(array $item, Collection $accounts, Collection $categories, string $label): array
    {
        $type = $item['tipo'] === 'entrada' ? 'income' : 'expense';
        $account = $this->match($accounts, $item['conta'], $label.'conta');
        $isCard = $account->isCreditCard();
        $installments = (int) ($item['parcelas'] ?? 1);

        if ($isCard && $type === 'income') {
            $this->fail($label.'entrada precisa de uma conta, não de um cartão. Estorno é feito no aplicativo.');
        }
        if (! $isCard && $installments > 1) {
            $this->fail($label.'só compra no cartão de crédito pode ser parcelada.');
        }
        if (! $isCard && blank($item['forma_pagamento'] ?? null)) {
            $this->fail($label.'informe a forma de pagamento: '.implode(', ', PaymentMethods::forRegularAccounts()).'.');
        }

        $input = [
            'funding' => $isCard ? 'credit_card' : 'account',
            'account_id' => $account->id,
            'payment_method' => $item['forma_pagamento'] ?? null,
            'installments' => $installments,
            'amount' => $item['valor'],
            'date' => $item['data'] ?? now()->toDateString(),
            'description' => trim($item['descricao']),
        ];
        if (filled($item['mes_referencia'] ?? null)) {
            [$input['reference_year'], $input['reference_month']] = array_map('intval', explode('-', $item['mes_referencia']));
        }

        $ctx = $this->unwrap($this->creator->resolveContext($input, $this->coupleId), $label);

        $available = $categories->where('type', $type);
        $lines = [];
        $allocations = [];
        foreach ($item['categorias'] as $row) {
            if (! isset($row['valor']) && count($item['categorias']) > 1) {
                $this->fail($label.'ao dividir em mais de uma categoria, informe o valor de cada uma.');
            }
            $category = $this->match($available, $row['nome'], $label.'categoria');
            $amount = $row['valor'] ?? $item['valor'];
            $allocations[] = ['category_id' => $category->id, 'amount' => $amount];
            $lines[] = ['nome' => $category->name, 'valor' => round((float) $amount, 2)];
        }
        $pairs = $this->unwrap(
            $this->creator->parseCategoryAllocations($allocations, $ctx['amountCents'], $type, $this->coupleId),
            $label
        )['pairs'];

        if ($isCard) {
            $blocked = $this->creator->statementsFor($ctx)
                ->first(fn (CreditCardStatement $s) => $s->is_avulsa || $s->blocksEditingCardExpenses());
            if ($blocked !== null) {
                $this->fail($label.sprintf(
                    'a fatura de %04d-%02d deste cartão já foi paga, tem pagamento registrado ou é avulsa. Informe outro mes_referencia.',
                    $blocked->reference_year, $blocked->reference_month
                ));
            }
        }

        return ['type' => $type, 'ctx' => $ctx, 'pairs' => $pairs, 'categories' => $lines];
    }

    /** @return array{lancamentos: list<array<string, mixed>>, avisos: list<string>} */
    private function summary(array $entries): array
    {
        $rows = [];
        $warnings = [];
        $seen = [];
        $cards = [];

        foreach ($entries as $i => $entry) {
            $ctx = $entry['ctx'];
            $account = $ctx['account'];
            $count = $ctx['installments'];
            $firstCents = $count > 1 ? $ctx['baseCents'] : $ctx['amountCents'];

            $rows[] = [
                'tipo' => $entry['type'] === 'income' ? 'entrada' : 'saida',
                'descricao' => $ctx['baseDescription'],
                'valor' => $ctx['amountCents'] / 100,
                'data' => $ctx['startDateStr'],
                'conta' => $account->name,
                'forma_pagamento' => $ctx['isCredit'] ? 'Cartão de crédito' : $ctx['paymentMethod'],
                'mes_referencia' => $this->month($ctx['referenceBase']),
                'parcelas' => $count > 1
                    ? ['quantidade' => $count, 'valor' => $firstCents / 100, 'ultima' => ($ctx['baseCents'] + $ctx['remainderCents']) / 100]
                    : null,
                'categorias' => $entry['categories'],
            ];

            $signature = implode('|', [$entry['type'], $account->id, $ctx['startDateStr'], $firstCents]);
            $exists = Transaction::query()
                ->where('couple_id', $this->coupleId)
                ->where('account_id', $account->id)
                ->where('type', $entry['type'])
                ->whereDate('date', $ctx['startDateStr'])
                ->where('amount', number_format($firstCents / 100, 2, '.', ''))
                ->value('description');
            if ($exists !== null || isset($seen[$signature])) {
                $warnings[] = 'Lançamento '.($i + 1).': possível repetição. Há outro com a mesma conta, data e valor'
                    .($exists !== null ? ' ("'.$exists.'").' : ' neste pedido.');
            }
            $seen[$signature] = true;

            if ($ctx['isCredit']) {
                $cards[$account->id] ??= ['account' => $account, 'cents' => 0];
                $cards[$account->id]['cents'] += $ctx['amountCents'];
            }
        }

        foreach ($cards as ['account' => $account, 'cents' => $cents]) {
            if (! $account->tracksCreditCardLimit()) {
                continue;
            }
            $limit = (float) $account->credit_card_limit_total;
            $after = (float) Account::outstandingCreditCardUtilizationAmount($account) + $cents / 100;
            if (round($after - $limit, 2) > 0) {
                $warnings[] = sprintf('O cartão %s passa do limite em R$ %s.', $account->name, number_format($after - $limit, 2, ',', '.'));
            }
        }

        return ['lancamentos' => $rows, 'avisos' => $warnings];
    }

    /** Nome exato, sem diferenciar acentos nem maiúsculas; senão, a única opção que contém o texto. */
    private function match(Collection $options, string $name, string $label): Account|Category
    {
        $norm = fn (string $text) => Str::lower(Str::ascii(trim($text)));
        $wanted = $norm($name);
        $found = $options->filter(fn ($o) => $norm($o->name) === $wanted);
        if ($found->isEmpty() && $wanted !== '') {
            $found = $options->filter(fn ($o) => str_contains($norm($o->name), $wanted));
        }

        if ($found->count() !== 1) {
            $this->fail(sprintf('%s "%s" %s. Opções: %s.', $label, $name,
                $found->isEmpty() ? 'não encontrada' : 'corresponde a mais de uma opção',
                $options->pluck('name')->implode(', ') ?: 'nenhuma'));
        }

        return $found->first();
    }

    private function month(Carbon $date): string
    {
        return $date->format('Y-m');
    }

    private function key(string $code): string
    {
        return 'mcp-draft:'.$this->token->id.':'.hash('sha256', $code);
    }

    private function unwrap(array $result, string $label): array
    {
        if (isset($result['errors'])) {
            $this->fail($label.collect($result['errors'])->flatten()->implode(' '));
        }

        return $result;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['lancamentos' => $message]);
    }
}
