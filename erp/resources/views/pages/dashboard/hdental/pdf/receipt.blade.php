@extends( 'pages.dashboard.hdental.pdf.layout' )

@section( 'content' )
<table class="parties">
    <tr>
        <td style="padding-right: 8px;">@include( 'pages.dashboard.hdental.pdf._party', [ 'label' => 'Reçu de', 'party' => $customer ] )</td>
        <td style="padding-left: 8px;">
            <div class="card">
                <div class="card-label">Règlement</div>
                <div>Date : <strong>{{ $frDate( $paymentDate ) }}</strong></div>
                <div>Mode de paiement : <strong>{{ $paymentLabel }}</strong></div>
                @if( $detail?->reference )<div>Référence : {{ $detail->reference }}</div>@endif
                @if( $detail?->bank )<div>Banque : {{ $detail->bank }}</div>@endif
                <div>Facture : <strong>{{ $invoiceNumber }}</strong></div>
            </div>
        </td>
    </tr>
</table>

<div style="margin-top: 18px; padding: 16px; border-radius: 10px; background: #f4f7ff; border: 1px solid #dfe7fa;">
    <div class="muted" style="font-size: 9px; text-transform: uppercase; letter-spacing: .8px;">Montant reçu</div>
    <div style="font-size: 24px; font-weight: bold; color: #0f5ffd; margin-top: 2px;">{{ $money( $payment->value ) }}</div>
    <div style="margin-top: 6px;">{{ $amountWords }}.</div>
</div>

<table class="totals-box" style="margin-top: 14px;">
    <tr><td>Total de la facture</td><td class="num">{{ $money( $order->total ) }}</td></tr>
    <tr><td>Total réglé à ce jour</td><td class="num">{{ $money( $paidToDate ) }}</td></tr>
    <tr class="grand"><td>Reste à payer</td><td class="num">{{ $money( max( 0, $order->total - $paidToDate ) ) }}</td></tr>
</table>

<table class="signatures">
    <tr>
        <td></td>
        <td><div class="sign-box"><div class="sign-label">Pour {{ $company['name'] }}</div><div class="muted">Cachet et signature</div></div></td>
    </tr>
</table>
@endsection
