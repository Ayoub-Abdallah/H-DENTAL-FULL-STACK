@extends( 'pages.dashboard.hdental.pdf.layout' )

@section( 'content' )
<table class="parties">
    <tr>
        <td style="padding-right: 8px;">@include( 'pages.dashboard.hdental.pdf._party', [ 'label' => 'Livré à', 'party' => $customer, 'legalIds' => true ] )</td>
        <td style="padding-left: 8px;">
            <div class="card">
                <div class="card-label">Livraison</div>
                <div>Date de livraison : <strong>{{ $frDate( $note->delivery_date ) }}</strong></div>
                @if( $note->delivery_address )<div>Adresse : {{ $note->delivery_address }}</div>@endif
                @if( $note->recipient_name )<div>Réceptionnaire : {{ $note->recipient_name }}</div>@endif
                @if( $note->driver_name )<div>Livreur : {{ $note->driver_name }}</div>@endif
                @if( $sourceLabel )<div>Référence : <strong>{{ $sourceLabel }}</strong></div>@endif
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
            <th class="num" style="width: 62px;">Commandée</th>
            <th class="num" style="width: 52px;">Livrée</th>
            <th class="num" style="width: 52px;">Reste</th>
            @if( $showPrices )<th class="num" style="width: 70px;">P.U.{{ ( $totals['tax_rate'] ?? 0 ) > 0 ? ' HT' : '' }}</th><th class="num" style="width: 82px;">Montant{{ ( $totals['tax_rate'] ?? 0 ) > 0 ? ' HT' : '' }}</th>@endif
        </tr>
    </thead>
    <tbody>
        @foreach( $note->items as $index => $item )
        <tr>
            <td>{{ $index + 1 }}</td>
            <td>{{ $item->sku ?: '—' }}</td>
            <td>{{ $item->name }}</td>
            <td>{{ $item->unit_name }}</td>
            <td class="num">{{ $qty( $item->quantity_ordered ) }}</td>
            <td class="num"><strong>{{ $qty( $item->quantity_delivered ) }}</strong></td>
            <td class="num">{{ $qty( $remaining[ $item->id ] ?? max( 0, $item->quantity_ordered - $item->quantity_delivered ) ) }}</td>
            @if( $showPrices )<td class="num">{{ $money( $item->unit_price ) }}</td><td class="num">{{ $money( $item->total ) }}</td>@endif
        </tr>
        @endforeach
    </tbody>
    <tfoot>
        <tr>
            <td colspan="5" style="padding: 7px 6px; font-weight: bold;">Total colis / quantités livrées</td>
            <td class="num" style="padding: 7px 6px; font-weight: bold;">{{ $qty( $note->items->sum( 'quantity_delivered' ) ) }}</td>
            <td></td>
            @if( $showPrices )<td></td><td class="num" style="padding: 7px 6px; font-weight: bold;">{{ $money( $note->total ) }}</td>@endif
        </tr>
    </tfoot>
</table>

@if( $showPrices && ( $totals['tax_rate'] ?? 0 ) > 0 )
<table class="totals">
    <tr>
        <td></td>
        <td style="width: 265px;">
            <table class="totals-box">
                <tr><td>Total HT</td><td class="num">{{ $money( $totals['total_without_tax'] ) }}</td></tr>
                <tr><td>TVA {{ rtrim( rtrim( number_format( $totals['tax_rate'], 2, ',', '' ), '0' ), ',' ) }} %</td><td class="num">{{ $money( $totals['tax_amount'] ) }}</td></tr>
                <tr class="grand"><td>Total TTC</td><td class="num">{{ $money( $totals['total'] ) }}</td></tr>
            </table>
        </td>
    </tr>
</table>
@endif

@if( $note->notes )
<div class="notes"><strong>Observations :</strong> {!! nl2br( e( $note->notes ) ) !!}</div>
@endif

<div class="notes">Livraison <strong>{{ $isPartial ? 'partielle' : 'totale' }}</strong>. {{ app( \App\Services\HDental\CompanyService::class )->get( 'hd_delivery_terms' ) }}</div>

<table class="signatures">
    <tr>
        <td><div class="sign-box"><div class="sign-label">Livré par — {{ $company['name'] }}</div><div class="muted">Nom, date et signature</div></div></td>
        <td><div class="sign-box"><div class="sign-label">Reçu par — le client</div><div class="muted">Nom, date, cachet et signature<br>Réserves éventuelles :</div></div></td>
    </tr>
</table>
@endsection
