<?php

namespace App\Mcp\Tools;

use App\Support\CoupleFinanceReader;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;

#[Name('faturas')]
#[Title('Faturas dos cartões')]
#[Description('Total das faturas por mês e por cartão, separando parcelas de compras à vista, com situação e vencimento. Serve para ver quanto dos próximos meses já está comprometido.')]
class Faturas extends CoupleTool
{
    protected function rules(): array
    {
        return ['mes_inicial' => self::MONTH_RULE, 'meses' => ['nullable', 'integer', 'min:1', 'max:24']];
    }

    protected function read(CoupleFinanceReader $reader, array $input): array
    {
        return ['faturas' => $reader->invoices(
            CoupleFinanceReader::month($input['mes_inicial'] ?? null),
            (int) ($input['meses'] ?? 6)
        )];
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'mes_inicial' => $schema->string()->description(self::MONTH_HINT.' Sem valor, começa no mês atual.'),
            'meses' => $schema->integer()->min(1)->max(24)->description('Quantos meses mostrar. Padrão: 6.'),
        ];
    }
}
