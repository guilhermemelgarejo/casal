<?php

namespace App\Http\Middleware;

use App\Models\McpToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autentica o servidor MCP pelo token do casal, enviado em "Authorization: Bearer".
 */
class AuthenticateMcpToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = McpToken::findValid($request->bearerToken());

        if ($token === null) {
            return response()->json(['message' => 'Token inválido ou revogado. Gere outro em Casal > Conexões de IA.'], 401);
        }

        if (! $token->user->passesCoupleBillingGate()) {
            return response()->json(['message' => 'A assinatura do casal não está ativa.'], 403);
        }

        $token->touchLastUsed();
        Auth::setUser($token->user);
        $request->attributes->set(McpToken::class, $token);

        return $next($request);
    }
}
