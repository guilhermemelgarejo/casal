<?php

namespace Tests\Feature;

use App\Mail\ContactMessageMail;
use App\Models\Couple;
use App\Models\User;
use Tests\Support\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ContactPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_pagina_de_contato_publica_pode_ser_renderizada(): void
    {
        $response = $this->get(route('contact.show'));

        $response->assertOk();
        $response->assertSee('Fale sobre o');
    }

    public function test_visitante_pode_enviar_mensagem_de_contato(): void
    {
        Mail::fake();

        $response = $this->post(route('contact.send'), [
            'name' => 'Visitante Teste',
            'email' => 'visitante@example.com',
            'subject' => 'Dúvida sobre o app',
            'message' => 'Gostaria de saber mais sobre o funcionamento do DuoZen.',
        ]);

        $response->assertRedirect(route('contact.show'));
        $response->assertSessionHas('success');

        Mail::assertSent(ContactMessageMail::class, function (ContactMessageMail $mail): bool {
            return $mail->hasTo('guilherme.melgarejo@gmail.com')
                && $mail->name === 'Visitante Teste'
                && $mail->email === 'visitante@example.com'
                && $mail->contactSubject === 'Dúvida sobre o app'
                && $mail->user === null
                && $mail->couple === null;
        });
    }

    public function test_mensagem_de_usuario_logado_inclui_dados_da_conta(): void
    {
        Mail::fake();

        $couple = Couple::factory()->create(['name' => 'Casa Teste']);
        $user = User::factory()->create([
            'name' => 'Usuário Teste',
            'email' => 'usuario@example.com',
            'couple_id' => $couple->id,
        ]);

        $response = $this->actingAs($user)->post(route('contact.send'), [
            'name' => 'Usuário Teste',
            'email' => 'usuario@example.com',
            'subject' => null,
            'message' => 'Mensagem enviada enquanto estou logado na minha conta.',
        ]);

        $response->assertRedirect(route('contact.show'));
        $response->assertSessionHas('success');

        Mail::assertSent(ContactMessageMail::class, function (ContactMessageMail $mail) use ($couple, $user): bool {
            return $mail->hasTo('guilherme.melgarejo@gmail.com')
                && $mail->user?->is($user)
                && $mail->couple?->is($couple);
        });
    }

    private function configurarTurnstile(): void
    {
        config(['services.turnstile.site_key' => 'site-key-teste', 'services.turnstile.secret_key' => 'secret-teste']);
    }

    private function dadosContato(array $extra = []): array
    {
        return [
            'name' => 'Visitante Teste',
            'email' => 'visitante@example.com',
            'subject' => 'Dúvida',
            'message' => 'Gostaria de saber mais sobre o funcionamento do DuoZen.',
        ] + $extra;
    }

    public function test_pagina_sem_chaves_nao_carrega_turnstile(): void
    {
        config(['services.turnstile.site_key' => null, 'services.turnstile.secret_key' => null]);

        $this->get(route('contact.show'))
            ->assertOk()
            ->assertDontSee('challenges.cloudflare.com', false);
    }

    public function test_pagina_com_chaves_exibe_turnstile(): void
    {
        $this->configurarTurnstile();

        $this->get(route('contact.show'))
            ->assertOk()
            ->assertSee('challenges.cloudflare.com/turnstile/v0/api.js', false)
            ->assertSee('data-sitekey="site-key-teste"', false);
    }

    public function test_envio_sem_token_do_turnstile_e_recusado(): void
    {
        Mail::fake();
        Http::fake();
        $this->configurarTurnstile();

        $this->from(route('contact.show'))->post(route('contact.send'), $this->dadosContato())
            ->assertRedirect(route('contact.show'))
            ->assertSessionHasErrors('cf-turnstile-response');

        Http::assertNothingSent();
        Mail::assertNothingSent();
    }

    public function test_envio_com_token_invalido_e_recusado(): void
    {
        Mail::fake();
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => false, 'error-codes' => ['invalid-input-response']])]);
        $this->configurarTurnstile();

        $this->from(route('contact.show'))->post(route('contact.send'), $this->dadosContato(['cf-turnstile-response' => 'token-ruim']))
            ->assertSessionHasErrors('cf-turnstile-response');

        Mail::assertNothingSent();
    }

    public function test_envio_com_token_valido_envia_mensagem(): void
    {
        Mail::fake();
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true])]);
        $this->configurarTurnstile();

        $this->post(route('contact.send'), $this->dadosContato(['cf-turnstile-response' => 'token-bom']))
            ->assertRedirect(route('contact.show'))
            ->assertSessionHas('success');

        Http::assertSent(fn ($request) => $request['secret'] === 'secret-teste' && $request['response'] === 'token-bom');
        Mail::assertSent(ContactMessageMail::class);
    }
}
