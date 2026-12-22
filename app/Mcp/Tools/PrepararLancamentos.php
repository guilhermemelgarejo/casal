<?php

namespace App\Mcp\Tools;

use App\Support\McpTransactionDrafts;
use App\Support\PaymentMethods;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;

#[Name('preparar_lancamentos')]
#[Title('Preparar lançamentos')]
#[Description('Confere de 1 a 20 lançamentos novos e devolve um resumo, avisos e um código. Não grava nada. Mostre o resumo ao usuário e peça o ok antes de confirmar.')]
class PrepararLancamentos extends WriteTool
{
    /** Cada chamada gera um código novo, mas nenhum dado do casal muda. */
    public function annotations(): array
    {
        return ['readOnlyHint' => true, 'idempotentHint' => false, 'openWorldHint' => false];
    }

    protected function rules(): array
    {
        return [
            'lancamentos' => ['required', 'array', 'list', 'min:1', 'max:20'],
            'lancamentos.*.tipo' => ['required', 'in:entrada,saida'],
            'lancamentos.*.descricao' => ['required', 'string', 'max:200'],
            'lancamentos.*.valor' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:9999999'],
            'lancamentos.*.conta' => ['required', 'string', 'max:100'],
            'lancamentos.*.forma_pagamento' => ['nullable', Rule::in(PaymentMethods::forRegularAccounts())],
            'lancamentos.*.categorias' => ['required', 'array', 'list', 'min:1', 'max:5'],
            'lancamentos.*.categorias.*.nome' => ['required', 'string', 'max:100'],
            'lancamentos.*.categorias.*.valor' => ['nullable', 'numeric', 'decimal:0,2', 'min:0.01'],
            'lancamentos.*.data' => ['nullable', 'date_format:Y-m-d'],
            'lancamentos.*.parcelas' => ['nullable', 'integer', 'min:1', 'max:12'],
            'lancamentos.*.mes_referencia' => self::MONTH_RULE,
        ];
    }

    protected function write(McpTransactionDrafts $drafts, array $input): array
    {
        return $drafts->prepare($input['lancamentos']);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'lancamentos' => $schema->array()->min(1)->max(20)->required()->items($schema->object([
                'tipo' => $schema->string()->enum(['entrada', 'saida'])->required(),
                'descricao' => $schema->string()->required(),
                'valor' => $schema->number()->required()->description('Valor total em reais, sempre positivo. Em compra parcelada, é o total, não a parcela.'),
                'conta' => $schema->string()->required()->description('Nome da conta ou do cartão de crédito.'),
                'forma_pagamento' => $schema->string()->enum(PaymentMethods::forRegularAccounts())->description('Obrigatória em conta. Não informe em cartão de crédito.'),
                'categorias' => $schema->array()->min(1)->max(5)->required()->items($schema->object([
                    'nome' => $schema->string()->required(),
                    'valor' => $schema->number()->description('Só ao dividir em mais de uma categoria. A soma deve dar o valor total.'),
                ])),
                'data' => $schema->string()->description('Data da compra ou do pagamento, AAAA-MM-DD. Padrão: hoje.'),
                'parcelas' => $schema->integer()->min(1)->max(12)->description('Só no cartão de crédito. Padrão: 1.'),
                'mes_referencia' => $schema->string()->description('AAAA-MM. No cartão, mês da fatura (da primeira parcela); padrão: o próximo mês a partir de hoje. Em conta, padrão: o mês da data.'),
            ])),
        ];
    }
}
