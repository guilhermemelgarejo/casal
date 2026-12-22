<?php

namespace App\Mcp\Tools;

use App\Models\User;
use App\Support\CoupleFinanceReader;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

/**
 * Base das ferramentas do MCP: valida a entrada, lê só os dados do casal do token e responde em JSON.
 */
abstract class CoupleTool extends Tool
{
    protected const MONTH_RULE = ['nullable', 'string', 'regex:/^20\d{2}-(0[1-9]|1[0-2])$/'];

    protected const MONTH_HINT = 'Mês de referência no formato AAAA-MM.';

    /** @return array<string, mixed> */
    protected function rules(): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    abstract protected function read(CoupleFinanceReader $reader, array $input): array;

    /** O pacote não lê atributos da classe base; aqui valem para todas as ferramentas. */
    public function annotations(): array
    {
        return ['readOnlyHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
    }

    public function handle(Request $request): Response
    {
        $user = $request->user();
        if (! $user instanceof User || $user->couple === null) {
            return Response::error('Este token não está ligado a um casal.');
        }

        $input = $request->validate($this->rules(), ['regex' => 'Use o formato AAAA-MM em :attribute.']);

        return Response::text(json_encode(
            $this->read(new CoupleFinanceReader($user->couple), $input),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
        ));
    }
}
