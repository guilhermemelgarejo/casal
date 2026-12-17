<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class Couple extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'invite_code', 'monthly_income', 'spending_alert_threshold', 'budget_alert_emails'];

    public function billingOwner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'billing_owner_user_id');
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function categories()
    {
        return $this->hasMany(Category::class);
    }

    public function transactions()
    {
        return $this->hasMany(Transaction::class);
    }

    public function budgets()
    {
        return $this->hasMany(Budget::class);
    }

    public function accounts()
    {
        return $this->hasMany(Account::class);
    }

    public function recurringTransactions()
    {
        return $this->hasMany(RecurringTransaction::class);
    }

    public function creditCardStatements()
    {
        return $this->hasMany(CreditCardStatement::class);
    }

    public function plannedIncomeVersions()
    {
        return $this->hasMany(CouplePlannedIncome::class);
    }

    public function financialProjects()
    {
        return $this->hasMany(FinancialProject::class);
    }

    public function debts()
    {
        return $this->hasMany(Debt::class);
    }

    public function debtInstallments()
    {
        return $this->hasMany(DebtInstallment::class);
    }

    public function resolvePlannedMonthlyIncomeForMonth(int $year, int $month): float
    {
        $v = CouplePlannedIncome::amountVigenteForMonth((int) $this->id, $year, $month);
        if ($v !== null) {
            return $v;
        }

        return (float) ($this->monthly_income ?? 0);
    }

    /** Coluna opcional: só existe depois de aplicar o SQL de alertas de orçamento. */
    public static function supportsBudgetAlertEmails(): bool
    {
        static $supported = null;

        return $supported ??= Schema::hasColumn('couples', 'budget_alert_emails');
    }

    /**
     * Normaliza uma lista de e-mails separada por vírgula, ponto e vírgula ou quebra de linha.
     *
     * @return list<string>
     */
    public static function parseEmailList(?string $raw): array
    {
        $parts = preg_split('/[\s,;]+/', (string) $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_map(fn (string $e) => mb_strtolower(trim($e)), $parts)));
    }

    /**
     * Quem recebe os alertas de orçamento: a lista configurada no casal ou, sem lista,
     * os membros com e-mail confirmado. Chave = e-mail; valor = nome, quando é membro.
     *
     * @return array<string, string|null>
     */
    public function budgetAlertRecipients(): array
    {
        $members = $this->users->mapWithKeys(fn ($u) => [mb_strtolower((string) $u->email) => $u->name]);

        $configured = self::supportsBudgetAlertEmails()
            ? array_filter(self::parseEmailList($this->budget_alert_emails), fn (string $e) => filter_var($e, FILTER_VALIDATE_EMAIL))
            : [];

        if ($configured !== []) {
            $recipients = [];
            foreach ($configured as $email) {
                $recipients[$email] = $members[$email] ?? null;
            }

            return $recipients;
        }

        return $this->users
            ->filter(fn ($u) => $u->email && $u->email_verified_at)
            ->mapWithKeys(fn ($u) => [mb_strtolower((string) $u->email) => $u->name])
            ->all();
    }
}
