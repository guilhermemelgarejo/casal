<?php

namespace App\Mcp\Tools;

use App\Models\McpToken;
use App\Support\CoupleFinanceReader;
use App\Support\McpTransactionDrafts;

/**
 * Base das ferramentas de lançamento: só existem para token com permissão para lançar.
 */
abstract class WriteTool extends CoupleTool
{
    public function shouldRegister(): bool
    {
        return McpToken::current()?->canWrite() ?? false;
    }

    protected function read(CoupleFinanceReader $reader, array $input): array
    {
        abort_unless($this->shouldRegister(), 403);

        return $this->write(new McpTransactionDrafts(McpToken::current()), $input);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    abstract protected function write(McpTransactionDrafts $drafts, array $input): array;
}
