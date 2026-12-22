<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Token que um membro do casal gera para conectar um assistente de IA (MCP). Só consulta, a menos que
 * tenha sido criado com permissão para lançar.
 * O texto do token aparece uma única vez; no banco fica apenas o hash.
 */
class McpToken extends Model
{
    public const PREFIX = 'duozen_';

    public const MAX_PER_COUPLE = 10;

    protected $fillable = ['couple_id', 'user_id', 'name', 'token_hash', 'token_hint', 'can_write', 'last_used_at'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['can_write' => 'boolean', 'last_used_at' => 'datetime'];
    }

    public function couple(): BelongsTo
    {
        return $this->belongsTo(Couple::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** A tabela só existe depois de aplicar docs/sql/2026-12-22-conexoes-mcp.sql. */
    public static function supported(): bool
    {
        static $supported = null;

        return $supported ??= Schema::hasTable('mcp_tokens');
    }

    /** A coluna só existe depois de aplicar docs/sql/2026-12-22-conexoes-mcp-lancar.sql. */
    public static function writeSupported(): bool
    {
        static $supported = null;

        return $supported ??= self::supported() && Schema::hasColumn('mcp_tokens', 'can_write');
    }

    public function canWrite(): bool
    {
        return $this->can_write === true;
    }

    /** Token usado na chamada atual ao servidor MCP. */
    public static function current(): ?self
    {
        return request()->attributes->get(self::class);
    }

    /** @return array{0: self, 1: string} o registro e o token em texto, que não pode ser recuperado depois */
    public static function issue(User $user, string $name, bool $canWrite = false): array
    {
        $plain = self::PREFIX.Str::random(48);

        $token = self::create([
            'couple_id' => $user->couple_id,
            'user_id' => $user->id,
            'name' => $name,
            'token_hash' => hash('sha256', $plain),
            'token_hint' => substr($plain, -4),
        ] + (self::writeSupported() ? ['can_write' => $canWrite] : []));

        return [$token, $plain];
    }

    /** Token válido só enquanto quem o criou continua no mesmo casal. */
    public static function findValid(?string $plain): ?self
    {
        if (! is_string($plain) || ! str_starts_with($plain, self::PREFIX) || ! self::supported()) {
            return null;
        }

        $token = self::query()->with('user')->where('token_hash', hash('sha256', $plain))->first();

        if ($token?->user === null || (int) $token->user->couple_id !== (int) $token->couple_id) {
            return null;
        }

        return $token;
    }

    public static function revokeForMember(int $coupleId, int $userId): void
    {
        if (self::supported()) {
            self::query()->where('couple_id', $coupleId)->where('user_id', $userId)->delete();
        }
    }

    public function touchLastUsed(): void
    {
        // Um assistente faz várias chamadas seguidas; um registro por minuto basta.
        if ($this->last_used_at === null || $this->last_used_at->lt(now()->subMinute())) {
            $this->forceFill(['last_used_at' => now()])->saveQuietly();
        }
    }
}
