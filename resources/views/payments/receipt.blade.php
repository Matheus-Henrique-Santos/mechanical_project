<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Recibo {{ $payment->receiptNumber() }}</title>
    <style>
        @page { margin: 26px 30px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #1f2430; }
        h1 { font-size: 16px; margin: 0; color: #1d3dd8; }
        .muted { color: #6b7385; }
        .header { border-bottom: 2px solid #254feb; padding-bottom: 8px; margin-bottom: 14px; }
        .label { font-size: 8px; text-transform: uppercase; letter-spacing: .06em; color: #6b7385; }
        .right { text-align: right; }
        .amount { margin: 16px 0; padding: 12px; background: #eff5ff; border-radius: 8px; text-align: center; }
        .amount strong { font-size: 20px; color: #1d3dd8; }
        table.details { width: 100%; border-collapse: collapse; }
        table.details td { padding: 4px 0; border-bottom: 1px solid #dde1e8; }
        .signature { margin-top: 36px; border-top: 1px solid #6b7385; width: 60%; padding-top: 4px; text-align: center; }
        .footer { margin-top: 18px; font-size: 8.5px; color: #6b7385; }
    </style>
</head>
<body>
    <div class="header">
        <table width="100%">
            <tr>
                <td>
                    <h1>{{ $payment->workshop->name }}</h1>
                    <div class="muted">
                        @if ($payment->workshop->formattedCnpj()) CNPJ {{ $payment->workshop->formattedCnpj() }} @endif
                        @if ($payment->workshop->formattedPhone()) · {{ $payment->workshop->formattedPhone() }} @endif
                    </div>
                </td>
                <td class="right">
                    <div class="label">Recibo</div>
                    <div style="font-size: 14px; font-weight: bold;">{{ $payment->receiptNumber() }}</div>
                    <div class="muted">{{ $payment->received_at->format('d/m/Y H:i') }}</div>
                </td>
            </tr>
        </table>
    </div>

    <p>
        Recebemos de <strong>{{ $order->customer->name }}</strong>@if ($order->customer->formattedDocument()), {{ $order->customer->type->documentLabel() }} {{ $order->customer->formattedDocument() }}@endif,
        o valor abaixo referente à ordem de serviço <strong>{{ $order->formattedNumber() }}</strong>
        do veículo <strong>{{ $order->vehicle->licensePlate()->formatted() }}</strong> ({{ $order->vehicle->brand }} {{ $order->vehicle->model }}).
    </p>

    <div class="amount">
        <div class="label">Valor recebido</div>
        <strong>{{ $payment->amount->format() }}</strong>
        <div class="muted">({{ $payment->amount->inWords() }})</div>
        <div class="muted">{{ $payment->description() }}</div>
    </div>

    <table class="details">
        <tr><td class="muted">Total da ordem de serviço</td><td class="right">{{ $order->totals()->total()->format() }}</td></tr>
        <tr><td class="muted">Saldo a receber após os pagamentos até hoje</td><td class="right">{{ $balance->cents > 0 ? $balance->format() : 'Quitada' }}</td></tr>
        @if ($payment->isFullyRefunded())
            <tr><td class="muted">Situação</td><td class="right">Estornado em {{ $payment->refunds->last()->received_at->format('d/m/Y') }}</td></tr>
        @elseif ($payment->isPartiallyRefunded())
            <tr><td class="muted">Situação</td><td class="right">Estorno parcial de {{ $payment->refunded()->format() }}</td></tr>
        @endif
    </table>

    <div class="signature">
        {{ $payment->receiver?->name ?? $payment->workshop->name }}
    </div>

    <p class="footer">Documento sem valor fiscal. Emitido por {{ $payment->workshop->name }}.</p>
</body>
</html>
