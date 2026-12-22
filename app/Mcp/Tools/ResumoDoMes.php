<?php

namespace App\Mcp\Tools;

use App\Support\CoupleFinanceReader;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;

#[Name('resumo_do_mes')]
#[Title('Resumo do mês')]
#[Description('Visão geral de um mês: entradas, saídas, renda planejada, saldo das contas, cofrinhos e dívidas. No mês atual, inclui quanto dá para gastar por dia. Bom ponto de partida para qualquer análise. Saldos de contas, cofrinhos e dívidas são sempre os de hoje.')]
class ResumoDoMes extends CoupleTool
{
    protected function rules(): array
    {
        return ['mes' => self::MONTH_RULE];
    }

    protected function read(CoupleFinanceReader $reader, array $input): array
    {
        return $reader->monthSummary(CoupleFinanceReader::month($input['mes'] ?? null));
    }

    public function schema(JsonSchema $schema): array
    {
        return ['mes' => $schema->string()->description(self::MONTH_HINT.' Sem valor, usa o mês atual.')];
    }
}
