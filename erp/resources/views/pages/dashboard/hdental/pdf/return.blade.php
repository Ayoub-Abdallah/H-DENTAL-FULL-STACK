@extends( 'pages.dashboard.hdental.pdf.layout' )

@section( 'content' )
<table class="parties">
    <tr>
        <td style="padding-right: 8px;">@include( 'pages.dashboard.hdental.pdf._party', [ 'label' => 'Client', 'party' => $customer ] )</td>
        <td style="padding-left: 8px;">
            <div class="card">
                <div class="card-label">Retour</div>
                <div>Date : <strong>{{ $frDate( $saleReturn->created_at ) }}</strong></div>
                <div>Vente d'origine : <strong>{{ $order->code }}</strong></div>
                @if( $invoiceNumber )<div>Facture : <strong>{{ $invoiceNumber }}</strong></div>@endif
                <div>Enregistré par : {{ $saleReturn->author->username ?? '—' }}</div>
            </div>
        </td>
    </tr>
</table>

<table class="lines">
    <thead>
        <tr>
            <th style="width: 26px;">#</th>
            <th>Désignation</th>
            <th class="num" style="width: 56px;">Qté</th>
            <th style="width: 60px;">Unité</th>
            <th style="width: 80px;">État</th>
            <th class="num" style="width: 80px;">P.U. net</th>
            <th class="num" style="width: 90px;">Montant</th>
        </tr>
    </thead>
    <tbody>
        @foreach( $saleReturn->lines ?? [] as $index => $line )
        <tr>
            <td>{{ $index + 1 }}</td>
            <td>{{ $line['name'] }}</td>
            <td class="num">{{ $qty( $line['quantity'] ) }}</td>
            <td>{{ $line['unit'] ?? '' }}</td>
            <td>{{ ( $line['condition'] ?? 'unspoiled' ) === 'damaged' ? 'Endommagé' : 'Remis en stock' }}</td>
            <td class="num">{{ $money( $line['unit_value'] ) }}</td>
            <td class="num">{{ $money( $line['total'] ) }}</td>
        </tr>
        @endforeach
    </tbody>
</table>

<table class="totals-box" style="margin-top: 14px;">
    <tr><td>Valeur des articles retournés</td><td class="num">{{ $money( $saleReturn->returned_value ) }}</td></tr>
    <tr><td>Nouveau total de la vente</td><td class="num">{{ $money( $order->total ) }}</td></tr>
    <tr class="grand"><td>Montant remboursé{{ $refundLabel ? ' (' . $refundLabel . ')' : '' }}</td><td class="num">{{ $money( $saleReturn->refunded_amount ) }}</td></tr>
</table>

@if( $saleReturn->reason )
<div style="margin-top: 14px;" class="muted">Motif : {{ $saleReturn->reason }}</div>
@endif

<table class="signatures">
    <tr>
        <td><div class="sign-box"><div class="sign-label">Le client</div><div class="muted">Signature</div></div></td>
        <td><div class="sign-box"><div class="sign-label">Pour {{ $company['name'] }}</div><div class="muted">Cachet et signature</div></div></td>
    </tr>
</table>
@endsection
