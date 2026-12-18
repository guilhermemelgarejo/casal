<?php

namespace Tests\Feature;

use App\Console\Commands\SendBudgetAlerts;
use App\Mail\BudgetAlertMail;
use App\Models\Budget;
use App\Models\Category;
use App\Models\Couple;
use App\Models\Transaction;
use App\Models\TransactionCategorySplit;
use App\Models\User;
use App\Support\BudgetAlerts;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\Support\RefreshDatabase;
use Tests\TestCase;

class BudgetAlertsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2027, 1, 15, 10, 0, 0, 'America/Sao_Paulo'));
        config(['duozen.budget_alerts.enabled' => true, 'duozen.budget_alerts.thresholds' => [80, 100]]);
        Cache::forever(SendBudgetAlerts::INITIALIZED_KEY, '2027-01-01T00:00:00-03:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array{0: Couple, 1: User, 2: User, 3: Category} */
    private function scenario(): array
    {
        $couple = Couple::factory()->create();
        $verified = User::factory()->create(['couple_id' => $couple->id]);
        $unverified = User::factory()->unverified()->create(['couple_id' => $couple->id]);
        $lazer = Category::create(['couple_id' => $couple->id, 'name' => 'Lazer', 'type' => 'expense']);
        Budget::create(['couple_id' => $couple->id, 'category_id' => $lazer->id, 'amount' => 600, 'month' => 12, 'year' => 2026]);

        return [$couple, $verified, $unverified, $lazer];
    }

    private function spend(Couple $couple, User $user, Category $category, float $amount, int $month = 1, int $year = 2027): void
    {
        $tx = Transaction::create([
            'couple_id' => $couple->id,
            'user_id' => $user->id,
            'description' => 'Saída',
            'amount' => $amount,
            'type' => 'expense',
            'date' => '2027-01-10',
            'reference_month' => $month,
            'reference_year' => $year,
        ]);
        TransactionCategorySplit::create(['transaction_id' => $tx->id, 'category_id' => $category->id, 'amount' => $amount]);
    }

    public function test_avisa_uma_vez_ao_cruzar_80_por_cento_com_orcamento_herdado(): void
    {
        Mail::fake();
        [$couple, $verified, $unverified, $lazer] = $this->scenario();

        $this->spend($couple, $verified, $lazer, 300);
        $this->spend($couple, $verified, $lazer, 200);

        $this->artisan('budgets:send-alerts')->assertSuccessful();

        Mail::assertSent(BudgetAlertMail::class, 1);
        Mail::assertSent(BudgetAlertMail::class, fn (BudgetAlertMail $m) => $m->hasTo($verified->email)
            && $m->alerts->count() === 1
            && $m->alerts->first()['threshold'] === 80);
        Mail::assertNotSent(BudgetAlertMail::class, fn (BudgetAlertMail $m) => $m->hasTo($unverified->email));

        $this->spend($couple, $verified, $lazer, 10);
        $this->artisan('budgets:send-alerts')->assertSuccessful();
        Mail::assertSent(BudgetAlertMail::class, 1);
    }

    public function test_avisa_de_novo_so_ao_passar_do_limite(): void
    {
        Mail::fake();
        [$couple, $verified, , $lazer] = $this->scenario();

        $this->spend($couple, $verified, $lazer, 500);
        $this->artisan('budgets:send-alerts');

        $this->spend($couple, $verified, $lazer, 150);
        $this->artisan('budgets:send-alerts');

        Mail::assertSent(BudgetAlertMail::class, 2);
        Mail::assertSent(BudgetAlertMail::class, fn (BudgetAlertMail $m) => $m->alerts->first()['threshold'] === 100
            && $m->alerts->first()['remaining'] === -50.0);
    }

    public function test_varias_categorias_vao_num_unico_email_e_inclui_o_mes_da_proxima_fatura(): void
    {
        Mail::fake();
        [$couple, $verified, , $lazer] = $this->scenario();
        $eu = Category::create(['couple_id' => $couple->id, 'name' => 'Eu', 'type' => 'expense']);
        Budget::create(['couple_id' => $couple->id, 'category_id' => $eu->id, 'amount' => 500, 'month' => 1, 'year' => 2027]);
        Budget::create(['couple_id' => $couple->id, 'category_id' => $lazer->id, 'amount' => 600, 'month' => 1, 'year' => 2027]);

        $this->spend($couple, $verified, $lazer, 610);
        $this->spend($couple, $verified, $eu, 450, 2, 2027);

        $this->artisan('budgets:send-alerts')->assertSuccessful();

        Mail::assertSent(BudgetAlertMail::class, 1);
        Mail::assertSent(BudgetAlertMail::class, function (BudgetAlertMail $m) {
            $next = $m->alerts->firstWhere('category', 'Eu');

            return $m->alerts->count() === 2 && $next['month'] === 2 && $next['is_next_month'] === true;
        });
    }

    public function test_simulacao_nao_envia_nem_marca(): void
    {
        Mail::fake();
        [$couple, $verified, , $lazer] = $this->scenario();
        $this->spend($couple, $verified, $lazer, 500);

        $this->artisan('budgets:send-alerts', ['--dry-run' => true])->assertSuccessful();
        Mail::assertNothingSent();

        $this->artisan('budgets:send-alerts')->assertSuccessful();
        Mail::assertSent(BudgetAlertMail::class, 1);
    }

    public function test_email_mostra_valores_do_alerta(): void
    {
        [$couple, $verified, , $lazer] = $this->scenario();
        $this->spend($couple, $verified, $lazer, 492);

        $alerts = BudgetAlerts::pendingFor($couple, Carbon::now());
        $html = (new BudgetAlertMail($verified->name, $alerts))->render();

        $this->assertStringContainsString('Lazer', $html);
        $this->assertStringContainsString('R$ 492,00 de R$ 600,00', $html);
        $this->assertStringContainsString('R$ 108,00', $html);
    }

    public function test_aporte_em_cofrinho_acima_do_planejado_nao_gera_alerta(): void
    {
        Mail::fake();
        [$couple, $verified] = $this->scenario();
        $investimentos = Category::create([
            'couple_id' => $couple->id,
            'name' => Category::NAME_INVESTMENTS,
            'type' => 'expense',
            'system_key' => Category::SYSTEM_KEY_INVESTMENTS,
        ]);
        Budget::create(['couple_id' => $couple->id, 'category_id' => $investimentos->id, 'amount' => 300, 'month' => 12, 'year' => 2026]);
        $this->spend($couple, $verified, $investimentos, 5000);

        $this->artisan('budgets:send-alerts')->assertSuccessful();

        Mail::assertNothingSent();
    }

    public function test_baseline_marca_situacao_atual_sem_enviar(): void
    {
        Mail::fake();
        [$couple, $verified, , $lazer] = $this->scenario();
        $this->spend($couple, $verified, $lazer, 500);

        $this->artisan('budgets:send-alerts', ['--baseline' => true])->assertSuccessful();
        $this->artisan('budgets:send-alerts')->assertSuccessful();
        Mail::assertNothingSent();

        $this->spend($couple, $verified, $lazer, 150);
        $this->artisan('budgets:send-alerts')->assertSuccessful();
        Mail::assertSent(BudgetAlertMail::class, 1);
    }

    public function test_primeira_execucao_marca_situacao_atual_sem_enviar(): void
    {
        Mail::fake();
        Cache::forget(SendBudgetAlerts::INITIALIZED_KEY);
        [$couple, $verified, , $lazer] = $this->scenario();
        $this->spend($couple, $verified, $lazer, 650);

        $this->artisan('budgets:send-alerts')->assertSuccessful();
        Mail::assertNothingSent();
        $this->assertTrue(Cache::has(SendBudgetAlerts::INITIALIZED_KEY));

        $this->artisan('budgets:send-alerts')->assertSuccessful();
        Mail::assertNothingSent();
    }

    public function test_lista_de_emails_do_casal_substitui_os_membros(): void
    {
        Mail::fake();
        [$couple, $verified, $unverified, $lazer] = $this->scenario();
        $couple->update(['budget_alert_emails' => strtoupper($unverified->email).', extra@exemplo.com']);
        $this->spend($couple, $verified, $lazer, 500);

        $this->artisan('budgets:send-alerts')->assertSuccessful();

        Mail::assertSent(BudgetAlertMail::class, 2);
        Mail::assertSent(BudgetAlertMail::class, fn (BudgetAlertMail $m) => $m->hasTo(strtolower($unverified->email))
            && $m->recipientName === $unverified->name);
        Mail::assertSent(BudgetAlertMail::class, fn (BudgetAlertMail $m) => $m->hasTo('extra@exemplo.com')
            && $m->recipientName === null);
        Mail::assertNotSent(BudgetAlertMail::class, fn (BudgetAlertMail $m) => $m->hasTo($verified->email));
    }

    public function test_configuracao_do_casal_salva_e_valida_a_lista(): void
    {
        $couple = Couple::factory()->create();
        $user = User::factory()->create(['couple_id' => $couple->id]);
        $base = ['name' => $couple->name, 'monthly_income' => 0, 'spending_alert_threshold' => 80];

        $this->actingAs($user)
            ->from(route('couple.index'))
            ->put(route('couple.update'), $base + ['budget_alert_emails' => 'ela@exemplo.com; EU@exemplo.com,ela@exemplo.com'])
            ->assertSessionHasNoErrors();
        $this->assertSame('ela@exemplo.com, eu@exemplo.com', $couple->fresh()->budget_alert_emails);

        $this->actingAs($user)
            ->from(route('couple.index'))
            ->put(route('couple.update'), $base + ['budget_alert_emails' => 'ela@exemplo.com, nao-e-email'])
            ->assertSessionHasErrors('budget_alert_emails');
        $this->assertSame('ela@exemplo.com, eu@exemplo.com', $couple->fresh()->budget_alert_emails);

        $this->actingAs($user)
            ->from(route('couple.index'))
            ->put(route('couple.update'), $base + ['budget_alert_emails' => ''])
            ->assertSessionHasNoErrors();
        $this->assertNull($couple->fresh()->budget_alert_emails);
    }

    public function test_agendamento_roda_no_mesmo_processo_sem_proc_open(): void
    {
        // A Hostinger bloqueia proc_open: o agendamento não pode abrir subprocesso.
        Cache::forget(SendBudgetAlerts::INITIALIZED_KEY);
        Mail::fake();
        $this->scenario();

        $event = collect($this->app->make(Schedule::class)->events())
            ->first(fn ($e) => $e->description === 'budgets:send-alerts');

        $this->assertInstanceOf(CallbackEvent::class, $event);
        $this->assertNull($event->command);
        $this->assertTrue($event->withoutOverlapping);

        $event->run($this->app);

        $this->assertTrue(Cache::has(SendBudgetAlerts::INITIALIZED_KEY));
        Mail::assertNothingSent();
    }
}
