<table class="totals">
    <tr>
        <td>
            @if( ! empty( $amountWords ) )
            <div class="words"><strong>Arrêté le présent document à la somme de :</strong><br>{{ $amountWords }}.</div>
            @endif
        </td>
        <td style="width: 265px;">
            <table class="totals-box">
                @php $hasTva = ( $totals['tax_rate'] ?? 0 ) > 0; @endphp
                @if( ( $totals['discount_amount'] ?? 0 ) > 0 || ! $hasTva )
                <tr><td>Sous-total{{ $hasTva ? ' HT' : '' }}</td><td class="num">{{ $money( $totals['subtotal'] ) }}</td></tr>
                @endif
                @if( ( $totals['discount_amount'] ?? 0 ) > 0 )
                <tr><td>Remise{{ ! empty( $totals['discount_label'] ) ? ' (' . $totals['discount_label'] . ')' : '' }}</td><td class="num">− {{ $money( $totals['discount_amount'] ) }}</td></tr>
                @endif
                @if( $hasTva )
                <tr><td><strong>Total HT</strong></td><td class="num"><strong>{{ $money( $totals['total_without_tax'] ) }}</strong></td></tr>
                <tr><td>TVA {{ rtrim( rtrim( number_format( $totals['tax_rate'], 2, ',', '' ), '0' ), ',' ) }} %</td><td class="num">{{ $money( $totals['tax_amount'] ) }}</td></tr>
                @endif
                @if( ( $totals['shipping'] ?? 0 ) > 0 )
                <tr><td>Frais de livraison</td><td class="num">{{ $money( $totals['shipping'] ) }}</td></tr>
                @endif
                <tr class="grand"><td>{{ ( $totals['tax_rate'] ?? 0 ) > 0 ? 'Total TTC' : ( $grandLabel ?? 'Net à payer' ) }}</td><td class="num">{{ $money( $totals['total'] ) }}</td></tr>
                @isset( $totals['paid'] )
                <tr><td>Montant réglé</td><td class="num">{{ $money( $totals['paid'] ) }}</td></tr>
                <tr><td><strong>Reste à payer</strong></td><td class="num"><strong>{{ $money( $totals['due'] ) }}</strong></td></tr>
                @endisset
            </table>
        </td>
    </tr>
</table>
