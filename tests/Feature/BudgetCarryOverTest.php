<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\Category;
use App\Models\Couple;
use App\Models\User;
use Carbon\Carbon;
use Tests\Support\RefreshDatabase;
use Tests\TestCase;

class BudgetCarryOverTest extends TestCase
{
    use RefreshDatabase;

    private function previousMonth(): Carbon
    {
        return Carbon::create((int) date('Y'), (int) date('m'), 1)->subMonthNoOverflow();
    }

    public function test_mes_sem_orcamento_usa_o_ultimo_mes_configurado(): void
    {
        $couple = Couple::factory()->create();
        $lazer = Category::create(['couple_id' => $couple->id, 'name' => 'Lazer', 'type' => 'expense']);
        $prev = $this->previousMonth();

        Budget::create(['couple_id' => $couple->id, 'category_id' => $lazer->id, 'amount' => 600, 'month' => $prev->month, 'year' => $prev->year]);

        $next = $prev->copy()->addMonthsNoOverflow(2);
        $effective = Budget::effectiveQuery($couple->id, $next->year, $next->month)->get();

        $this->assertCount(1, $effective);
        $this->assertSame(600.0, (float) $effective->first()->amount);
    }

    public function test_mes_antes_do_primeiro_orcamento_fica_sem_limite(): void
    {
        $couple = Couple::factory()->create();
        $lazer = Category::create(['couple_id' => $couple->id, 'name' => 'Lazer', 'type' => 'expense']);
        Budget::create(['couple_id' => $couple->id, 'category_id' => $lazer->id, 'amount' => 600, 'month' => 5, 'year' => 2026]);

        $this->assertCount(0, Budget::effectiveQuery($couple->id, 2026, 4)->get());
    }

    public function test_alterar_uma_categoria_mantem_as_outras_herdadas(): void
    {
        $couple = Couple::factory()->create();
        $user = User::factory()->create(['couple_id' => $couple->id]);
        $lazer = Category::create(['couple_id' => $couple->id, 'name' => 'Lazer', 'type' => 'expense']);
        $mercado = Category::create(['couple_id' => $couple->id, 'name' => 'Mercado', 'type' => 'expense']);
        $prev = $this->previousMonth();

        Budget::create(['couple_id' => $couple->id, 'category_id' => $lazer->id, 'amount' => 600, 'month' => $prev->month, 'year' => $prev->year]);
        Budget::create(['couple_id' => $couple->id, 'category_id' => $mercado->id, 'amount' => 2300, 'month' => $prev->month, 'year' => $prev->year]);

        $this->actingAs($user)
            ->post(route('budgets.store'), ['category_id' => $lazer->id, 'amount' => 450])
            ->assertSessionHasNoErrors();

        $current = Budget::where('couple_id', $couple->id)
            ->where('year', (int) date('Y'))
            ->where('month', (int) date('m'))
            ->pluck('amount', 'category_id');

        $this->assertSame(450.0, (float) $current[$lazer->id]);
        $this->assertSame(2300.0, (float) $current[$mercado->id]);
        $this->assertDatabaseHas('budgets', ['category_id' => $lazer->id, 'month' => $prev->month, 'year' => $prev->year, 'amount' => 600]);
    }

    public function test_zerar_uma_categoria_remove_so_ela_no_mes_atual(): void
    {
        $couple = Couple::factory()->create();
        $user = User::factory()->create(['couple_id' => $couple->id]);
        $lazer = Category::create(['couple_id' => $couple->id, 'name' => 'Lazer', 'type' => 'expense']);
        $mercado = Category::create(['couple_id' => $couple->id, 'name' => 'Mercado', 'type' => 'expense']);
        $prev = $this->previousMonth();

        Budget::create(['couple_id' => $couple->id, 'category_id' => $lazer->id, 'amount' => 600, 'month' => $prev->month, 'year' => $prev->year]);
        Budget::create(['couple_id' => $couple->id, 'category_id' => $mercado->id, 'amount' => 2300, 'month' => $prev->month, 'year' => $prev->year]);

        $this->actingAs($user)
            ->post(route('budgets.store'), ['category_id' => $lazer->id, 'amount' => 0])
            ->assertSessionHasNoErrors();

        $effective = Budget::effectiveQuery($couple->id, (int) date('Y'), (int) date('m'))->pluck('amount', 'category_id');

        $this->assertFalse($effective->has($lazer->id));
        $this->assertSame(2300.0, (float) $effective[$mercado->id]);
    }
}
