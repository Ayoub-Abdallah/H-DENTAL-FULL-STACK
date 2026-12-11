<?php

namespace App\Services\HDental;

use App\Models\Customer;
use App\Models\HDental\DeliveryNote;
use App\Models\HDental\Invoice;
use App\Models\HDental\Quote;
use App\Models\Order;
use App\Models\Product;
use App\Models\Provider;
use Illuminate\Support\Facades\Gate;

/**
 * Global search of the header: products, customers, suppliers and documents.
 */
class SearchService
{
    public function __construct( protected CatalogService $catalog )
    {
        // ...
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function search( string $term ): array
    {
        $term = trim( $term );

        if ( mb_strlen( $term ) < 2 ) {
            return [];
        }

        $like = '%' . $term . '%';
        $results = collect();

        if ( Gate::allows( 'nexopos.read.products' ) ) {
            $results = $results->concat( Product::with( 'unit_quantities' )
                ->where( fn( $q ) => $q->where( 'name', 'like', $like )->orWhere( 'sku', 'like', $like )->orWhere( 'barcode', 'like', $like ) )
                ->where( 'type', '<>', Product::TYPE_GROUPED )
                ->limit( 6 )->get()
                ->map( fn( Product $product ) => [
                    'type' => 'product',
                    'id' => $product->id,
                    'icon' => 'la-cube',
                    'title' => $product->name,
                    'subtitle' => trim( 'Réf. ' . ( $product->sku ?: '—' ) . ( $product->barcode ? ' · ' . $product->barcode : '' ) ),
                    'meta' => $product->unit_quantities->first() ? ns()->currency->define( app( CatalogService::class )->counterPrice( $product->unit_quantities->first() ) )->format() : '',
                    'url' => ns()->url( '/dashboard/produits/' . $product->id . '/modifier' ),
                ] ) );
        }

        if ( Gate::allows( 'nexopos.read.customers' ) ) {
            $results = $results->concat( Customer::query()
                ->where( fn( $q ) => $q->where( 'first_name', 'like', $like )->orWhere( 'last_name', 'like', $like )->orWhere( 'phone', 'like', $like )->orWhere( 'email', 'like', $like ) )
                ->limit( 5 )->get()
                ->map( fn( Customer $customer ) => [
                    'type' => 'customer',
                    'id' => $customer->id,
                    'icon' => 'la-user',
                    'title' => $this->catalog->customerName( $customer ),
                    'subtitle' => trim( ( $customer->phone ?: '' ) . ( $customer->email ? ' · ' . $customer->email : '' ) ) ?: 'Client',
                    'meta' => (float) $customer->owed_amount > 0 ? 'Dû ' . ns()->currency->define( (float) $customer->owed_amount )->format() : null,
                    'url' => ns()->url( '/dashboard/clients/' . $customer->id ),
                ] ) );
        }

        if ( Gate::allows( 'nexopos.read.providers' ) ) {
            $results = $results->concat( Provider::query()
                ->where( fn( $q ) => $q->where( 'first_name', 'like', $like )->orWhere( 'last_name', 'like', $like )->orWhere( 'phone', 'like', $like ) )
                ->limit( 4 )->get()
                ->map( fn( Provider $provider ) => [
                    'type' => 'provider',
                    'id' => $provider->id,
                    'icon' => 'la-industry',
                    'title' => trim( $provider->first_name . ' ' . $provider->last_name ),
                    'subtitle' => $provider->phone ?: ( $provider->email ?: 'Fournisseur' ),
                    'meta' => null,
                    'url' => ns()->url( '/dashboard/fournisseurs/' . $provider->id ),
                ] ) );
        }

        if ( Gate::allows( 'hdental.read.quotes' ) ) {
            $results = $results->concat( Quote::with( 'customer' )->where( 'code', 'like', $like )->latest()->limit( 4 )->get()
                ->map( fn( Quote $quote ) => [
                    'type' => 'quote',
                    'id' => $quote->id,
                    'icon' => 'la-file-alt',
                    'title' => $quote->code,
                    'subtitle' => $this->catalog->customerName( $quote->customer ),
                    'meta' => ns()->currency->define( $quote->total )->format(),
                    'url' => ns()->url( '/dashboard/devis/' . $quote->id ),
                ] ) );
        }

        if ( Gate::allows( 'hdental.read.delivery-notes' ) ) {
            $results = $results->concat( DeliveryNote::with( 'customer' )->where( 'code', 'like', $like )->latest()->limit( 4 )->get()
                ->map( fn( DeliveryNote $note ) => [
                    'type' => 'delivery',
                    'id' => $note->id,
                    'icon' => 'la-truck',
                    'title' => $note->code,
                    'subtitle' => $this->catalog->customerName( $note->customer ),
                    'meta' => ns()->currency->define( $note->total )->format(),
                    'url' => ns()->url( '/dashboard/bons-de-livraison/' . $note->id ),
                ] ) );
        }

        if ( Gate::allows( 'hdental.read.invoices' ) ) {
            $invoices = Invoice::with( 'order.customer' )->where( 'number', 'like', $like )->latest()->limit( 4 )->get();
            $orderMatches = Order::with( 'customer' )->where( 'code', 'like', $like )->latest()->limit( 3 )->get();

            $results = $results->concat( $invoices->map( fn( Invoice $invoice ) => [
                'type' => 'invoice',
                'id' => $invoice->order_id,
                'icon' => 'la-file-invoice',
                'title' => $invoice->number,
                'subtitle' => $this->catalog->customerName( $invoice->order?->customer ),
                'meta' => ns()->currency->define( (float) ( $invoice->order->total ?? 0 ) )->format(),
                'url' => ns()->url( '/dashboard/factures/' . $invoice->order_id ),
            ] ) )->concat( $orderMatches->reject( fn( $order ) => $invoices->pluck( 'order_id' )->contains( $order->id ) )->map( fn( Order $order ) => [
                'type' => 'invoice',
                'id' => $order->id,
                'icon' => 'la-receipt',
                'title' => 'Vente ' . $order->code,
                'subtitle' => $this->catalog->customerName( $order->customer ),
                'meta' => ns()->currency->define( (float) $order->total )->format(),
                'url' => ns()->url( '/dashboard/factures/' . $order->id ),
            ] ) );
        }

        return $results->values()->toArray();
    }
}
