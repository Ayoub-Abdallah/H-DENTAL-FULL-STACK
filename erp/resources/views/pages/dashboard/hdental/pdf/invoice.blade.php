@extends( 'pages.dashboard.hdental.pdf.layout' )

@section( 'content' )
<table class="parties">
    <tr>
        <td style="padding-right: 8px;">@include( 'pages.dashboard.hdental.pdf._party', [ 'label' => 'Facturé à', 'party' => $customer, 'legalIds' => true ] )</td>
        <td style="padding-left: 8px;">
            <div class="card">
                <div class="card-label">Facture</div>
                <div>Date d'émission : <strong>{{ $frDate( $issueDate ) }}</strong></div>
                <div>Échéance : <strong>{{ $frDate( $dueDate ) }}</strong></div>
                @if( $references )<div>Références : {{ $references }}</div>@endif
                <div>Vendeur : {{ $order->user->username ?? '—' }}</div>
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
            <th class="num" style="width: 50px;">Qté</th>
            <th style="width: 52px;">Unité</th>
            <th class="num" style="width: 76px;">P.U.{{ ( $totals['tax_rate'] ?? 0 ) > 0 ? ' HT' : '' }}</th>
            <th class="num" style="width: 44px;">Rem.</th>
            <th class="num" style="width: 86px;">Montant{{ ( $totals['tax_rate'] ?? 0 ) > 0 ? ' HT' : '' }}</th>
        </tr>
    </thead>
    <tbody>
        @foreach( $order->products as $index => $item )
        <tr>
            <td>{{ $index + 1 }}</td>
            <td>{{ $item->product->sku ?? '—' }}</td>
            <td>{{ $item->name }}</td>
            <td class="num">{{ $qty( $item->quantity ) }}</td>
            <td>{{ $item->unit_name ?? ( $item->unit->name ?? '' ) }}</td>
            <td class="num">{{ $money( $item->unit_price ) }}</td>
            <td class="num">{{ $item->discount_percentage > 0 ? $qty( $item->discount_percentage ) . ' %' : '—' }}</td>
            <td class="num">{{ $money( $item->total_price ) }}</td>
        </tr>
        @endforeach
    </tbody>
</table>

@include( 'pages.dashboard.hdental.pdf._totals', [ 'totals' => $totals, 'amountWords' => $amountWords ] )

@if( $payments->isNotEmpty() )
<table class="lines" style="margin-top: 14px; width: 60%;">
    <thead><tr><th>Règlements</th><th>Mode</th><th>Reçu</th><th class="num">Montant</th></tr></thead>
    <tbody>
        @foreach( $payments as $payment )
        <tr>
            <td>{{ $frDate( $payment['date'] ) }}</td>
            <td>{{ $payment['label'] }}@if( $payment['reference'] ) ({{ $payment['reference'] }})@endif</td>
            <td>{{ $payment['receipt_number'] ?? '—' }}</td>
            <td class="num">{{ $money( $payment['value'] ) }}</td>
        </tr>
        @endforeach
    </tbody>
</table>
@endif

@if( $notes )
<div class="notes"><strong>Notes :</strong> {!! nl2br( e( $notes ) ) !!}</div>
@endif
@if( $terms )
<div class="notes"><strong>Conditions de paiement :</strong> {{ $terms }}</div>
@endif

<table class="signatures">
    <tr>
        <td></td>
        <td><div class="sign-box"><div class="sign-label">Pour {{ $company['name'] }}</div><div class="muted">Cachet et signature</div></div></td>
    </tr>
</table>
@endsection
