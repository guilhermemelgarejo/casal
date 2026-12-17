<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

class BudgetAlertMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public ?string $recipientName, public Collection $alerts) {}

    public function envelope(): Envelope
    {
        if ($this->alerts->count() === 1) {
            $alert = $this->alerts->first();
            $subject = $alert['threshold'] >= 100
                ? "{$alert['category']} passou do orçamento de {$alert['month_label']}"
                : "{$alert['category']} chegou a {$alert['threshold']}% do orçamento de {$alert['month_label']}";
        } else {
            $subject = "{$this->alerts->count()} categorias perto ou acima do orçamento";
        }

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.budget-alert');
    }
}
