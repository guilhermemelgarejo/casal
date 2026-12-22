<?php

namespace App\Mcp\Tools;

use App\Support\CoupleFinanceReader;
use Carbon\Carbon;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;

#[Name('novidades')]
#[Title('O que mudou')]
#[Description('Lançamentos criados ou alterados desde uma data. Serve para retomar uma análise anterior e ver só o que mudou.')]
class Novidades extends CoupleTool
{
    protected function rules(): array
    {
        return ['desde' => ['required', 'date'], 'limite' => ['nullable', 'integer', 'min:1', 'max:200']];
    }

    protected function read(CoupleFinanceReader $reader, array $input): array
    {
        return $reader->changesSince(Carbon::parse($input['desde']), (int) ($input['limite'] ?? 100));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'desde' => $schema->string()->required()->description('AAAA-MM-DD ou AAAA-MM-DD HH:MM, no horário de Brasília.'),
            'limite' => $schema->integer()->min(1)->max(200)->description('Máximo de lançamentos. Padrão: 100.'),
        ];
    }
}
