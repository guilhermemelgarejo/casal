<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Budget;
use App\Models\Category;
use App\Models\Couple;
use App\Models\FinancialProject;
use App\Models\McpToken;
use App\Models\RecurringTransaction;
use App\Models\User;
use App\Services\CoupleMembershipService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\RefreshDatabase;
use Tests\TestCase;

class McpServerTest extends TestCase
{
    use RefreshDatabase;

    private Couple $couple;

    private User $user;

    private Account $bank;

    private Account $card;

    private Category $food;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2026, 12, 21, 10, 0, 0, 'America/Sao_Paulo'));
        config(['duozen.billing_disabled' => true]);

        [$this->couple, $this->user, $this->bank, $this->card, $this->food] = $this->makeCouple('Casa');
    }

    /** @return array{0: Couple, 1: User, 2: Account, 3: Account, 4: Category} */
    private function makeCouple(string $name): array
    {
        $couple = Couple::factory()->create(['name' => $name, 'monthly_income' => 5000]);
        $user = User::factory()->create(['couple_id' => $couple->id, 'name' => 'Ana Souza']);
        $bank = Account::create(['couple_id' => $couple->id, 'name' => 'Banco', 'kind' => Account::KIND_REGULAR, 'color' => '#222222']);
        $card = Account::create(['couple_id' => $couple->id, 'name' => 'Visa', 'kind' => Account::KIND_CREDIT_CARD, 'color' => '#111111']);
        $food = Category::create(['couple_id' => $couple->id, 'name' => 'Mercado', 'type' => 'expense', 'color' => '#aaaaaa']);

        return [$couple, $user, $bank, $card, $food];
    }

    private function add(string $description, float $amount, string $ref, array $extra = []): void
    {
        [$year, $month] = array_map('intval', explode('-', $ref));
        $this->createTransactionWithSplits($extra + [
            'couple_id' => $this->couple->id, 'user_id' => $this->user->id, 'account_id' => $this->bank->id,
            'description' => $description, 'amount' => $amount, 'type' => 'expense',
            'date' => '2026-12-20', 'reference_month' => $month, 'reference_year' => $year,
        ], [['category_id' => $this->food->id, 'amount' => $amount]]);
    }

    private function rpc(string $method, array $params, ?string $token): TestResponse
    {
        return $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params],
            $token ? ['Authorization' => 'Bearer '.$token] : []);
    }

    private function tool(string $name, array $arguments = []): array
    {
        [, $token] = McpToken::issue($this->user, 'Teste');
        $result = $this->rpc('tools/call', ['name' => $name, 'arguments' => (object) $arguments], $token)->assertOk()->json('result');
        $this->assertFalse($result['isError'] ?? false, json_encode($result));

        return json_decode($result['content'][0]['text'], true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_recusa_sem_token_token_errado_ou_revogado(): void
    {
        [$token, $plain] = McpToken::issue($this->user, 'Teste');

        $this->rpc('tools/list', [], null)->assertUnauthorized();
        $this->rpc('tools/list', [], 'duozen_errado')->assertUnauthorized();
        $this->rpc('tools/list', [], $plain)->assertOk();

        $token->delete();
        $this->rpc('tools/list', [], $plain)->assertUnauthorized();
    }

    public function test_token_para_de_valer_quando_quem_criou_sai_do_casal(): void
    {
        $partner = User::factory()->create(['couple_id' => $this->couple->id]);
        [, $mine] = McpToken::issue($this->user, 'Ana');
        [, $theirs] = McpToken::issue($partner, 'Par');

        app(CoupleMembershipService::class)->leave($partner);

        $this->rpc('tools/list', [], $theirs)->assertUnauthorized();
        $this->rpc('tools/list', [], $mine)->assertOk();
        $this->assertSame(1, McpToken::count());
    }

    public function test_exige_assinatura_ativa(): void
    {
        config(['duozen.billing_disabled' => false, 'cashier.secret' => 'sk_test', 'duozen.stripe_price_id' => 'price_test']);
        [, $plain] = McpToken::issue($this->user, 'Teste');

        $this->rpc('tools/list', [], $plain)->assertForbidden();
    }

    public function test_todas_as_ferramentas_sao_so_de_leitura(): void
    {
        [, $plain] = McpToken::issue($this->user, 'Teste');
        $tools = collect($this->rpc('tools/list', [], $plain)->assertOk()->json('result.tools'));

        $this->assertEqualsCanonicalizing(
            ['resumo_do_mes', 'orcamento', 'faturas', 'lancamentos', 'novidades', 'projecao'],
            $tools->pluck('name')->all()
        );
        $this->assertTrue($tools->every(fn (array $t) => $t['annotations']['readOnlyHint'] === true));
    }

    public function test_consultas_nao_escrevem_nos_dados_do_casal(): void
    {
        $this->add('Compra', 100, '2027-01', ['account_id' => $this->card->id]);
        [, $plain] = McpToken::issue($this->user, 'Teste');
        $this->rpc('tools/list', [], $plain)->assertOk();

        $writes = [];
        DB::listen(function ($query) use (&$writes) {
            if (! preg_match('/^\s*(select|pragma)/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });

        foreach (['resumo_do_mes' => [], 'orcamento' => [], 'faturas' => [], 'lancamentos' => [], 'novidades' => ['desde' => '2026-12-01'],
            'projecao' => ['reserva_inicial' => 1000, 'gasto_variavel' => 500]] as $name => $arguments) {
            $response = $this->rpc('tools/call', ['name' => $name, 'arguments' => (object) $arguments], $plain)->assertOk();
            $this->assertFalse($response->json('result.isError') ?? false, $name);
        }

        $this->assertSame([], $writes);
    }

    public function test_token_nunca_mostra_dados_de_outro_casal(): void
    {
        $mine = [$this->couple, $this->user, $this->bank, $this->card, $this->food];
        [$this->couple, $this->user, $this->bank, $this->card, $this->food] = $this->makeCouple('Outra casa');
        $this->add('Segredo do outro casal', 777, '2026-12');
        $this->add('Segredo no cartão', 888, '2027-01', ['account_id' => $this->card->id]);
        FinancialProject::create(['couple_id' => $this->couple->id, 'name' => 'Segredo guardado', 'asset_type' => 'fiat']);
        Budget::create(['couple_id' => $this->couple->id, 'category_id' => $this->food->id, 'amount' => 999, 'month' => 12, 'year' => 2026]);
        [$this->couple, $this->user, $this->bank, $this->card, $this->food] = $mine;

        $everything = json_encode([
            $this->tool('resumo_do_mes'), $this->tool('orcamento'), $this->tool('faturas'), $this->tool('lancamentos'),
            $this->tool('novidades', ['desde' => '2020-01-01']), $this->tool('projecao', ['reserva_inicial' => 0, 'gasto_variavel' => 0]),
        ], JSON_UNESCAPED_UNICODE);

        foreach (['Segredo', '777', '888', '999'] as $leak) {
            $this->assertStringNotContainsString($leak, $everything);
        }
    }

    public function test_resumo_bate_com_o_painel_e_ignora_cofrinho(): void
    {
        $reserve = FinancialProject::create(['couple_id' => $this->couple->id, 'name' => 'Reserva', 'asset_type' => 'fiat']);
        $this->add('Salário', 5000, '2026-12', ['type' => 'income']);
        $this->add('Aluguel', 1200, '2026-12');
        $this->add('Aporte', 800, '2026-12', ['financial_project_id' => $reserve->id]);

        $summary = $this->tool('resumo_do_mes');
        $this->assertSame([5000.0, 1200.0, 3800.0], [$summary['entradas'], $summary['saidas'], $summary['resultado']]);
        $this->assertSame(800.0, $summary['cofrinhos'][0]['saldo']);
        $this->assertSame(11, $summary['livre_para_gastar']['dias_restantes']);

        $this->actingAs($this->user)->get(route('dashboard', ['period' => '2026-12']))
            ->assertViewHas('totalIncome', $summary['entradas'])->assertViewHas('totalExpense', $summary['saidas']);
    }

    public function test_faturas_separam_parcelas_e_orcamento_vale_no_mes_seguinte(): void
    {
        $this->add('Geladeira (Parcela 1/2)', 300, '2027-01', ['account_id' => $this->card->id]);
        $this->add('Feira', 120, '2027-01', ['account_id' => $this->card->id]);
        Budget::create(['couple_id' => $this->couple->id, 'category_id' => $this->food->id, 'amount' => 500, 'month' => 12, 'year' => 2026]);

        $invoice = $this->tool('faturas', ['mes_inicial' => '2027-01', 'meses' => 1])['faturas'][0];
        $this->assertSame([420.0, 300.0, 120.0], [$invoice['total'], $invoice['parcelas'], $invoice['a_vista']]);

        $january = $this->tool('orcamento')['meses'][1];
        $this->assertSame('2027-01', $january['mes']);
        $this->assertSame([500.0, 420.0, 84.0], [$january['categorias'][0]['orcamento'], $january['categorias'][0]['gasto'], $january['categorias'][0]['usado_pct']]);
    }

    public function test_lancamentos_filtra_e_valida(): void
    {
        $this->add('Padaria', 10, '2026-12');
        $this->add('Farmácia', 25, '2026-12');

        $found = $this->tool('lancamentos', ['texto' => 'padaria', 'mes' => '2026-12']);
        $this->assertSame([1, 10.0, 'Padaria', 'Ana'], [$found['encontrados'], $found['total_saidas'], $found['lancamentos'][0]['descricao'], $found['lancamentos'][0]['lancado_por']]);

        [, $plain] = McpToken::issue($this->user, 'Teste');
        $this->rpc('tools/call', ['name' => 'lancamentos', 'arguments' => ['mes' => '12/2026']], $plain)
            ->assertJsonPath('result.isError', true);
    }

    public function test_projecao_calcula_mes_a_mes(): void
    {
        RecurringTransaction::create([
            'couple_id' => $this->couple->id, 'description' => 'Aluguel', 'amount' => 2000, 'type' => 'expense',
            'funding' => RecurringTransaction::FUNDING_ACCOUNT, 'account_id' => $this->bank->id, 'is_active' => true,
        ]);
        $this->add('Geladeira (Parcela 1/2)', 300, '2027-01', ['account_id' => $this->card->id]);
        $this->add('Compras já feitas', 3500, '2027-01', ['account_id' => $this->card->id]);

        $result = $this->tool('projecao', [
            'reserva_inicial' => 1000, 'gasto_variavel' => 3000, 'ajuda_mensal' => 100, 'meses' => 2,
            'ajustes' => [['mes' => '2027-02', 'valor' => 500, 'descricao' => 'Aumento']],
        ]);

        // Janeiro: 5000 + 100 - 2000 - 300 - 3500 (à vista já passou dos 3000). Fevereiro: 5000 + 100 + 500 - 2000 - 3000.
        $this->assertSame([-700.0, 600.0], array_column($result['meses'], 'resultado'));
        $this->assertSame([300.0, 900.0], array_column($result['meses'], 'reserva_no_fim'));
        $this->assertSame(['mes' => '2027-01', 'valor' => 300.0], $result['menor_reserva']);
    }

    public function test_tela_gera_token_uma_vez_e_permite_remover(): void
    {
        $response = $this->actingAs($this->user)->followingRedirects()->post(route('mcp-tokens.store'), ['name' => 'Notebook']);
        $response->assertOk()->assertSee('Notebook')->assertSee('mcpServers')->assertDontSee('claude', false);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        preg_match('/duozen_[A-Za-z0-9]{48}/', $response->getContent(), $match);

        $token = McpToken::sole();
        $this->assertSame(hash('sha256', $match[0]), $token->token_hash);
        $this->get(route('mcp-tokens.index'))->assertDontSee($match[0]);
        $this->get(route('couple.index'))->assertSee(route('mcp-tokens.index'));

        [, $stranger] = $this->makeCouple('Outra casa');
        $this->actingAs($stranger)->delete(route('mcp-tokens.destroy', $token->id))->assertNotFound();

        $partner = User::factory()->create(['couple_id' => $this->couple->id]);
        $this->actingAs($partner)->delete(route('mcp-tokens.destroy', $token->id))->assertRedirect();
        $this->assertSame(0, McpToken::count());
    }
}
