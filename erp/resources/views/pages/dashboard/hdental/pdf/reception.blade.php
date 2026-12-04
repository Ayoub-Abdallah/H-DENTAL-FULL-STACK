@extends( 'pages.dashboard.hdental.pdf.layout' )

@section( 'content' )
<table class="parties">
    <tr>
        <td style="padding-right: 8px;">@include( 'pages.dashboard.hdental.pdf._party', [ 'label' => 'Fournisseur', 'party' => $provider ] )</td>
        <td style="padding-left: 8px;">
            <div class="card">
                <div class="card-label">Réception</div>
                <div>Date : <strong>{{ $frDate( $reception->reception_date ) }}</strong></div>
                <div>Commande : <strong>{{ $reception->purchaseOrder->code }}</strong></div>
                @if( $reception->supplier_delivery_reference )<div>BL fournisseur : {{ $reception->supplier_delivery_reference }}</div>@endif
            </div>
        </td>
    </tr>
</table>

<table class="lines">
    <thead>
        <tr>
            <th>Désignation</th>
            <th style="width: 80px;">Lot</th>
            <th style="width: 64px;">Péremption</th>
            <th class="num" style="width: 58px;">Commandé</th>
            <th class="num" style="width: 50px;">Reçu</th>
            <th class="num" style="width: 80px;">Coût unitaire</th>
            <th class="num" style="width: 86px;">Valeur</th>
        </tr>
    </thead>
    <tbody>
        @foreach( $reception->items as $item )
        <tr>
            <td>{{ $item->product->name ?? '' }}</td>
            <td>{{ $item->lot_number ?: '—' }}</td>
            <td>{{ $item->expiration_date ? $frDate( $item->expiration_date ) : '—' }}</td>
            <td class="num">{{ $qty( $item->purchaseOrderItem->quantity_ordered ?? 0 ) }}</td>
            <td class="num"><strong>{{ $qty( $item->quantity ) }}</strong></td>
            <td class="num">{{ $money( $item->unit_cost ) }}</td>
            <td class="num">{{ $money( $item->unit_cost * $item->quantity ) }}</td>
        </tr>
        @endforeach
    </tbody>
</table>

<table class="totals-box" style="margin-top: 12px;">
    <tr class="grand"><td>Valeur de la réception</td><td class="num">{{ $money( $reception->total_cost ) }}</td></tr>
</table>

<table class="signatures">
    <tr>
        <td><div class="sign-box"><div class="sign-label">Réceptionné par</div><div class="muted">Nom, date et signature</div></div></td>
        <td><div class="sign-box"><div class="sign-label">Contrôle qualité / magasin</div><div class="muted">Observations et visa</div></div></td>
    </tr>
</table>
@endsection
