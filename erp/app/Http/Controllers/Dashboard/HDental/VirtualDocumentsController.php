<?php

namespace App\Http\Controllers\Dashboard\HDental;

use App\Http\Controllers\DashboardController;
use App\Models\HDental\CustomerProfile;
use App\Models\HDental\VirtualDocument;
use App\Services\HDental\CatalogService;
use App\Services\HDental\CompanyService;
use App\Services\HDental\DocumentCalculator;
use App\Services\HDental\PdfService;
use App\Services\HDental\VirtualDocumentService;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Édition virtuelle: BL and factures of the red staff app (no stock, sale or payment).
 */
class VirtualDocumentsController extends DashboardController
{
    use Concerns;

    public function __construct(
        protected VirtualDocumentService $documents,
        protected CatalogService $catalog,
        protected PdfService $pdf,
        protected DocumentCalculator $calculator,
        protected CompanyService $company,
    ) {
        // ...
    }

    /**
     * @return array<string, mixed>
     */
    protected function summary( VirtualDocument $document ): array
    {
        return [
            'id' => $document->id,
            'type' => $document->type,
            'number' => $document->number,
            'status' => $document->status,
            'customer' => [ 'id' => $document->customer_id, 'name' => $this->catalog->customerName( $document->customer ) ],
            'issue_date' => optional( $document->issue_date )->toDateString(),
            'due_date' => optional( $document->due_date )->toDateString(),
            'total' => (float) $document->total,
            'tax_rate' => (float) $document->tax_rate,
            'paid' => (float) $document->paid,
            'items_count' => $document->items_count ?? $document->items()->count(),
            'author' => $document->author->username ?? null,
            'created_at' => optional( $document->created_at )->toDateTimeString(),
        ];
    }

    public function index( Request $request )
    {
        $query = VirtualDocument::with( [ 'customer', 'author' ] )->withCount( 'items' );

        if ( in_array( $request->query( 'type' ), [ VirtualDocument::TYPE_INVOICE, VirtualDocument::TYPE_DELIVERY ], true ) ) {
            $query->where( 'type', $request->query( 'type' ) );
        }

        if ( $search = trim( (string) $request->query( 'search' ) ) ) {
            $query->where( function ( $q ) use ( $search ) {
                $q->where( 'number', 'like', "%{$search}%" )
                    ->orWhereHas( 'customer', fn( $c ) => $c->where( 'first_name', 'like', "%{$search}%" )->orWhere( 'last_name', 'like', "%{$search}%" ) );
            } );
        }

        if ( $from = $request->query( 'from' ) ) {
            $query->where( 'issue_date', '>=', Carbon::parse( $from )->toDateString() );
        }

        if ( $to = $request->query( 'to' ) ) {
            $query->where( 'issue_date', '<=', Carbon::parse( $to )->toDateString() );
        }

        $paginator = $query->orderByDesc( 'issue_date' )->orderByDesc( 'id' )->paginate( 25 );

        return [
            'data' => collect( $paginator->items() )->map( fn( $document ) => $this->summary( $document ) ),
            'meta' => [
                'total' => $paginator->total(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
            ],
            'counts' => [
                'invoice' => VirtualDocument::where( 'type', VirtualDocument::TYPE_INVOICE )->count(),
                'delivery' => VirtualDocument::where( 'type', VirtualDocument::TYPE_DELIVERY )->count(),
            ],
        ];
    }

    public function show( VirtualDocument $document )
    {
        $document->load( [ 'items', 'customer', 'author' ] );

        return array_merge( $this->summary( $document ), [
            'customer' => [
                'id' => $document->customer_id,
                'name' => $this->catalog->customerName( $document->customer ),
                'phone' => $document->customer->phone ?? null,
                'email' => $document->customer->email ?? null,
            ],
            'delivery_address' => $document->delivery_address,
            'recipient_name' => $document->recipient_name,
            'driver_name' => $document->driver_name,
            'discount_type' => $document->discount_type,
            'discount_value' => (float) $document->discount_value,
            'totals' => $this->documents->totals( $document ),
            'notes' => $document->notes,
            'items' => $document->items->map( fn( $item ) => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'unit_id' => $item->unit_id,
                'unit_quantity_id' => $item->unit_quantity_id,
                'name' => $item->name,
                'sku' => $item->sku,
                'unit_name' => $item->unit_name,
                'quantity' => (float) $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'discount_percentage' => (float) $item->discount_percentage,
                'total' => (float) $item->total,
            ] ),
        ] );
    }

