<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Valida o token do Cloudflare Turnstile no servidor. */
class Turnstile implements ValidationRule
{
    private const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public function __construct(private readonly ?string $ip = null) {}

    public static function enabled(): bool
    {
        return filled(config('services.turnstile.site_key')) && filled(config('services.turnstile.secret_key'));
    }

    /**
     * Regras e mensagens do campo do widget; vazias quando o captcha está desligado.
     *
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    public static function rules(?string $ip): array
    {
        if (! self::enabled()) {
            return [[], []];
        }

        return [
            ['cf-turnstile-response' => ['required', new self($ip)]],
            ['cf-turnstile-response.required' => 'Confirme que você não é um robô.'],
        ];
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || $value === '') {
            $fail('Confirme que você não é um robô.');

            return;
        }

        try {
            $response = Http::asForm()->timeout(8)->post(self::VERIFY_URL, array_filter([
                'secret' => config('services.turnstile.secret_key'),
                'response' => $value,
                'remoteip' => $this->ip,
            ]));

            if ($response->successful() && $response->json('success') === true) {
                return;
            }

            Log::info('Turnstile recusou o envio do contato.', ['errors' => $response->json('error-codes')]);
        } catch (Throwable $e) {
            Log::warning('Falha ao validar o Turnstile.', ['error' => $e->getMessage()]);
        }

        $fail('Não foi possível confirmar que você não é um robô. Tente novamente.');
    }
}
