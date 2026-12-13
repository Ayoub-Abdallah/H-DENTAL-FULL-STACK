<?php

namespace App\Http\Controllers\Dashboard\HDental;

use App\Http\Controllers\DashboardController;
use App\Models\Customer;
use App\Models\HDental\CustomerProfile;
use App\Models\HDental\DeliveryNote;
use App\Models\HDental\Invoice;
use App\Models\HDental\PaymentDetail;
use App\Models\HDental\PurchaseOrder;
use App\Models\HDental\Quote;
use App\Models\HDental\Reception;
use App\Models\HDental\SaleReturn;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\PaymentType;
use App\Models\Provider;
use App\Services\HDental\CatalogService;
use App\Services\HDental\CompanyService;
use App\Services\HDental\DeliveryNoteService;
use App\Services\HDental\DocumentCalculator;
use App\Services\HDental\InvoiceService;
use App\Services\HDental\PdfService;
use App\Services\HDental\TvaService;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * PDF documents: Devis / Proforma, Bon de livraison, Facture, Reçu de
 * paiement, Ticket de vente, Bon de commande et Bon de réception.
 */
class DocumentsController extends DashboardController
{
    public function __construct(
        protected PdfService $pdf,
        protected CatalogService $catalog,
        protected DocumentCalculator $calculator,
        protected InvoiceService $invoices,
        protected CompanyService $company,
    ) {
        // ...
    }

