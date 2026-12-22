<?php

namespace App\Mcp\Tools;

use App\Support\CoupleFinanceReader;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;

#[Name('orcamento')]
#[Title('Orçamento por categoria')]
#[Description('Gasto e orçamento de cada categoria. Sem mês, devolve o mês atual e o próximo, porque as compras no cartão feitas agora costumam contar no próximo.')]
class Orcamento extends CoupleTool
{
    protected function rules(): array
    {
        return ['mes' => self::MONTH_RULE];
    }

    protected function read(CoupleFinanceReader $reader, array $input): array
    {
        $month = CoupleFinanceReader::month($input['mes'] ?? null);
        $months = isset($input['mes']) ? [$month] : [$month, $month->copy()->addMonth()];

        return ['meses' => array_map($reader->budget(...), $months)];
    }

    public function schema(JsonSchema $schema): array
    {
        return ['mes' => $schema->string()->description(self::MONTH_HINT)];
    }
}
