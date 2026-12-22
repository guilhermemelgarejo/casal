<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Couple;
use App\Models\CreditCardStatement;
use App\Models\McpToken;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\Support\RefreshDatabase;
use Tests\TestCase;

class McpWriteTest extends TestCase
{
    use RefreshDatabase;

    private Couple $couple;

    private User $user;

    private Account $bank;

    private Account $card;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2026, 12, 22, 10, 0, 0, 'America/Sao_Paulo'));
        config(['duozen.billing_disabled' => true]);

        $this->couple = Couple::factory()->create();
        $this->user = User::factory()->create(['couple_id' => $this->couple->id]);
        $this->bank = Account::create(['couple_id' => $this->couple->id, 'name' => 'Banco', 'kind' => Account::KIND_REGULAR, 'color' => '#222222']);
        $this->card = Account::create(['couple_id' => $this->couple->id, 'name' => 'Visa', 'kind' => Account::KIND_CREDIT_CARD, 'color' => '#111111']);
        foreach (['Saúde' => 'expense', 'Mercado' => 'expense', 'Salário' => 'income'] as $name => $type) {
            Category::create(['couple_id' => $this->couple->id, 'name' => $name, 'type' => $type, 'color' => '#aaaaaa']);
        }
        Category::ensureSavingsCategoriesForCouple($this->couple->id);
        [, $this->token] = McpToken::issue($this->user, 'Teste', true);
    }

    private function rpc(string $method, array $params, ?string $token = null): TestResponse
    {
        return $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params],
            ['Authorization' => 'Bearer '.($token ?? $this->token)]);
    }

    private function callTool(string $name, array $arguments, ?string $token = null): TestResponse
    {
        return $this->rpc('tools/call', ['name' => $name, 'arguments' => (object) $arguments], $token);
    }

    private function item(array $extra = []): array
    {
        return $extra + ['tipo' => 'saida', 'descricao' => 'Farmácia', 'valor' => 18.9, 'conta' => 'banco',
            'forma_pagamento' => 'Pix', 'categorias' => [['nome' => 'saude']]];
    }

    private function cardItem(array $extra = []): array
    {
        return $this->item($extra + ['conta' => 'Visa', 'forma_pagamento' => null]);
    }

    private function prepare(array ...$items): array
    {
        $response = $this->callTool('preparar_lancamentos', ['lancamentos' => $items])->assertOk();
        $this->assertFalse($response->json('result.isError') ?? false, $response->getContent());

        return json_decode($response->json('result.content.0.text'), true, flags: JSON_THROW_ON_ERROR);
    }

    private function assertRefused(string $message, TestResponse $response): void
    {
        $response->assertJsonPath('result.isError', true);
        $this->assertStringContainsString($message, $response->json('result.content.0.text'));
        $this->assertSame(0, Transaction::count());
    }

    public function test_token_so_de_consulta_nao_ve_nem_usa_as_ferramentas_de_lancar(): void
    {
        [, $reader] = McpToken::issue($this->user, 'Só consulta');
        $names = fn (string $token) => collect($this->rpc('tools/list', [], $token)->json('result.tools'))->pluck('name');

        $this->assertNotContains('preparar_lancamentos', $names($reader));
        $this->assertNotContains('confirmar_lancamentos', $names($reader));
        $this->assertContains('confirmar_lancamentos', $names($this->token));

        $code = $this->prepare($this->item())['codigo'];
        $this->assertNotNull($this->callTool('preparar_lancamentos', ['lancamentos' => [$this->item()]], $reader)->json('error'));
        $this->assertNotNull($this->callTool('confirmar_lancamentos', ['codigo' => $code], $reader)->json('error'));
        $this->assertSame(0, Transaction::count());
    }

    public function test_preparar_nao_grava_e_confirmar_grava_uma_vez(): void
    {
        $draft = $this->prepare($this->item());
        $this->assertSame(0, Transaction::count());
        $this->assertSame(['Banco', 'Pix', '2026-12-22', '2026-12', []], [
            $draft['lancamentos'][0]['conta'], $draft['lancamentos'][0]['forma_pagamento'],
            $draft['lancamentos'][0]['data'], $draft['lancamentos'][0]['mes_referencia'], $draft['avisos'],
        ]);

        $this->callTool('confirmar_lancamentos', ['codigo' => $draft['codigo']])->assertOk()->assertSee('Gravado.');
        $this->callTool('confirmar_lancamentos', ['codigo' => $draft['codigo']])->assertOk()->assertSee('Nada foi repetido');

        $transaction = Transaction::sole();
        $this->assertSame(['18.90', 'Pix', $this->user->id, 12, 2026], [
            number_format((float) $transaction->amount, 2, '.', ''), $transaction->payment_method,
            (int) $transaction->user_id, (int) $transaction->reference_month, (int) $transaction->reference_year,
        ]);
        $this->assertSame('Saúde', $transaction->categorySplits()->sole()->category->name);
    }

    public function test_grava_igual_a_tela(): void
    {
        $code = $this->prepare($this->cardItem(['valor' => 100, 'parcelas' => 3,
            'categorias' => [['nome' => 'Saúde', 'valor' => 40], ['nome' => 'Mercado', 'valor' => 60]]]))['codigo'];
        $this->callTool('confirmar_lancamentos', ['codigo' => $code])->assertSee('Gravado.');
        $snapshot = fn () => Transaction::with('categorySplits')->orderBy('id')->get()->map(fn ($t) => [
            $t->description, (float) $t->amount, $t->type, $t->payment_method, $t->account_id, $t->date->toDateString(), $t->user_id,
            $t->reference_month, $t->reference_year, $t->installment_parent_id !== null,
            $t->categorySplits->map(fn ($s) => [$s->category_id, (float) $s->amount])->all(),
        ])->all();
        $fromMcp = $snapshot();
        $this->assertSame([33.33, 33.33, 33.34], array_column($fromMcp, 1));

        Transaction::query()->get()->each->delete();
        $ids = Category::pluck('id', 'name');
        $this->actingAs($this->user)->post(route('transactions.store'), [
            'funding' => 'credit_card', 'account_id' => $this->card->id, 'description' => 'Farmácia', 'amount' => '100', 'installments' => 3,
            'type' => 'expense', 'date' => '2026-12-22', 'reference_month' => 1, 'reference_year' => 2027,
            'category_allocations' => [['category_id' => $ids['Saúde'], 'amount' => '40'], ['category_id' => $ids['Mercado'], 'amount' => '60']],
        ])->assertSessionHasNoErrors();

        $this->assertEquals($snapshot(), $fromMcp);
    }

    public function test_avisa_repeticao_e_limite_e_nao_grava_se_algo_mudou(): void
    {
        $this->card->forceFill(['credit_card_limit_total' => 50])->save();
        $first = $this->prepare($this->cardItem());
        $second = $this->prepare($this->cardItem());
        $this->assertSame([], $first['avisos']);

        $this->callTool('confirmar_lancamentos', ['codigo' => $first['codigo']])->assertSee('Gravado.');
        $this->callTool('confirmar_lancamentos', ['codigo' => $second['codigo']])->assertJsonPath('result.isError', true)->assertSee('mudaram');
        $this->assertSame(1, Transaction::count());

        $warnings = implode(' ', $this->prepare($this->cardItem(['valor' => 18.9]), $this->cardItem(['valor' => 20, 'descricao' => 'Outra']))['avisos']);
        $this->assertStringContainsString('possível repetição', $warnings);
        $this->assertStringContainsString('passa do limite em R$ 7,80', $warnings);
    }

    public function test_dia_virar_entre_preparar_e_confirmar_nao_muda_o_lancamento(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 31, 23, 50, 0, 'America/Sao_Paulo'));
        $code = $this->prepare($this->cardItem())['codigo'];
        Carbon::setTestNow(Carbon::create(2027, 1, 1, 0, 5, 0, 'America/Sao_Paulo'));
        $this->callTool('confirmar_lancamentos', ['codigo' => $code])->assertSee('Gravado.');

        $transaction = Transaction::sole();
        $this->assertSame(['2026-12-31', 1, 2027], [$transaction->date->toDateString(), (int) $transaction->reference_month, (int) $transaction->reference_year]);
    }

    public function test_recusa_pedido_invalido_sem_gravar(): void
    {
        $try = fn (array $item) => $this->callTool('preparar_lancamentos', ['lancamentos' => [$item]]);

        $this->assertRefused('Opções: Banco, Visa', $try($this->item(['conta' => 'Nubank'])));
        $this->assertRefused('Opções: Mercado, Saúde.', $try($this->item(['categorias' => [['nome' => 'Investimentos']]])));
        $this->assertRefused('forma de pagamento', $try($this->item(['forma_pagamento' => null])));
        $this->assertRefused('parcelada', $try($this->item(['parcelas' => 2])));
        $this->assertRefused('Estorno', $try($this->cardItem(['tipo' => 'entrada'])));
        $this->assertRefused('soma', $try($this->item(['categorias' => [['nome' => 'Saúde', 'valor' => 1], ['nome' => 'Mercado', 'valor' => 2]]])));
        $try($this->item(['valor' => -5]))->assertJsonPath('result.isError', true);
        $this->assertRefused('inválido ou vencido', $this->callTool('confirmar_lancamentos', ['codigo' => 'errado']));

        CreditCardStatement::create(['couple_id' => $this->couple->id, 'account_id' => $this->card->id, 'reference_month' => 1,
            'reference_year' => 2027, 'spent_total' => 10, 'paid_at' => '2026-12-20']);
        $this->assertRefused('fatura de 2027-01', $try($this->cardItem()));
    }

    public function test_codigo_vence_e_nao_serve_para_outro_token_nem_outro_casal(): void
    {
        $code = $this->prepare($this->item())['codigo'];
        $other = Couple::factory()->create();
        $stranger = User::factory()->create(['couple_id' => $other->id]);
        [, $theirs] = McpToken::issue($stranger, 'Outro', true);

        $this->assertRefused('inválido', $this->callTool('confirmar_lancamentos', ['codigo' => $code], $theirs));
        $refused = $this->callTool('preparar_lancamentos', ['lancamentos' => [$this->item()]], $theirs);
        $this->assertRefused('não encontrada', $refused);
        $this->assertStringNotContainsString('Visa', $refused->getContent());

        $this->travel(31)->minutes();
        $this->assertRefused('vencido', $this->callTool('confirmar_lancamentos', ['codigo' => $code]));
    }

    public function test_lote_grava_tudo_ou_nada(): void
    {
        $code = $this->prepare($this->item(), $this->item(['descricao' => 'Falha', 'valor' => 5]))['codigo'];
        Transaction::creating(function (Transaction $t) {
            throw_if($t->description === 'Falha', new \RuntimeException('falhou'));
        });

        $this->callTool('confirmar_lancamentos', ['codigo' => $code]);
        $this->assertSame(0, Transaction::count());
    }

    public function test_tela_cria_so_consulta_por_padrao(): void
    {
        McpToken::query()->delete();
        $this->actingAs($this->user);
        $this->post(route('mcp-tokens.store'), ['name' => 'Padrão']);
        $this->assertFalse(McpToken::sole()->canWrite());

        $this->post(route('mcp-tokens.store'), ['name' => 'Lança', 'access' => 'write']);
        $this->assertTrue(McpToken::query()->where('name', 'Lança')->sole()->canWrite());
        $this->get(route('mcp-tokens.index'))->assertOk()->assertSee('Consulta e lança')->assertSee('Só consulta');

        $this->post(route('mcp-tokens.store'), ['name' => 'X', 'access' => 'admin'])->assertSessionHasErrors('access');
    }
}
