<?php

namespace App\Mcp\Tools;

use App\Support\McpTransactionDrafts;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;

#[Name('confirmar_lancamentos')]
#[Title('Gravar lançamentos')]
#[Description('Grava os lançamentos já preparados. Use só depois que o usuário viu o resumo e deu ok. Repetir o mesmo código não grava de novo.')]
class ConfirmarLancamentos extends WriteTool
{
    public function annotations(): array
    {
        return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
    }

    protected function rules(): array
    {
        return ['codigo' => ['required', 'string', 'max:40']];
    }

    protected function write(McpTransactionDrafts $drafts, array $input): array
    {
        return $drafts->confirm($input['codigo']);
    }

    public function schema(JsonSchema $schema): array
    {
        return ['codigo' => $schema->string()->required()->description('Código devolvido por preparar_lancamentos.')];
    }
}
