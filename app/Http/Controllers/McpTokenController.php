<?php

namespace App\Http\Controllers;

use App\Models\McpToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class McpTokenController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless(McpToken::supported(), 404);

        // A página pode exibir um token recém-criado: não deve ficar no cache do navegador.
        return response()->view('couple.mcp-tokens', [
            'tokens' => McpToken::query()->with('user')
                ->where('couple_id', $request->user()->couple_id)
                ->latest('id')->get(),
            'newToken' => $request->session()->get('mcp_token'),
            'canGrantWrite' => McpToken::writeSupported(),
            'endpoint' => url('/mcp'),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(McpToken::supported(), 404);

        $validated = $request->validate(
            ['name' => ['required', 'string', 'max:60'], 'access' => ['nullable', 'in:read,write']],
            ['name.required' => 'Dê um nome para reconhecer esta conexão.', 'name.max' => 'Use no máximo 60 caracteres no nome.']
        );

        $user = $request->user();
        if (McpToken::query()->where('couple_id', $user->couple_id)->count() >= McpToken::MAX_PER_COUPLE) {
            return back()->withInput()->withErrors([
                'name' => 'O casal já tem '.McpToken::MAX_PER_COUPLE.' conexões. Remova uma para criar outra.',
            ]);
        }

        [, $plain] = McpToken::issue($user, $validated['name'], ($validated['access'] ?? 'read') === 'write');

        return redirect()->route('mcp-tokens.index')->with('mcp_token', $plain);
    }

    public function destroy(Request $request, int $mcpToken): RedirectResponse
    {
        abort_unless(McpToken::supported(), 404);

        // Qualquer membro pode desconectar: os dados são dos dois.
        McpToken::query()
            ->where('couple_id', $request->user()->couple_id)
            ->findOrFail($mcpToken)
            ->delete();

        return redirect()->route('mcp-tokens.index')->with('success', 'Conexão removida. O assistente não acessa mais os dados.');
    }
}
