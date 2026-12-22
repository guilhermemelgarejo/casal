<?php

namespace App\Mcp\Tools;

use App\Support\CoupleFinanceReader;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;

#[Name('lancamentos')]
#[Title('Buscar lançamentos')]
#[Description('Busca lançamentos por mês de referência, data, categoria, conta, texto ou tipo, com o total do que foi encontrado. Os filtros se somam.')]
class Lancamentos extends CoupleTool
{
    protected function rules(): array
    {
        return [
            'mes' => self::MONTH_RULE,
            'data_inicial' => ['nullable', 'date_format:Y-m-d'],
            'data_final' => ['nullable', 'date_format:Y-m-d'],
            'categoria' => ['nullable', 'string', 'max:100'],
            'conta' => ['nullable', 'string', 'max:100'],
            'texto' => ['nullable', 'string', 'max:100'],
            'tipo' => ['nullable', 'in:entrada,saida'],
            'limite' => ['nullable', 'integer', 'min:1', 'max:200'],
            'pagina' => ['nullable', 'integer', 'min:1'],
        ];
    }

    protected function read(CoupleFinanceReader $reader, array $input): array
    {
        return $reader->transactions($input);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'mes' => $schema->string()->description(self::MONTH_HINT.' No cartão, é o mês da fatura, não o da compra.'),
            'data_inicial' => $schema->string()->description('Data da compra ou do pagamento a partir de AAAA-MM-DD.'),
            'data_final' => $schema->string()->description('Data da compra ou do pagamento até AAAA-MM-DD.'),
            'categoria' => $schema->string()->description('Parte do nome da categoria.'),
            'conta' => $schema->string()->description('Parte do nome da conta ou do cartão.'),
            'texto' => $schema->string()->description('Parte da descrição.'),
            'tipo' => $schema->string()->enum(['entrada', 'saida'])->description('Só entradas ou só saídas.'),
            'limite' => $schema->integer()->min(1)->max(200)->description('Lançamentos por página. Padrão: 50.'),
            'pagina' => $schema->integer()->min(1)->description('Página. Padrão: 1.'),
        ];
    }
}
