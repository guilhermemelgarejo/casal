<?php

namespace App\Console\Commands;

use App\Mail\BudgetAlertMail;
use App\Models\Couple;
use App\Support\BudgetAlerts;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendBudgetAlerts extends Command
{
    /** Marca a primeira execução: nela a situação atual vira linha de base, sem e-mails. */
    public const INITIALIZED_KEY = 'budget-alerts:initialized-at';

    protected $signature = 'budgets:send-alerts
        {--dry-run : Mostra os alertas sem enviar nem marcar como avisados}
        {--baseline : Marca a situação atual como já avisada, sem enviar}';

    protected $description = 'Envia um e-mail por destinatário com as categorias que cruzaram as faixas do orçamento';

    public function handle(): int
    {
        if (! config('duozen.budget_alerts.enabled', true)) {
            $this->info('Alertas de orçamento desativados.');

            return self::SUCCESS;
        }

        $now = Carbon::now();
        $dryRun = (bool) $this->option('dry-run');
        $firstRun = ! $dryRun && ! Cache::has(self::INITIALIZED_KEY);
        $baseline = (bool) $this->option('baseline') || $firstRun;
        $sent = 0;

        Couple::query()
            ->whereHas('budgets')
            ->with('users')
            ->orderBy('id')
            ->each(function (Couple $couple) use ($now, $dryRun, $baseline, &$sent) {
                $alerts = BudgetAlerts::pendingFor($couple, $now);
                if ($alerts->isEmpty()) {
                    return;
                }

                foreach ($alerts as $alert) {
                    $this->line(sprintf(
                        'Casal %d · %s (%s): %s%% (faixa %d%%)',
                        $couple->id, $alert['category'], $alert['month_label'], $alert['pct'], $alert['threshold']
                    ));
                }

                if ($dryRun) {
                    return;
                }

                if ($baseline) {
                    BudgetAlerts::markSent($alerts, $now);

                    return;
                }

                $recipients = $couple->budgetAlertRecipients();
                if ($recipients === []) {
                    // Sem destinatário: não marca, para avisar quando houver.
                    return;
                }

                foreach ($recipients as $email => $name) {
                    try {
                        Mail::to($email)->send(new BudgetAlertMail($name, $alerts));
                        $sent++;
                    } catch (\Throwable $e) {
                        Log::error('[Alertas de orçamento] Falha ao enviar e-mail.', [
                            'couple_id' => $couple->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }

                BudgetAlerts::markSent($alerts, $now);
            });

        if ($firstRun) {
            Cache::forever(self::INITIALIZED_KEY, $now->toIso8601String());
        }

        $this->info(match (true) {
            $dryRun => 'Simulação concluída.',
            $firstRun => 'Primeira execução: situação atual marcada como avisada, sem enviar e-mails.',
            $baseline => 'Situação atual marcada como avisada. Nenhum e-mail enviado.',
            default => "E-mails enviados: {$sent}.",
        });

        return self::SUCCESS;
    }
}