    /**
     * @return array<string, mixed>
     */
    protected function party( ?Customer $customer ): array
    {
        if ( ! $customer instanceof Customer ) {
            return [ 'name' => __( 'Client comptoir' ) ];
        }

        $profile = CustomerProfile::where( 'customer_id', $customer->id )->first();

        return [
            'name' => $this->catalog->customerName( $customer ),
            'company_name' => $profile->company_name ?? null,
            'address' => $profile->address ?? null,
            'city' => $profile->city ?? null,
            'phone' => $customer->phone,
            'email' => $customer->email,
            'rc' => $profile->rc ?? null,
            'nif' => $profile->nif ?? null,
            'nis' => $profile->nis ?? null,
            'ai' => $profile->ai ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function providerParty( ?Provider $provider ): array
    {
        return [
            'name' => trim( ( $provider->first_name ?? '' ) . ' ' . ( $provider->last_name ?? '' ) ) ?: '—',
            'address' => trim( ( $provider->address_1 ?? '' ) . ' ' . ( $provider->address_2 ?? '' ) ) ?: null,
            'phone' => $provider->phone ?? null,
            'email' => $provider->email ?? null,
        ];
    }

    public function quote( Request $request, Quote $quote )
    {
        $quote->load( 'items', 'customer', 'author' );

        $statusColors = [ 'accepted' => 'green', 'converted' => 'green', 'refused' => 'red', 'expired' => 'orange' ];
        $statusLabels = [ 'draft' => 'Brouillon', 'sent' => 'Envoyé', 'accepted' => 'Accepté', 'refused' => 'Refusé', 'expired' => 'Expiré', 'converted' => 'Facturé' ];
        $isProforma = $request->boolean( 'proforma' );

        $totals = [
            'subtotal' => (float) $quote->subtotal,
            'discount_amount' => (float) $quote->discount_amount,
            'discount_label' => $quote->discount_type === 'percentage' && $quote->discount_value > 0 ? rtrim( rtrim( number_format( $quote->discount_value, 2, ',', '' ), '0' ), ',' ) . ' %' : null,
            'total_without_tax' => round( (float) $quote->subtotal - (float) $quote->discount_amount, 2 ),
            'tax_rate' => (float) $quote->tax_rate,
            'tax_amount' => (float) $quote->tax_amount,
            'total' => (float) $quote->total,
        ];

        return $this->pdf->render( 'pages.dashboard.hdental.pdf.quote', [
            'documentTitle' => $isProforma ? 'FACTURE PROFORMA' : 'DEVIS',
            'documentNumber' => $quote->code,
            'documentMeta' => [ 'Date' => Carbon::parse( $quote->issue_date )->format( 'd/m/Y' ), 'Validité' => Carbon::parse( $quote->valid_until )->format( 'd/m/Y' ) ],
            'documentStatus' => $isProforma ? null : [ 'label' => $statusLabels[ $quote->status ] ?? $quote->status, 'color' => $statusColors[ $quote->status ] ?? '' ],
            'quote' => $quote,
            'customer' => $this->party( $quote->customer ),
            'totals' => $totals,
            'amountWords' => $this->calculator->amountInWords( (float) $quote->total ),
        ], ( $isProforma ? 'Proforma-' : 'Devis-' ) . $quote->code . '.pdf', $request->boolean( 'download' ) );
    }

    public function deliveryNote( Request $request, DeliveryNote $deliveryNote )
    {
        $deliveryNote->load( 'items', 'customer', 'quote' );

        $service = app( DeliveryNoteService::class );
        $sourceRemaining = [];
        $sourceLabel = null;

        if ( $deliveryNote->quote_id && $deliveryNote->quote ) {
            $sourceRemaining = $service->remainingForQuote( $deliveryNote->quote );
            $sourceLabel = 'Devis ' . $deliveryNote->quote->code;
        } elseif ( $deliveryNote->order_id && $order = Order::find( $deliveryNote->order_id ) ) {
            $sourceRemaining = $service->remainingForOrder( $order );
            $sourceLabel = 'Facture ' . ( Invoice::where( 'order_id', $order->id )->value( 'number' ) ?? $order->code );
        }

        $remaining = $deliveryNote->items->mapWithKeys( fn( $item ) => [
            $item->id => $item->source_item_id && isset( $sourceRemaining[ $item->source_item_id ] )
                ? $sourceRemaining[ $item->source_item_id ][ 'remaining' ]
                : max( 0, $item->quantity_ordered - $item->quantity_delivered ),
        ] )->toArray();

        $labels = [ 'draft' => 'Brouillon', 'partial' => 'Livraison partielle', 'delivered' => 'Livrée', 'invoiced' => 'Facturée', 'cancelled' => 'Annulée' ];
        $colors = [ 'partial' => 'orange', 'delivered' => 'green', 'invoiced' => 'green', 'cancelled' => 'red' ];

        return $this->pdf->render( 'pages.dashboard.hdental.pdf.delivery', [
            'documentTitle' => 'BON DE LIVRAISON',
            'documentNumber' => $deliveryNote->code,
            'documentMeta' => [ 'Date' => Carbon::parse( $deliveryNote->delivery_date )->format( 'd/m/Y' ) ],
            'documentStatus' => [ 'label' => $labels[ $deliveryNote->status ] ?? $deliveryNote->status, 'color' => $colors[ $deliveryNote->status ] ?? '' ],
            'note' => $deliveryNote,
            'customer' => array_merge( $this->party( $deliveryNote->customer ), array_filter( [ 'address' => $deliveryNote->delivery_address ] ) ),
            'remaining' => $remaining,
            'sourceLabel' => $sourceLabel,
            'isPartial' => collect( $remaining )->contains( fn( $value ) => $value > 0 ),
            'showPrices' => ! $request->boolean( 'sans_prix' ),
            'totals' => $service->totals( $deliveryNote ),
        ], 'BL-' . $deliveryNote->code . '.pdf', $request->boolean( 'download' ) );
    }

    public function invoice( Request $request, Order $order )
    {
        $order->load( 'products.unit', 'products.product', 'payments', 'customer', 'user' );
        $invoice = Invoice::where( 'order_id', $order->id )->first();

        $payments = $this->paymentsOf( $order );
        $paid = (float) $order->payments->sum( 'value' );
        $status = $this->invoices->statusFor( $order, $invoice );
        $labels = [ 'issued' => 'Émise', 'partially_paid' => 'Partiellement payée', 'paid' => 'Payée', 'overdue' => 'En retard', 'void' => 'Annulée', 'refunded' => 'Remboursée' ];
        $colors = [ 'paid' => 'green', 'partially_paid' => 'orange', 'overdue' => 'red', 'void' => 'red' ];

        $references = collect();
        if ( $invoice?->source_type === Invoice::SOURCE_QUOTE && $quote = Quote::find( $invoice->source_id ) ) {
            $references->push( 'Devis ' . $quote->code );
        }
        DeliveryNote::where( 'invoiced_order_id', $order->id )->pluck( 'code' )->each( fn( $code ) => $references->push( 'BL ' . $code ) );

        $totals = array_merge( app( TvaService::class )->orderTotals( $order ), [
            'discount_label' => $order->discount_type === 'percentage' && $order->discount_percentage > 0 ? rtrim( rtrim( number_format( $order->discount_percentage, 2, ',', '' ), '0' ), ',' ) . ' %' : null,
            'paid' => $paid,
            'due' => max( 0, (float) $order->total - $paid ),
        ] );

        $issueDate = $invoice?->issue_date ?? $order->created_at;
        $dueDate = $invoice?->due_date ?? $order->final_payment_date ?? $order->created_at;

        return $this->pdf->render( 'pages.dashboard.hdental.pdf.invoice', [
            'documentTitle' => 'FACTURE',
            'documentNumber' => $invoice->number ?? $order->code,
            'documentMeta' => [ 'Date' => Carbon::parse( $issueDate )->format( 'd/m/Y' ), 'Échéance' => Carbon::parse( $dueDate )->format( 'd/m/Y' ) ],
            'documentStatus' => [ 'label' => $labels[ $status ] ?? $status, 'color' => $colors[ $status ] ?? '' ],
            'order' => $order,
            'customer' => $this->party( $order->customer ),
            'issueDate' => $issueDate,
            'dueDate' => $dueDate,
            'references' => $references->implode( ', ' ),
            'totals' => $totals,
            'payments' => $payments,
            'notes' => $invoice->notes ?? null,
            'terms' => $this->company->get( 'hd_invoice_terms' ),
            'amountWords' => $this->calculator->amountInWords( (float) $order->total ),
        ], 'Facture-' . ( $invoice->number ?? $order->code ) . '.pdf', $request->boolean( 'download' ) );
    }

    public function receipt( Request $request, OrderPayment $payment )
    {
        $order = Order::with( 'customer', 'payments' )->findOrFail( $payment->order_id );
        $detail = PaymentDetail::where( 'payment_id', $payment->id )->first()
            ?? $this->invoices->saveDetails( $payment, [], Carbon::parse( $payment->created_at )->toDateString() );

        $paidToDate = (float) $order->payments->where( 'id', '<=', $payment->id )->sum( 'value' );

        return $this->pdf->render( 'pages.dashboard.hdental.pdf.receipt', [
            'documentTitle' => 'REÇU DE PAIEMENT',
            'documentNumber' => $detail->receipt_number,
            'documentMeta' => [ 'Date' => Carbon::parse( $detail->payment_date ?? $payment->created_at )->format( 'd/m/Y' ) ],
            'payment' => $payment,
            'detail' => $detail,
            'order' => $order,
            'customer' => $this->party( $order->customer ),
            'paymentDate' => $detail->payment_date ?? $payment->created_at,
            'paymentLabel' => PaymentType::where( 'identifier', $payment->identifier )->value( 'label' ) ?? $payment->identifier,
            'invoiceNumber' => Invoice::where( 'order_id', $order->id )->value( 'number' ) ?? $order->code,
            'paidToDate' => $paidToDate,
            'amountWords' => $this->calculator->amountInWords( (float) $payment->value ),
        ], 'Recu-' . $detail->receipt_number . '.pdf', $request->boolean( 'download' ) );
    }

    public function saleReturn( Request $request, SaleReturn $saleReturn )
    {
        $saleReturn->load( 'order.customer', 'author' );
        $order = $saleReturn->order;

        return $this->pdf->render( 'pages.dashboard.hdental.pdf.return', [
            'documentTitle' => 'BON DE RETOUR',
            'documentNumber' => $saleReturn->number,
            'documentMeta' => [
                'Date' => Carbon::parse( $saleReturn->created_at )->format( 'd/m/Y' ),
                'Vente' => $order->code,
            ],
            'saleReturn' => $saleReturn,
            'order' => $order,
            'customer' => $this->party( $order->customer ),
            'invoiceNumber' => Invoice::where( 'order_id', $order->id )->value( 'number' ),
            'refundLabel' => $saleReturn->refund_method ? ( PaymentType::where( 'identifier', $saleReturn->refund_method )->value( 'label' ) ?? $saleReturn->refund_method ) : null,
        ], 'Retour-' . $saleReturn->number . '.pdf', $request->boolean( 'download' ) );
    }

    public function ticket( Request $request, Order $order )
    {
        $order->load( 'products', 'payments', 'customer', 'user' );
        $payments = $this->paymentsOf( $order );

        /**
         * 80 mm roll: width 226pt, height grows with the number of lines.
         */
        $height = 330 + ( $order->products->count() * 24 ) + ( $payments->count() * 12 );

        return $this->pdf->render( 'pages.dashboard.hdental.pdf.ticket', [
            'order' => $order,
            'payments' => $payments,
            'customerName' => $this->catalog->customerName( $order->customer ),
            'invoiceNumber' => Invoice::where( 'order_id', $order->id )->value( 'number' ),
            'tax' => app( TvaService::class )->orderTotals( $order ),
            'due' => max( 0, (float) $order->total - (float) $order->payments->sum( 'value' ) ),
        ], 'Ticket-' . $order->code . '.pdf', $request->boolean( 'download' ), [ 226.77, (float) $height ] );
    }

    public function purchase( Request $request, PurchaseOrder $purchaseOrder )
    {
        $purchaseOrder->load( 'items', 'provider' );

        return $this->pdf->render( 'pages.dashboard.hdental.pdf.purchase', [
            'documentTitle' => 'BON DE COMMANDE',
            'documentNumber' => $purchaseOrder->code,
            'documentMeta' => [ 'Date' => Carbon::parse( $purchaseOrder->order_date )->format( 'd/m/Y' ) ],
            'purchase' => $purchaseOrder,
            'provider' => $this->providerParty( $purchaseOrder->provider ),
        ], 'Commande-' . $purchaseOrder->code . '.pdf', $request->boolean( 'download' ) );
    }

    public function reception( Request $request, Reception $reception )
    {
        $reception->load( 'items.product', 'items.purchaseOrderItem', 'purchaseOrder.provider' );

        return $this->pdf->render( 'pages.dashboard.hdental.pdf.reception', [
            'documentTitle' => 'BON DE RÉCEPTION',
            'documentNumber' => $reception->code,
            'documentMeta' => [ 'Date' => Carbon::parse( $reception->reception_date )->format( 'd/m/Y' ) ],
            'reception' => $reception,
            'provider' => $this->providerParty( $reception->purchaseOrder->provider ),
        ], 'Reception-' . $reception->code . '.pdf', $request->boolean( 'download' ) );
    }

    /**
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    protected function paymentsOf( Order $order )
    {
        $details = PaymentDetail::whereIn( 'payment_id', $order->payments->pluck( 'id' ) )->get()->keyBy( 'payment_id' );
        $types = PaymentType::pluck( 'label', 'identifier' );

        return $order->payments->sortBy( 'id' )->values()->map( fn( $payment ) => [
            'label' => $types[ $payment->identifier ] ?? $payment->identifier,
            'value' => (float) $payment->value,
            'date' => optional( $details->get( $payment->id )?->payment_date )->toDateString() ?? Carbon::parse( $payment->created_at )->toDateString(),
            'receipt_number' => $details->get( $payment->id )->receipt_number ?? null,
            'reference' => $details->get( $payment->id )->reference ?? null,
        ] );
    }
}
