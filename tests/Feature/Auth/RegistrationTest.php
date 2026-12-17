<?php

namespace Tests\Feature\Auth;

use Illuminate\Support\Facades\Http;
use Tests\Support\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_can_register(): void
    {
        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    private function configurarTurnstile(): void
    {
        config(['services.turnstile.site_key' => 'site-key-teste', 'services.turnstile.secret_key' => 'secret-teste']);
    }

    private function dadosCadastro(array $extra = []): array
    {
        return [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ] + $extra;
    }

    public function test_tela_de_cadastro_exibe_turnstile_quando_configurado(): void
    {
        $this->configurarTurnstile();

        $this->get('/register')
            ->assertOk()
            ->assertSee('data-sitekey="site-key-teste"', false)
            ->assertSee('challenges.cloudflare.com/turnstile/v0/api.js', false);
    }

    public function test_cadastro_sem_token_do_turnstile_e_recusado(): void
    {
        Http::fake();
        $this->configurarTurnstile();

        $this->from('/register')->post('/register', $this->dadosCadastro())
            ->assertRedirect('/register')
            ->assertSessionHasErrors('cf-turnstile-response');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
        Http::assertNothingSent();
    }

    public function test_cadastro_com_token_invalido_e_recusado(): void
    {
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => false])]);
        $this->configurarTurnstile();

        $this->from('/register')->post('/register', $this->dadosCadastro(['cf-turnstile-response' => 'token-ruim']))
            ->assertSessionHasErrors('cf-turnstile-response');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
    }

    public function test_cadastro_com_token_valido_cria_conta(): void
    {
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true])]);
        $this->configurarTurnstile();

        $this->post('/register', $this->dadosCadastro(['cf-turnstile-response' => 'token-bom']))
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticated();
        Http::assertSent(fn ($request) => $request['response'] === 'token-bom');
    }
}
