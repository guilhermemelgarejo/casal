<?php

namespace App\Mcp\Tools;

use App\Support\CoupleFinanceReader;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;

#[Name('projecao')]
#[Title('Projeção da reserva')]
#[Description('Projeta a reserva mês a mês a partir do próximo mês, com renda planejada, contas fixas, parcelas já lançadas, dívidas e um gasto variável informado. Antes de usar, confirme com o casal quais cofrinhos contam como reserva e quanto pretendem gastar por mês.')]
class Projecao extends CoupleTool
{
    protected function rules(): array
    {
        return [
            'reserva_inicial' => ['required', 'numeric'],
            'gasto_variavel' => ['required', 'numeric', 'min:0'],
            'meses' => ['nullable', 'integer', 'min:1', 'max:24'],
            'ajuda_mensal' => ['nullable', 'numeric'],
            'ajustes' => ['nullable', 'array', 'max:50'],
            'ajustes.*.mes' => ['required', ...array_slice(self::MONTH_RULE, 1)],
            'ajustes.*.valor' => ['required', 'numeric'],
            'ajustes.*.descricao' => ['nullable', 'string', 'max:200'],
        ];
    }

    protected function read(CoupleFinanceReader $reader, array $input): array
    {
        return $reader->projection(
            (float) $input['reserva_inicial'],
            (float) $input['gasto_variavel'],
            (int) ($input['meses'] ?? 12),
            (float) ($input['ajuda_mensal'] ?? 0),
            $input['ajustes'] ?? [],
        );
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'reserva_inicial' => $schema->number()->required()->description('Reserva de hoje: some os cofrinhos que o casal considera reserva.'),
            'gasto_variavel' => $schema->number()->required()->description('Gasto do dia a dia por mês, somando cartão à vista e Pix. Não inclua parcelas nem contas fixas recorrentes.'),
            'meses' => $schema->integer()->min(1)->max(24)->description('Quantos meses projetar. Padrão: 12.'),
            'ajuda_mensal' => $schema->number()->description('Dinheiro extra todo mês além da renda planejada. Padrão: 0.'),
            'ajustes' => $schema->array()->items($schema->object([
                'mes' => $schema->string()->required()->description('AAAA-MM'),
                'valor' => $schema->number()->required()->description('Positivo entra, negativo sai.'),
                'descricao' => $schema->string(),
            ]))->description('Diferenças pontuais, como aumento de salário, reajuste ou viagem. Para algo que se repete, informe um item por mês.'),
        ];
    }
}
