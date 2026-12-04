<?php

namespace App\Providers;

use App\Classes\Hook;
use App\Events\AfterSuccessfulLoginEvent;
use App\Events\CustomerAfterCreatedEvent;
use App\Events\OrderAfterCreatedEvent;
use App\Events\OrderPaymentAfterCreatedEvent;
use App\Events\OrderVoidedEvent;
use App\Events\ProcurementAfterCreateEvent;
use App\Events\ProductAfterCreatedEvent;
use App\Events\ProductAfterUpdatedEvent;
use App\Models\HDental\Brand;
use App\Models\HDental\Invoice;
use App\Models\Order;
use App\Services\HDental\ActivityLogger;
use App\Services\HDental\CatalogService;
use App\Services\HDental\CompanyService;
use App\Services\HDental\InvoiceService;
use App\Services\HDental\SequenceService;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Throwable;

/**
 * H Dental Products — wiring of the business layer into NexoPOS:
 * product brand field, receipt numbering of every payment and the
 * operations history (historique des opérations).
 */
class HDentalServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton( CompanyService::class );
        $this->app->singleton( SequenceService::class );
        $this->app->singleton( ActivityLogger::class );
    }

    public function boot(): void
    {
        Hook::addFilter( 'ns-products-crud-form', [ $this, 'injectBrandField' ], 20, 2 );

        Event::listen( OrderPaymentAfterCreatedEvent::class, function ( OrderPaymentAfterCreatedEvent $event ) {
            try {
                app( InvoiceService::class )->saveDetails( $event->orderPayment );
            } catch ( Throwable $exception ) {
                report( $exception );
            }
        } );

        Event::listen( OrderAfterCreatedEvent::class, function ( OrderAfterCreatedEvent $event ) {
            $order = $event->order;

            /**
             * Invoices log their own creation with their legal number.
             */
            if ( Invoice::where( 'order_id', $order->id )->exists() || request()?->is( 'api/hdental/*' ) ) {
                return;
            }

            app( ActivityLogger::class )->log( 'created', 'sales', sprintf(
                __( 'Vente %s enregistrée (%s) pour %s' ),
                $order->code,
                ns()->currency->define( (float) $order->total )->format(),
                app( CatalogService::class )->customerName( $order->customer )
            ), $order, $order->code );
        } );

        Event::listen( OrderVoidedEvent::class, fn( OrderVoidedEvent $event ) => app( ActivityLogger::class )->log(
            'cancelled',
            'sales',
            sprintf( __( 'Vente %s annulée' ), $event->order->code ),
            $event->order,
            $event->order->code
        ) );

        Event::listen( ProductAfterCreatedEvent::class, fn( ProductAfterCreatedEvent $event ) => app( ActivityLogger::class )->log(
            'created',
            'products',
            sprintf( __( 'Produit « %s » créé' ), $event->product->name ),
            $event->product,
            $event->product->name
        ) );

        Event::listen( ProductAfterUpdatedEvent::class, fn( ProductAfterUpdatedEvent $event ) => app( ActivityLogger::class )->log(
            'updated',
            'products',
            sprintf( __( 'Produit « %s » modifié' ), $event->product->name ),
            $event->product,
            $event->product->name
        ) );

        Event::listen( CustomerAfterCreatedEvent::class, fn( CustomerAfterCreatedEvent $event ) => app( ActivityLogger::class )->log(
            'created',
            'customers',
            sprintf( __( 'Client « %s » créé' ), app( CatalogService::class )->customerName( $event->customer ) ),
            $event->customer,
            app( CatalogService::class )->customerName( $event->customer )
        ) );

        Event::listen( ProcurementAfterCreateEvent::class, fn( ProcurementAfterCreateEvent $event ) => app( ActivityLogger::class )->log(
            'created',
            'stock',
            sprintf( __( 'Approvisionnement « %s » enregistré' ), $event->procurement->name ),
            $event->procurement,
            $event->procurement->name
        ) );

        Event::listen( AfterSuccessfulLoginEvent::class, fn( AfterSuccessfulLoginEvent $event ) => app( ActivityLogger::class )->log(
            'login',
            'security',
            sprintf( __( 'Connexion de %s' ), $event->user->username ),
            $event->user,
            $event->user->username
        ) );
    }

    /**
     * Adds the "Marque" select right after the category of the product form.
     *
     * @param  array<string, mixed> $form
     * @return array<string, mixed>
     */
    public function injectBrandField( array $form, $entry = null ): array
    {
        $field = [
            'type' => 'select',
            'name' => 'brand_id',
            'label' => __( 'Marque' ),
            'description' => __( 'Fabricant ou marque du produit (3M, Dentsply Sirona, GC, Septodont...).' ),
            'options' => collect( [ [ 'label' => __( 'Aucune marque' ), 'value' => '' ] ] )
                ->concat( Brand::orderBy( 'name' )->get()->map( fn( Brand $brand ) => [ 'label' => $brand->name, 'value' => $brand->id ] ) )
                ->values()
                ->toArray(),
            'validation' => '',
            'value' => $entry->brand_id ?? '',
        ];

        foreach ( $form[ 'variations' ] ?? [] as $index => $variation ) {
            if ( ! isset( $variation[ 'tabs' ][ 'identification' ][ 'fields' ] ) ) {
                continue;
            }

            $fields = $variation[ 'tabs' ][ 'identification' ][ 'fields' ];

            if ( collect( $fields )->contains( fn( $f ) => ( $f[ 'name' ] ?? null ) === 'brand_id' ) ) {
                continue;
            }

            $position = collect( $fields )->search( fn( $f ) => ( $f[ 'name' ] ?? null ) === 'category_id' );
            array_splice( $fields, $position === false ? 0 : $position + 1, 0, [ $field ] );

            $form[ 'variations' ][ $index ][ 'tabs' ][ 'identification' ][ 'fields' ] = $fields;
        }

        return $form;
    }
}