    protected function validated( Request $request ): array
    {
        return $request->validate( [
            'type' => 'nullable|in:invoice,delivery',
            'customer_id' => 'required|integer',
            'issue_date' => 'nullable|date',
            'due_date' => 'nullable|date',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|integer',
            'items.*.quantity' => 'required|numeric|gt:0',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.discount_percentage' => 'nullable|numeric|min:0|max:100',
            'discount_type' => 'nullable|in:percentage,flat',
            'discount_value' => 'nullable|numeric|min:0',
            'apply_tva' => 'nullable|boolean',
            'paid' => 'nullable|numeric|min:0',
        ], [
            'customer_id.required' => __( 'Veuillez sélectionner un client.' ),
            'items.required' => __( 'Ajoutez au moins un produit.' ),
            'items.*.product_id.required' => __( 'Chaque ligne doit être liée à un produit du catalogue.' ),
        ] ) + $request->only( [ 'delivery_address', 'recipient_name', 'driver_name', 'notes' ] );
    }

    public function store( Request $request )
    {
        $document = $this->documents->save( $this->validated( $request ) );

        return $this->success( sprintf( __( '%s %s enregistré(e).' ), $document->type === VirtualDocument::TYPE_DELIVERY ? 'BL virtuel' : 'Facture virtuelle', $document->number ), [ 'id' => $document->id, 'number' => $document->number ] );
    }

    public function update( Request $request, VirtualDocument $document )
    {
        $document = $this->documents->save( $this->validated( $request ), $document );

        return $this->success( sprintf( __( '%s enregistré(e).' ), $document->number ), [ 'id' => $document->id, 'number' => $document->number ] );
    }

    public function destroy( VirtualDocument $document )
    {
        $this->documents->cancel( $document );

        return $this->success( sprintf( __( '%s annulé(e).' ), $document->number ) );
    }

    /**
     * Same PDF template as the real factures and BL.
     */
    public function pdf( Request $request, VirtualDocument $document )
    {
        $document->load( [ 'items.product', 'customer', 'author' ] );
        $profile = CustomerProfile::where( 'customer_id', $document->customer_id )->first();
        $customer = [
            'name' => $this->catalog->customerName( $document->customer ),
            'company_name' => $profile->company_name ?? null,
            'address' => $document->delivery_address ?: ( $profile->address ?? null ),
            'city' => $profile->city ?? null,
            'phone' => $document->customer->phone ?? null,
            'email' => $document->customer->email ?? null,
            'rc' => $profile->rc ?? null,
            'nif' => $profile->nif ?? null,
            'nis' => $profile->nis ?? null,
            'ai' => $profile->ai ?? null,
        ];
        $isDelivery = $document->type === VirtualDocument::TYPE_DELIVERY;
        $totals = $this->documents->totals( $document );

        if ( ! $isDelivery ) {
            $totals[ 'paid' ] = (float) $document->paid;
            $totals[ 'due' ] = max( 0, (float) $document->total - (float) $document->paid );
        }

        $status = $document->status === VirtualDocument::STATUS_CANCELLED
            ? [ 'label' => 'Annulée', 'color' => 'red' ]
            : ( $isDelivery ? [ 'label' => 'Livrée', 'color' => 'green' ] : ( $document->paid + 0.009 >= $document->total ? [ 'label' => 'Payée', 'color' => 'green' ] : [ 'label' => 'Émise', 'color' => '' ] ) );

        return $this->pdf->render( 'pages.dashboard.hdental.pdf.virtual', [
            'documentTitle' => $isDelivery ? 'BON DE LIVRAISON' : 'FACTURE',
            'documentNumber' => $document->number,
            'documentMeta' => array_filter( [
                'Date' => Carbon::parse( $document->issue_date )->format( 'd/m/Y' ),
                'Échéance' => $document->due_date ? Carbon::parse( $document->due_date )->format( 'd/m/Y' ) : null,
            ] ),
            'documentStatus' => $status,
            'document' => $document,
            'isDelivery' => $isDelivery,
            'customer' => $customer,
            'totals' => $totals,
            'showPrices' => ! $request->boolean( 'sans_prix' ),
            'terms' => $isDelivery ? $this->company->get( 'hd_delivery_terms' ) : $this->company->get( 'hd_invoice_terms' ),
            'amountWords' => $this->calculator->amountInWords( (float) $document->total ),
        ], ( $isDelivery ? 'BL-' : 'Facture-' ) . $document->number . '.pdf', $request->boolean( 'download' ) );
    }
}
