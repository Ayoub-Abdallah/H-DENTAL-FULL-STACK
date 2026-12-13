@extends( 'pages.dashboard.hdental.pdf.layout' )

{{-- Virtual edition: same template as the real facture / bon de livraison. --}}
@section( 'content' )
<table class="parties">
    <tr>
        <td style="padding-right: 8px;">@include( 'pages.dashboard.hdental.pdf._party', [ 'label' => $isDelivery ? 'Livré à' : 'Facturé à', 'party' => $customer, 'legalIds' => true ] )</td>
        <td style="padding-left: 8px;">
            <div class="card">
                @if( $isDelivery )
                <div class="card-label">Livraison</div>
                <div>Date de livraison : <strong>{{ $frDate( $document->issue_date ) }}</strong></div>
                @if( $document->delivery_address )<div>Adresse : {{ $document->delivery_address }}</div>@endif
                @if( $document->recipient_name )<div>Réceptionnaire : {{ $document->recipient_name }}</div>@endif
                @if( $document->driver_name )<div>Livreur : {{ $document->driver_name }}</div>@endif
                @else
                <div class="card-label">Facture</div>
                <div>Date d'émission : <strong>{{ $frDate( $document->issue_date ) }}</strong></div>
                <div>Échéance : <strong>{{ $frDate( $document->due_date ?? $document->issue_date ) }}</strong></div>
                @endif
                <div>Vendeur : {{ $document->author->username ?? '—' }}</div>
            </div>
        </td>
    </tr>
</table>

@php $hasTva = ( $totals['tax_rate'] ?? 0 ) > 0; @endphp
<table class="lines">
    <thead>
        <tr>
            <th style="width: 26px;">#</th>
            <th style="width: 72px;">Réf.</th>
            <th>Désignation</th>
            <th class="num" style="width: 50px;">Qté</th>
            <th style="width: 52px;">Unité</th>
            @if( $showPrices )
            <th class="num" style="width: 76px;">P.U.{{ $hasTva ? ' HT' : '' }}</th>
            <th class="num" style="width: 44px;">Rem.</th>
            <th class="num" style="width: 86px;">Montant{{ $hasTva ? ' HT' : '' }}</th>
            @endif
        </tr>
    </thead>
    <tbody>
        @foreach( $document->items as $index => $item )
        <tr>
            <td>{{ $index + 1 }}</td>
            <td>{{ $item->sku ?: ( $item->product->sku ?? '—' ) }}</td>
            <td>{{ $item->name }}</td>
            <td class="num">{{ $qty( $item->quantity ) }}</td>
            <td>{{ $item->unit_name }}</td>
            @if( $showPrices )
            <td class="num">{{ $money( $item->unit_price ) }}</td>
            <td class="num">{{ $item->discount_percentage > 0 ? $qty( $item->discount_percentage ) . ' %' : '—' }}</td>
            <td class="num">{{ $money( $item->total ) }}</td>
            @endif
        </tr>
        @endforeach
    </tbody>
    @if( $isDelivery )
    <tfoot>
        <tr>
            <td colspan="3" style="padding: 7px 6px; font-weight: bold;">Total colis / quantités livrées</td>
            <td class="num" style="padding: 7px 6px; font-weight: bold;">{{ $qty( $document->items->sum( 'quantity' ) ) }}</td>
            <td colspan="{{ $showPrices ? 4 : 1 }}"></td>
        </tr>
    </tfoot>
    @endif
</table>

@if( $showPrices )
@include( 'pages.dashboard.hdental.pdf._totals', [ 'totals' => $totals, 'amountWords' => $isDelivery ? null : $amountWords, 'grandLabel' => $isDelivery ? 'Total' : 'Net à payer' ] )
@endif

@if( $document->notes )
<div class="notes"><strong>{{ $isDelivery ? 'Observations' : 'Notes' }} :</strong> {!! nl2br( e( $document->notes ) ) !!}</div>
@endif
@if( $terms )
<div class="notes">@if( ! $isDelivery )<strong>Conditions de paiement :</strong> @endif{{ $terms }}</div>
@endif

<table class="signatures">
    <tr>
        @if( $isDelivery )
        <td><div class="sign-box"><div class="sign-label">Livré par — {{ $company['name'] }}</div><div class="muted">Nom, date et signature</div></div></td>
        <td><div class="sign-box"><div class="sign-label">Reçu par — le client</div><div class="muted">Nom, date, cachet et signature<br>Réserves éventuelles :</div></div></td>
        @else
        <td></td>
        <td><div class="sign-box"><div class="sign-label">Pour {{ $company['name'] }}</div><div class="muted">Cachet et signature</div></div></td>
        @endif
    </tr>
</table>
@endsection
