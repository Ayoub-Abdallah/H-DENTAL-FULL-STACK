<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<style>
    @page { margin: 10px 9px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.4px; color: #000; }
    .center { text-align: center; }
    .bold { font-weight: bold; }
    table { width: 100%; border-collapse: collapse; }
    td { vertical-align: top; padding: 1px 0; }
    .num { text-align: right; white-space: nowrap; }
    .sep { border-top: 1px dashed #000; margin: 5px 0; }
    .big { font-size: 12px; font-weight: bold; }
</style>
</head>
<body>
    <div class="center">
        @if( $logo )<img src="{{ $logo }}" style="width: 46px; height: 46px;" alt="">@endif
        <div class="big">{{ $company['name'] }}</div>
        <div>{{ $company['activity'] }}</div>
        @if( $company['address'] )<div>{{ $company['address'] }}@if( $company['city'] ), {{ $company['city'] }}@endif</div>@endif
        @if( $company['phone'] )<div>Tél : {{ $company['phone'] }}</div>@endif
    </div>
    <div class="sep"></div>
    <div class="center bold">TICKET DE VENTE</div>
    <table>
        <tr><td>N°</td><td class="num bold">{{ $order->code }}</td></tr>
        @if( $invoiceNumber )<tr><td>Facture</td><td class="num">{{ $invoiceNumber }}</td></tr>@endif
        <tr><td>Date</td><td class="num">{{ \Carbon\Carbon::parse( $order->created_at )->format( 'd/m/Y H:i' ) }}</td></tr>
        <tr><td>Client</td><td class="num">{{ $customerName }}</td></tr>
        <tr><td>Vendeur</td><td class="num">{{ $order->user->username ?? '—' }}</td></tr>
    </table>
    <div class="sep"></div>
    <table>
        @foreach( $order->products as $item )
        <tr><td colspan="2" class="bold">{{ $item->name }}</td></tr>
        <tr>
            <td>{{ $qty( $item->quantity ) }} × {{ $money( $item->unit_price ) }}@if( $item->discount_percentage > 0 ) (−{{ $qty( $item->discount_percentage ) }}%)@endif</td>
            <td class="num">{{ $money( $item->total_price ) }}</td>
        </tr>
        @endforeach
    </table>
    <div class="sep"></div>
    <table>
        <tr><td>Sous-total</td><td class="num">{{ $money( $order->subtotal ) }}</td></tr>
        @if( $order->discount > 0 )<tr><td>Remise</td><td class="num">− {{ $money( $order->discount ) }}</td></tr>@endif
        @if( $tax['tax_rate'] > 0 )
        <tr><td>Total HT</td><td class="num">{{ $money( $tax['total_without_tax'] ) }}</td></tr>
        <tr><td>TVA {{ $qty( $tax['tax_rate'] ) }} %</td><td class="num">{{ $money( $tax['tax_amount'] ) }}</td></tr>
        @endif
        <tr class="big"><td>{{ $tax['tax_rate'] > 0 ? 'TOTAL TTC' : 'TOTAL' }}</td><td class="num">{{ $money( $order->total ) }}</td></tr>
        @foreach( $payments as $payment )
        <tr><td>{{ $payment['label'] }}</td><td class="num">{{ $money( $payment['value'] ) }}</td></tr>
        @endforeach
        @if( $order->change > 0 )<tr><td>Rendu monnaie</td><td class="num">{{ $money( $order->change ) }}</td></tr>@endif
        @if( $due > 0 )<tr class="bold"><td>Reste à payer</td><td class="num">{{ $money( $due ) }}</td></tr>@endif
    </table>
    <div class="sep"></div>
    <div class="center">Merci de votre confiance !</div>
    @if( $company['nif'] || $company['rc'] )
    <div class="center" style="font-size: 7px; margin-top: 3px;">@if( $company['rc'] )RC {{ $company['rc'] }}@endif @if( $company['nif'] ) · NIF {{ $company['nif'] }}@endif</div>
    @endif
</body>
</html>
