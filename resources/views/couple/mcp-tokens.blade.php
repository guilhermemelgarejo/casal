<x-app-layout>
    <x-slot name="header">
        <div>
            <h1 class="dz-page-title">Conexões de IA</h1>
            <div style="font-size: 0.85rem; color: var(--dz-text-secondary); margin-top: 0.15rem;">
                Deixe um assistente de IA consultar as finanças do casal e, se vocês permitirem, registrar lançamentos
            </div>
        </div>
    </x-slot>

    <x-slot name="actions">
        <a href="{{ route('couple.index') }}" class="dz-btn dz-btn-outline">Voltar ao casal</a>
    </x-slot>

    <div class="container-xxl py-3 py-sm-4 px-2 px-sm-3 px-lg-4 couple-page">
        @if (session('success'))
            <x-alert type="success" class="mb-3 mb-sm-4" :message="session('success')" />
        @endif

        @if ($newToken)
            @php
                $config = json_encode(['mcpServers' => ['duozen' => [
                    'type' => 'http',
                    'url' => $endpoint,
                    'headers' => ['Authorization' => 'Bearer '.$newToken],
                ]]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            @endphp
            <section class="dz-card p-3 p-sm-4 mb-3 mb-sm-4" aria-labelledby="mcp-new-title" style="border-color: var(--dz-success);">
                <h2 class="h6 fw-bold mb-1" id="mcp-new-title" style="color: var(--dz-text-title);">Conexão criada. Copie o token agora</h2>
                <p class="small text-secondary mb-3">Ele aparece só desta vez. Quem tiver o token consegue usar esta conexão, então não o compartilhe.</p>

                @foreach ([
                    ['mcp-endpoint', 'Endereço do servidor', $endpoint],
                    ['mcp-token', 'Token', $newToken],
                ] as [$id, $label, $value])
                    <label for="{{ $id }}" class="small fw-bold mb-1" style="color: var(--dz-text-title);">{{ $label }}</label>
                    <div class="d-flex gap-2 mb-3">
                        <input id="{{ $id }}" type="text" class="form-control rounded-3 font-monospace small" value="{{ $value }}" readonly>
                        <button type="button" class="dz-btn dz-btn-outline flex-shrink-0" data-mcp-copy="{{ $id }}" aria-label="Copiar: {{ $label }}">Copiar</button>
                    </div>
                @endforeach

                <label for="mcp-config" class="small fw-bold mb-1" style="color: var(--dz-text-title);">Configuração pronta (JSON)</label>
                <textarea id="mcp-config" class="form-control rounded-3 font-monospace small mb-2" rows="11" readonly>{{ $config }}</textarea>
                <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2">
                    <p class="small text-secondary mb-0">Muitos assistentes aceitam este formato. Se o seu pedir os campos separados, use o endereço e o token.</p>
                    <button type="button" class="dz-btn dz-btn-outline flex-shrink-0 justify-content-center" data-mcp-copy="mcp-config" aria-label="Copiar: Configuração pronta">Copiar</button>
                </div>
            </section>
        @endif

        <div class="row g-3 g-sm-4">
            <div class="col-12 col-lg-7 d-flex flex-column gap-3 gap-sm-4">
                <section class="dz-card p-3 p-sm-4" aria-labelledby="mcp-create-title">
                    <h2 class="h6 fw-bold mb-3" id="mcp-create-title" style="color: var(--dz-text-title);">Nova conexão</h2>
                    <form method="post" action="{{ route('mcp-tokens.store') }}">
                        @csrf
                        <x-input-label for="mcp_name" value="Nome da conexão" />
                        <div class="d-flex flex-column flex-sm-row gap-2 mt-1">
                            <x-text-input id="mcp_name" name="name" type="text" maxlength="60" class="rounded-3" value="{{ old('name') }}" placeholder="Ex.: Assistente do notebook" required autocomplete="off" />
                            <button type="submit" class="dz-btn dz-btn-primary flex-shrink-0 justify-content-center">Gerar token</button>
                        </div>
                        <x-input-error :messages="$errors->get('name')" class="mt-2" />
                        @if ($canGrantWrite)
                            <fieldset class="mt-3">
                                <legend class="small fw-bold mb-1" style="color: var(--dz-text-title);">O que o assistente pode fazer</legend>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="access" id="mcp-access-read" value="read" @checked(old('access', 'read') !== 'write')>
                                    <label class="form-check-label" for="mcp-access-read">Só consultar</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="access" id="mcp-access-write" value="write" @checked(old('access') === 'write') aria-describedby="mcp-access-help">
                                    <label class="form-check-label" for="mcp-access-write">Consultar e lançar</label>
                                </div>
                                <p class="form-text mb-2" id="mcp-access-help">Para lançar, ele prepara um resumo e deve pedir a sua confirmação. Os lançamentos saem no seu nome. Ele não edita nem exclui.</p>
                                <x-input-error :messages="$errors->get('access')" class="mt-2" />
                            </fieldset>
                        @endif
                        <p class="form-text mb-0">Crie uma conexão por aparelho ou assistente. Assim dá para desconectar um sem afetar os outros.</p>
                    </form>
                </section>

                <section class="dz-card p-3 p-sm-4" aria-labelledby="mcp-list-title">
                    <h2 class="h6 fw-bold mb-3" id="mcp-list-title" style="color: var(--dz-text-title);">Conexões ativas</h2>
                    @forelse ($tokens as $token)
                        <div class="d-flex align-items-center justify-content-between gap-3 py-3 {{ $loop->first ? 'pt-0' : 'border-top' }} {{ $loop->last ? 'pb-0' : '' }}">
                            <div class="min-w-0">
                                <div class="fw-bold text-break" style="color: var(--dz-text-title);">{{ $token->name }}</div>
                                @if ($canGrantWrite)
                                    <div class="small text-secondary">{{ $token->canWrite() ? 'Consulta e lança' : 'Só consulta' }}</div>
                                @endif
                                <div class="small text-secondary">
                                    Termina em <span class="font-monospace">{{ $token->token_hint }}</span>,
                                    criada por {{ $token->user?->firstGivenName() ?? 'ex-membro' }} em {{ $token->created_at->format('d/m/Y') }}
                                </div>
                                <div class="small text-secondary">
                                    {{ $token->last_used_at ? 'Último uso em '.$token->last_used_at->format('d/m/Y \à\s H:i') : 'Ainda não foi usada' }}
                                </div>
                            </div>
                            <form method="post" action="{{ route('mcp-tokens.destroy', $token->id) }}" class="m-0 flex-shrink-0" onsubmit="return confirm('Remover esta conexão? O assistente perde o acesso na hora.');">
                                @csrf
                                @method('delete')
                                <button type="submit" class="dz-btn dz-btn-danger" aria-label="Remover a conexão {{ $token->name }}">Remover</button>
                            </form>
                        </div>
                    @empty
                        <p class="small text-secondary mb-0">Nenhuma conexão ainda. Dê um nome acima e gere o primeiro token.</p>
                    @endforelse
                </section>
            </div>

            <div class="col-12 col-lg-5 d-flex flex-column gap-3 gap-sm-4">
                <section class="dz-card p-3 p-sm-4" aria-labelledby="mcp-access-title">
                    <h2 class="h6 fw-bold mb-2" id="mcp-access-title" style="color: var(--dz-text-title);">O que o assistente vê</h2>
                    <p class="small text-secondary">Lançamentos, saldos das contas, faturas, orçamentos, cofrinhos, dívidas e contas recorrentes do casal, com o primeiro nome de quem lançou.</p>
                    <p class="small text-secondary mb-0">Ele não vê e-mails, senhas nem dados de pagamento da assinatura, e nunca altera nem apaga lançamentos. Só registra novos se a conexão permitir. O que ele ler segue as regras de privacidade do fornecedor do assistente.</p>
                </section>

                <section class="dz-card p-3 p-sm-4" aria-labelledby="mcp-other-title">
                    <h2 class="h6 fw-bold mb-2" id="mcp-other-title" style="color: var(--dz-text-title);">Como conectar</h2>
                    <p class="small text-secondary mb-2">Funciona com qualquer assistente de IA que aceite servidor MCP por HTTP com cabeçalho de autorização. Nas configurações dele, adicione:</p>
                    <dl class="small mb-0">
                        <dt style="color: var(--dz-text-title);">Endereço</dt>
                        <dd class="font-monospace text-break">{{ $endpoint }}</dd>
                        <dt style="color: var(--dz-text-title);">Cabeçalho</dt>
                        <dd class="font-monospace text-break mb-2">Authorization: Bearer SEU_TOKEN</dd>
                    </dl>
                    <p class="small text-secondary mb-0">Assistentes que só conectam por login (OAuth) ainda não são compatíveis.</p>
                </section>
            </div>
        </div>
    </div>

    @if ($newToken)
        <script>
            document.querySelectorAll('[data-mcp-copy]').forEach(function (button) {
                button.addEventListener('click', async function () {
                    const input = document.getElementById(button.dataset.mcpCopy);
                    input.select();
                    try {
                        await navigator.clipboard.writeText(input.value);
                        button.textContent = 'Copiado';
                    } catch (e) {
                        button.textContent = 'Use Ctrl+C';
                    }
                    setTimeout(function () { button.textContent = 'Copiar'; }, 2500);
                });
            });
        </script>
    @endif
</x-app-layout>
