<?php

namespace App\Services\HDental;

use App\Exceptions\NotAllowedException;
use App\Models\HDental\VirtualDocument;
use App\Models\HDental\VirtualDocumentItem;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Édition virtuelle (application rouge du personnel).
 *
 * Same customers, products, prices, TVA and PDF template as the real documents, but stored apart with their
 * own numbering (FV-…, BLV-…). Saving one never moves stock, never creates a sale, payment, receivable,
 * accounting entry or report line, and never appears in the lists of the real POS.
 */
class VirtualDocumentService
{
    public function __construct(
        protected CatalogService $catalog,
        protected DocumentCalculator $calculator,
        protected SequenceService $sequences,
        protected CompanyService $company,
        protected ActivityLogger $logger,
    ) {
        // ...
    }

    /**
     * @param array<string, mixed> $data
     */
    public function save( array $data, ?VirtualDocument $document = null ): VirtualDocument
    {
        return DB::transaction( function () use ( $data, $document ) {
            $isNew = ! $document instanceof VirtualDocument;
            $type = $isNew ? ( ( $data[ 'type' ] ?? '' ) === VirtualDocument::TYPE_DELIVERY ? VirtualDocument::TYPE_DELIVERY : VirtualDocument::TYPE_INVOICE ) : $document->type;

            if ( ! $isNew && $document->status === VirtualDocument::STATUS_CANCELLED ) {
                throw new NotAllowedException( __( 'Ce document est annulé.' ) );
            }

            $customer = $this->catalog->customerOrFail( (int) ( $data[ 'customer_id' ] ?? 0 ) );

            $lines = collect( $data[ 'items' ] ?? [] )
                ->map( fn( $line ) => $this->catalog->resolveLine( $line ) )
                ->filter( fn( $line ) => $line[ 'quantity' ] > 0 )
                ->values();

            if ( $lines->isEmpty() ) {
                throw new NotAllowedException( __( 'Ajoutez au moins un produit avec une quantité.' ) );
            }

            if ( $lines->contains( fn( $line ) => $line[ 'unit_price' ] < 0 ) ) {
                throw new NotAllowedException( __( 'Le prix unitaire ne peut pas être négatif.' ) );
            }

            $discountType = ( $data[ 'discount_type' ] ?? 'percentage' ) === 'flat' ? 'flat' : 'percentage';
            $discountValue = max( 0, (float) ( $data[ 'discount_value' ] ?? 0 ) );
            $tva = app( TvaService::class );
            $taxRate = $tva->rateFor( $type === VirtualDocument::TYPE_DELIVERY ? TvaService::DOC_DELIVERY : TvaService::DOC_INVOICE, $data, $isNew ? null : (float) $document->tax_rate );
            $totals = $this->calculator->totals( $lines->toArray(), $discountType, $discountValue, $taxRate );

            $issueDate = Carbon::parse( $data[ 'issue_date' ] ?? ns()->date->toDateString() );
            $document = $document ?? new VirtualDocument;

            if ( $isNew ) {
                $document->type = $type;
                $document->number = $this->sequences->next( $type === VirtualDocument::TYPE_DELIVERY ? 'virtual_delivery' : 'virtual_invoice', (int) $issueDate->format( 'Y' ) );
                $document->status = VirtualDocument::STATUS_ISSUED;
                $document->author_id = Auth::id();
            }

            $document->customer_id = $customer->id;
            $document->issue_date = $issueDate->toDateString();
            $document->due_date = $type === VirtualDocument::TYPE_INVOICE
                ? ( ! empty( $data[ 'due_date' ] ) ? Carbon::parse( $data[ 'due_date' ] )->toDateString() : $issueDate->copy()->addDays( (int) $this->company->get( 'hd_invoice_due_days', 30 ) )->toDateString() )
                : null;
            $document->delivery_address = $data[ 'delivery_address' ] ?? null;
            $document->recipient_name = $data[ 'recipient_name' ] ?? null;
            $document->driver_name = $data[ 'driver_name' ] ?? null;
            $document->discount_type = $discountType;
            $document->discount_value = $discountValue;
            $document->subtotal = $totals[ 'subtotal' ];
            $document->discount_amount = $totals[ 'discount_amount' ];
            $document->tax_rate = $totals[ 'tax_rate' ];
            $document->tax_amount = $totals[ 'tax_amount' ];
            $document->total = $totals[ 'total' ];
            $document->paid = min( $totals[ 'total' ], max( 0, (float) ( $data[ 'paid' ] ?? ( $document->paid ?? 0 ) ) ) );
            $document->notes = $data[ 'notes' ] ?? null;
            $document->save();

            $document->items()->delete();

            foreach ( $lines as $position => $line ) {
                $item = new VirtualDocumentItem;
                $item->document_id = $document->id;
                $item->product_id = $line[ 'product_id' ];
                $item->unit_id = $line[ 'unit_id' ];
                $item->unit_quantity_id = $line[ 'unit_quantity_id' ];
                $item->name = $line[ 'name' ];
                $item->sku = $line[ 'sku' ];
                $item->unit_name = $line[ 'unit_name' ];
                $item->quantity = $line[ 'quantity' ];
                $item->unit_price = $line[ 'unit_price' ];
                $item->discount_percentage = $line[ 'discount_percentage' ];
                $item->total = $this->calculator->lineTotal( $line[ 'quantity' ], $line[ 'unit_price' ], $line[ 'discount_percentage' ] );
                $item->position = $position;
                $item->save();
            }

            $this->logger->log( $isNew ? 'created' : 'updated', 'virtual', sprintf(
                $isNew ? __( '%s virtuel %s créé pour %s (%s)' ) : __( '%s virtuel %s modifié (%s)' ),
                $type === VirtualDocument::TYPE_DELIVERY ? 'BL' : 'Facture',
                $document->number,
                ...( $isNew ? [ $this->catalog->customerName( $customer ), ns()->currency->define( $document->total )->format() ] : [ ns()->currency->define( $document->total )->format() ] )
            ), $document, $document->number );

            return $document->fresh( [ 'items', 'customer' ] );
        } );
    }

    public function cancel( VirtualDocument $document ): VirtualDocument
    {
        $document->status = VirtualDocument::STATUS_CANCELLED;
        $document->save();

        $this->logger->log( 'cancelled', 'virtual', sprintf( __( 'Document virtuel %s annulé' ), $document->number ), $document, $document->number );

        return $document;
    }

    /**
     * Totals block of the PDF and the detail page.
     *
     * @return array<string, float>
     */
    public function totals( VirtualDocument $document ): array
    {
        return [
            'subtotal' => (float) $document->subtotal,
            'discount_amount' => (float) $document->discount_amount,
            'total_without_tax' => round( (float) $document->subtotal - (float) $document->discount_amount, 2 ),
            'tax_rate' => (float) $document->tax_rate,
            'tax_amount' => (float) $document->tax_amount,
            'total' => (float) $document->total,
        ];
    }
}
