<?php

namespace App\Services\HDental;

use App\Exceptions\NotAllowedException;
use App\Models\HDental\Quote;
use App\Models\HDental\QuoteItem;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Devis: multi-product quotes with statuses (brouillon, envoyé, accepté,
 * refusé, expiré) and conversion to delivery note or invoice.
 */
class QuoteService
{
    public function __construct(
        protected SequenceService $sequences,
        protected CatalogService $catalog,
        protected DocumentCalculator $calculator,
        protected CompanyService $company,
        protected ActivityLogger $logger,
    ) {
        // ...
    }

    /**
     * @param array<string, mixed> $data
     */
    public function save( array $data, ?Quote $quote = null ): Quote
    {
        return DB::transaction( function () use ( $data, $quote ) {
            $isNew = ! $quote instanceof Quote;

            if ( ! $isNew && ! $quote->isEditable() ) {
                throw new NotAllowedException( __( 'Ce devis ne peut plus être modifié (accepté, refusé ou converti).' ) );
            }

            $customer = $this->catalog->customerOrFail( (int) ( $data[ 'customer_id' ] ?? 0 ) );

            $lines = collect( $data[ 'items' ] ?? [] )
                ->map( fn( $line ) => $this->catalog->resolveLine( $line ) )
                ->filter( fn( $line ) => $line[ 'quantity' ] > 0 )
                ->values();

            if ( $lines->isEmpty() ) {
                throw new NotAllowedException( __( 'Le devis doit contenir au moins un produit.' ) );
            }

            $discountType = ( $data[ 'discount_type' ] ?? 'percentage' ) === 'flat' ? 'flat' : 'percentage';
            $discountValue = (float) ( $data[ 'discount_value' ] ?? 0 );
            $taxRate = app( TvaService::class )->rateFor( TvaService::DOC_QUOTE, $data, $isNew ? null : (float) $quote->tax_rate );
            $totals = $this->calculator->totals( $lines->toArray(), $discountType, $discountValue, $taxRate );

            $issueDate = Carbon::parse( $data[ 'issue_date' ] ?? ns()->date->toDateString() );
            $validUntil = ! empty( $data[ 'valid_until' ] )
                ? Carbon::parse( $data[ 'valid_until' ] )
                : $issueDate->copy()->addDays( (int) $this->company->get( 'hd_quote_validity_days', 30 ) );

            if ( $validUntil->lt( $issueDate ) ) {
                throw new NotAllowedException( __( 'La date de validité doit être postérieure à la date du devis.' ) );
            }

            $quote = $quote ?? new Quote;

            if ( $isNew ) {
                $quote->code = $this->sequences->next( 'quote', (int) $issueDate->format( 'Y' ) );
                $quote->author_id = Auth::id();
                $quote->status = in_array( $data[ 'status' ] ?? '', [ Quote::STATUS_SENT ] ) ? Quote::STATUS_SENT : Quote::STATUS_DRAFT;
            } elseif ( $quote->status === Quote::STATUS_EXPIRED && $validUntil->endOfDay()->isFuture() ) {
                $quote->status = Quote::STATUS_DRAFT;
            }

            $quote->customer_id = $customer->id;
            $quote->issue_date = $issueDate->toDateString();
            $quote->valid_until = $validUntil->toDateString();
            $quote->discount_type = $discountType;
            $quote->discount_value = $discountValue;
            $quote->subtotal = $totals[ 'subtotal' ];
            $quote->discount_amount = $totals[ 'discount_amount' ];
            $quote->tax_rate = $totals[ 'tax_rate' ];
            $quote->tax_amount = $totals[ 'tax_amount' ];
            $quote->total = $totals[ 'total' ];
            $quote->notes = $data[ 'notes' ] ?? null;
            $quote->terms = $data[ 'terms' ] ?? $this->company->get( 'hd_quote_terms' );

            if ( $quote->status === Quote::STATUS_SENT && ! $quote->sent_at ) {
                $quote->sent_at = now();
            }

            $quote->save();

            $quote->items()->delete();

            foreach ( $lines as $position => $line ) {
                $item = new QuoteItem;
                $item->quote_id = $quote->id;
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

            $amount = ns()->currency->define( $quote->total )->format();
            $description = $isNew
                ? sprintf( __( 'Devis %s créé pour %s (%s)' ), $quote->code, $this->catalog->customerName( $customer ), $amount )
                : sprintf( __( 'Devis %s modifié (%s)' ), $quote->code, $amount );

            $this->logger->log( $isNew ? 'created' : 'updated', 'quotes', $description, $quote );

            return $quote->fresh( [ 'items', 'customer' ] );
        } );
    }

    public function setStatus( Quote $quote, string $status ): Quote
    {
        $allowed = [ Quote::STATUS_DRAFT, Quote::STATUS_SENT, Quote::STATUS_ACCEPTED, Quote::STATUS_REFUSED, Quote::STATUS_EXPIRED ];

        if ( ! in_array( $status, $allowed ) ) {
            throw new NotAllowedException( __( 'Statut de devis invalide.' ) );
        }

        if ( $quote->status === Quote::STATUS_CONVERTED || $quote->converted_order_id ) {
            throw new NotAllowedException( __( 'Ce devis a déjà été converti en facture.' ) );
        }

        $previous = $quote->status;
        $quote->status = $status;

        match ( $status ) {
            Quote::STATUS_SENT => $quote->sent_at = $quote->sent_at ?? now(),
            Quote::STATUS_ACCEPTED => $quote->accepted_at = now(),
            Quote::STATUS_REFUSED => $quote->refused_at = now(),
            default => null,
        };

        $quote->save();

        $labels = [
            Quote::STATUS_DRAFT => __( 'brouillon' ),
            Quote::STATUS_SENT => __( 'envoyé' ),
            Quote::STATUS_ACCEPTED => __( 'accepté' ),
            Quote::STATUS_REFUSED => __( 'refusé' ),
            Quote::STATUS_EXPIRED => __( 'expiré' ),
        ];

        $this->logger->log( 'status', 'quotes', sprintf( __( 'Devis %s marqué comme %s' ), $quote->code, $labels[ $status ] ), $quote, null, [
            'from' => $previous,
            'to' => $status,
        ] );

        return $quote;
    }

    /**
     * Quotes whose validity date has passed become "expiré".
     */
    public function expireOutdated(): int
    {
        $today = ns()->date->copy()->startOfDay()->toDateString();

        return Quote::whereIn( 'status', [ Quote::STATUS_DRAFT, Quote::STATUS_SENT ] )
            ->whereNotNull( 'valid_until' )
            ->where( 'valid_until', '<', $today )
            ->update( [ 'status' => Quote::STATUS_EXPIRED ] );
    }

    public function duplicate( Quote $quote ): Quote
    {
        $quote->loadMissing( 'items' );

        return $this->save( [
            'customer_id' => $quote->customer_id,
            'issue_date' => ns()->date->toDateString(),
            'discount_type' => $quote->discount_type,
            'discount_value' => $quote->discount_value,
            'notes' => $quote->notes,
            'terms' => $quote->terms,
            'apply_tva' => (float) $quote->tax_rate > 0,
            'items' => $quote->items->map( fn( $item ) => [
                'product_id' => $item->product_id,
                'unit_quantity_id' => $item->unit_quantity_id,
                'unit_id' => $item->unit_id,
                'name' => $item->name,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'discount_percentage' => $item->discount_percentage,
            ] )->toArray(),
        ] );
    }

    public function delete( Quote $quote ): void
    {
        if ( $quote->converted_order_id || $quote->deliveryNotes()->where( 'status', '<>', 'cancelled' )->exists() ) {
            throw new NotAllowedException( __( 'Impossible de supprimer un devis lié à une facture ou à un bon de livraison.' ) );
        }

        $this->logger->log( 'deleted', 'quotes', sprintf( __( 'Devis %s supprimé' ), $quote->code ), $quote );

        $quote->items()->delete();
        $quote->delete();
    }
}
