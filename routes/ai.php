<?php

use App\Http\Middleware\AuthenticateMcpToken;
use App\Mcp\Servers\DuoZenServer;
use Laravel\Mcp\Facades\Mcp;

// Servidor MCP. Só consulta, salvo token com permissão para lançar. Sem sessão nem cookies: cada chamada leva o token do casal.
Mcp::web('/mcp', DuoZenServer::class)
    ->middleware(['throttle:120,1', AuthenticateMcpToken::class])
    ->name('mcp.duozen');
