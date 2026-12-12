@extends( 'pages.dashboard.hdental.pdf.layout' )

@section( 'content' )
<table class="parties">
    <tr>
        <td style="padding-right: 8px;">@include( 'pages.dashboard.hdental.pdf._party', [ 'label' => 'Client', 'party' => $customer ] )</td>
        <td style="padding-left: 8px;">
            <div class="card">
                <div class="card-label">Informations</div>
                <div>Date du devis : <strong>{{ $frDate( $quote->issue_date ) }}</strong></div>
                <div>Valable jusqu'au : <strong>{{ $frDate( $quote->valid_until ) }}</strong></div>
                <div>Établi par : {{ $quote->author->username ?? '—' }}</div>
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
            <th class="num" style="width: 76px;">P.U.{{ ( $totals['tax_rate'] ?? 0 ) > 0 ? ' TTC' : '' }}</th>
            <th class="num" style="width: 44px;">Rem.</th>
            <th class="num" style="width: 86px;">Montant{{ ( $totals['tax_rate'] ?? 0 ) > 0 ? ' TTC' : '' }}</th>
        </tr>
    </thead>
    <tbody>
        @foreach( $quote->items as $index => $item )
        <tr>
            <td>{{ $index + 1 }}</td>
            <td>{{ $item->sku ?: '—' }}</td>
            <td>{{ $item->name }}</td>
            <td class="num">{{ $qty( $item->quantity ) }}</td>
            <td>{{ $item->unit_name }}</td>
            <td class="num">{{ $money( $item->unit_price ) }}</td>
            <td class="num">{{ $item->discount_percentage > 0 ? $qty( $item->discount_percentage ) . ' %' : '—' }}</td>
            <td class="num">{{ $money( $item->total ) }}</td>
        </tr>
        @endforeach
    </tbody>
</table>

@include( 'pages.dashboard.hdental.pdf._totals', [ 'totals' => $totals, 'amountWords' => $amountWords ] )

@if( $quote->notes )
<div class="notes"><strong>Notes :</strong> {!! nl2br( e( $quote->notes ) ) !!}</div>
@endif
@if( $quote->terms )
<div class="notes"><strong>Conditions :</strong> {!! nl2br( e( $quote->terms ) ) !!}</div>
@endif
@if( ( $documentTitle ?? '' ) === 'FACTURE PROFORMA' && ( $proformaTerms = app( \App\Services\HDental\CompanyService::class )->get( 'hd_proforma_terms' ) ) )
<div class="notes">{!! nl2br( e( $proformaTerms ) ) !!}</div>
@endif

<table class="signatures">
    <tr>
        <td><div class="sign-box"><div class="sign-label">Pour {{ $company['name'] }}</div><div class="muted">Cachet et signature</div></div></td>
        <td><div class="sign-box"><div class="sign-label">Bon pour accord — le client</div><div class="muted">Date, cachet et signature</div></div></td>
    </tr>
</table>
@endsection
