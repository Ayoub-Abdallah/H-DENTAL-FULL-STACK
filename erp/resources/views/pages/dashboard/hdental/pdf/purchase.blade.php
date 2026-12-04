@extends( 'pages.dashboard.hdental.pdf.layout' )

@section( 'content' )
<table class="parties">
    <tr>
        <td style="padding-right: 8px;">@include( 'pages.dashboard.hdental.pdf._party', [ 'label' => 'Fournisseur', 'party' => $provider ] )</td>
        <td style="padding-left: 8px;">
            <div class="card">
                <div class="card-label">Commande</div>
                <div>Date : <strong>{{ $frDate( $purchase->order_date ) }}</strong></div>
                @if( $purchase->expected_date )<div>Livraison souhaitée : <strong>{{ $frDate( $purchase->expected_date ) }}</strong></div>@endif
                <div>Type : {{ $purchase->origin === 'import' ? 'Importation' : 'Achat local' }} · Devise : {{ $purchase->currency }}</div>
                @if( $purchase->supplier_reference )<div>Réf. fournisseur : {{ $purchase->supplier_reference }}</div>@endif
            </div>
        </td>
    </tr>
</table>

<table class="lines">
    <thead>
        <tr>
            <th style="width: 26px;">#</th>
            <th style="width: 72px;">Réf.</th>
            <th>Désignation</th>
            <th style="width: 52px;">Unité</th>
            <th class="num" style="width: 60px;">Qté</th>
            <th class="num" style="width: 86px;">P.U. ({{ $purchase->currency }})</th>
            <th class="num" style="width: 92px;">Montant ({{ $purchase->currency }})</th>
        </tr>
    </thead>
    <tbody>
        @foreach( $purchase->items as $index => $item )
        <tr>
            <td>{{ $index + 1 }}</td>
            <td>{{ $item->sku ?: '—' }}</td>
            <td>{{ $item->name }}</td>
            <td>{{ $item->unit_name }}</td>
            <td class="num">{{ $qty( $item->quantity_ordered ) }}</td>
            <td class="num">{{ number_format( $item->unit_price, 2, ',', ' ' ) }}</td>
            <td class="num">{{ number_format( $item->total, 2, ',', ' ' ) }}</td>
        </tr>
        @endforeach
    </tbody>
</table>

<table class="totals-box" style="margin-top: 12px;">
    <tr><td>Total marchandises ({{ $purchase->currency }})</td><td class="num">{{ number_format( $purchase->subtotal, 2, ',', ' ' ) }}</td></tr>
    @if( $purchase->currency !== 'DZD' )<tr><td>Taux de change</td><td class="num">{{ number_format( $purchase->exchange_rate, 4, ',', ' ' ) }}</td></tr>@endif
    @if( $purchase->total_fees > 0 )<tr><td>Frais (transport, douane, transit)</td><td class="num">{{ $money( $purchase->total_fees ) }}</td></tr>@endif
    <tr class="grand"><td>Coût total estimé</td><td class="num">{{ $money( $purchase->total ) }}</td></tr>
</table>

@if( $purchase->notes )
<div class="notes"><strong>Notes :</strong> {!! nl2br( e( $purchase->notes ) ) !!}</div>
@endif

<table class="signatures">
    <tr>
        <td></td>
        <td><div class="sign-box"><div class="sign-label">Pour {{ $company['name'] }}</div><div class="muted">Cachet et signature</div></div></td>
    </tr>
</table>
@endsection
