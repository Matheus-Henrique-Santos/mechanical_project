<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Orçamento {{ $quote->formattedNumber() }}</title>
    <style>
        @page { margin: 28px 34px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10.5px; color: #1f2430; }
        h1 { font-size: 18px; margin: 0; color: #1d3dd8; }
        .muted { color: #6b7385; }
        .header { border-bottom: 2px solid #254feb; padding-bottom: 10px; margin-bottom: 14px; }
        .grid td { vertical-align: top; padding: 0 12px 0 0; }
        .label { font-size: 8.5px; text-transform: uppercase; letter-spacing: .06em; color: #6b7385; }
        table.items { width: 100%; border-collapse: collapse; margin-top: 16px; }
        table.items th { background: #eef0f4; text-align: left; font-size: 9px; text-transform: uppercase; padding: 6px; }
        table.items td { border-bottom: 1px solid #dde1e8; padding: 6px; }
        .right { text-align: right; }
        table.totals { margin-top: 12px; margin-left: auto; border-collapse: collapse; }
        table.totals td { padding: 3px 6px; }
        table.totals tr.total td { font-size: 13px; font-weight: bold; border-top: 2px solid #254feb; padding-top: 6px; }
        .notes { margin-top: 18px; padding: 8px 10px; background: #f7f8fa; border-radius: 6px; }
        .footer { margin-top: 26px; font-size: 9px; color: #6b7385; }
        tr.declined td { color: #9aa1b1; text-decoration: line-through; }
        tr.declined td.answer { text-decoration: none; }
        .yes { color: #166534; font-weight: bold; }
        .no { color: #9f1239; font-weight: bold; }
        .answer-box { margin-top: 18px; padding: 10px 12px; border: 1px solid #bfd4fe; background: #eff5ff; border-radius: 6px; }
    </style>
</head>
<body>
    <div class="header">
        <table width="100%">
            <tr>
                <td>
                    <h1>{{ $quote->workshop->name }}</h1>
                    <div class="muted">
                        @if ($quote->workshop->formattedCnpj()) CNPJ {{ $quote->workshop->formattedCnpj() }} @endif
                        @if ($quote->workshop->phone) · {{ $quote->workshop->phone }} @endif
                    </div>
                </td>
                <td class="right">
                    <div class="label">Orçamento</div>
                    <div style="font-size: 16px; font-weight: bold;">Nº {{ $quote->formattedNumber() }}</div>
                    <div class="muted">Emitido em {{ $quote->created_at->format('d/m/Y') }} · válido {{ $quote->isDraft() ? 'por' : 'até' }} {{ $quote->validityLabel() }}</div>
                </td>
            </tr>
        </table>
    </div>

    <table class="grid">
        <tr>
            <td>
                <div class="label">Cliente</div>
                <strong>{{ $quote->customer->name }}</strong><br>
                @if ($quote->customer->formattedDocument()) {{ $quote->customer->type->documentLabel() }} {{ $quote->customer->formattedDocument() }}<br> @endif
                @if ($quote->customer->formattedPhone()) {{ $quote->customer->formattedPhone() }} @endif
            </td>
            <td>
                <div class="label">Veículo</div>
                <strong>{{ $quote->vehicle->licensePlate()->formatted() }}</strong><br>
                {{ $quote->vehicle->brand }} {{ $quote->vehicle->model }} @if ($quote->vehicle->model_year) {{ $quote->vehicle->model_year }} @endif<br>
                @if ($quote->mileage !== null) {{ number_format($quote->mileage, 0, '', '.') }} km @endif
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th>Item</th>
                <th>Tipo</th>
                <th class="right">Qtd.</th>
                <th class="right">Unitário</th>
                <th class="right">Desconto</th>
                <th class="right">Total</th>
                @if ($approved)
                    <th>Resposta</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach ($quote->items as $item)
                <tr @class(['declined' => $approved && $item->approved === false])>
                    <td>{{ $item->description }}</td>
                    <td>{{ $item->kind->label() }}</td>
                    <td class="right">{{ $item->quantity->format() }}</td>
                    <td class="right">{{ $item->unit_price->format() }}</td>
                    <td class="right">{{ $item->discount->isZero() ? '—' : $item->discount->format() }}</td>
                    <td class="right">{{ $item->net()->format() }}</td>
                    @if ($approved)
                        <td class="answer {{ $item->approved ? 'yes' : 'no' }}">{{ $item->approved ? 'Aprovado' : 'Recusado' }}</td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td class="muted">Peças</td><td class="right">{{ $totals->parts->format() }}</td></tr>
        <tr><td class="muted">Serviços</td><td class="right">{{ $totals->services->format() }}</td></tr>
        @unless ($totals->discount->isZero())
            <tr><td class="muted">Desconto</td><td class="right">-{{ $totals->discount->format() }}</td></tr>
        @endunless
        <tr class="total"><td>Total</td><td class="right">{{ $totals->total()->format() }}</td></tr>
    </table>

    @if ($approved)
        <div class="answer-box">
            <span class="label">Resposta do cliente</span><br>
            <strong>{{ $quote->isPartiallyApproved() ? 'Aprovado em parte' : $quote->status->label() }}</strong>
            em {{ $quote->decided_at->format('d/m/Y') }} às {{ $quote->decided_at->format('H:i') }} pelo link enviado pela oficina.
            @unless ($approved->total()->isZero())
                <br>Total aprovado: <strong>{{ $approved->total()->format() }}</strong>
                @unless ($approved->discount->isZero()) (com desconto de {{ $approved->discount->format() }}) @endunless
            @endunless
        </div>
    @endif

    @if ($quote->notes)
        <div class="notes"><span class="label">Observações</span><br>{{ $quote->notes }}</div>
    @endif

    <p class="footer">Valores em reais. Peças e serviços sujeitos a confirmação após a desmontagem; nenhum serviço é executado sem a sua aprovação.</p>
</body>
</html>
