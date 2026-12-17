@php
    $money = fn (float $v) => 'R$ '.number_format($v, 2, ',', '.');
    $firstName = trim(explode(' ', (string) $recipientName)[0] ?? '');
@endphp
<x-mail::message>
# Olá{{ $firstName !== '' ? ', '.$firstName : '' }}!

@if ($alerts->count() === 1)
Uma categoria do orçamento de vocês precisa de atenção:
@else
Estas categorias do orçamento de vocês precisam de atenção:
@endif

@foreach ($alerts as $alert)
**{{ $alert['category'] }}** · orçamento de {{ $alert['month_label'] }}
@if ($alert['remaining'] < 0)
- {{ number_format($alert['pct'], 0, ',', '.') }}% usado: {{ $money($alert['spent']) }} de {{ $money($alert['budget']) }}. **Passou {{ $money(abs($alert['remaining'])) }} do limite.**
@else
- {{ number_format($alert['pct'], 0, ',', '.') }}% usado: {{ $money($alert['spent']) }} de {{ $money($alert['budget']) }}. Restam **{{ $money($alert['remaining']) }}**.
@endif
@if ($alert['is_next_month'])
- Este é o mês da próxima fatura: inclui as compras no cartão feitas agora.
@endif

@endforeach
<x-mail::button :url="route('categories.index').'#orcamento'">
Ver orçamento
</x-mail::button>

Vocês recebem no máximo um aviso por faixa ({{ implode('% e ', \App\Support\BudgetAlerts::thresholds()) }}%) em cada categoria por mês, agrupado em um único e-mail.

{{ config('app.name') }}
</x-mail::message>
