<?php

namespace App\Http\Controllers\Dashboard\HDental;

use App\Exceptions\NotAllowedException;
use App\Http\Controllers\DashboardController;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Services\HDental\ActivityLogger;
use App\Services\HDental\FactoryResetService;
use App\Services\HDental\ImportService;
use App\Services\HDental\ProductAdminService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;

/**
 * Import Excel, actions on several products at once, factory reset.
 */
class ToolsController extends DashboardController
{
    use Concerns;

    public function __construct(
        protected ImportService $imports,
        protected ProductAdminService $products,
        protected FactoryResetService $reset,
        protected ActivityLogger $logger,
    ) {
        // ...
    }

    /**
     * Permission needed to import each list.
     */
    protected function assertCanImport( string $type ): void
    {
        $permission = [
            'products' => 'nexopos.create.products',
            'categories' => 'nexopos.create.categories',
            'customers' => 'nexopos.create.customers',
            'providers' => 'nexopos.create.providers',
        ][ $type ] ?? null;

        if ( $permission === null ) {
            throw new NotAllowedException( __( 'Type d\'import inconnu.' ) );
        }

        if ( ! Gate::allows( $permission ) ) {
            throw new NotAllowedException( __( 'Vous n\'avez pas le droit d\'importer cette liste.' ) );
        }
    }

    public function importTemplate( string $type )
    {
        $this->assertCanImport( $type );
        $file = $this->imports->template( $type );

        return response()->download( $file, basename( $file ), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ] )->deleteFileAfterSend( true );
    }

    public function importAnalyze( Request $request, string $type )
    {
        $this->assertCanImport( $type );

        $request->validate( [
            'file' => 'required|file|max:40960',
            'images' => 'nullable|file|max:204800',
        ], [
            'file.required' => __( 'Choisissez le fichier Excel à importer.' ),
            'file.max' => __( 'Le fichier Excel ne doit pas dépasser 40 Mo.' ),
            'images.max' => __( 'Le ZIP de photos ne doit pas dépasser 200 Mo.' ),
        ] );

        return $this->imports->analyze( $type, $request->file( 'file' ), $request->file( 'images' ) );
    }

    public function importRun( Request $request, string $type )
    {
        $this->assertCanImport( $type );
        $request->validate( [ 'token' => 'required|string|max:64' ] );

        $result = $this->imports->import( (string) $request->input( 'token' ) );

        return $this->success( sprintf( __( 'Import terminé : %d créé(s), %d mis à jour.' ), $result[ 'created' ], $result[ 'updated' ] ), $result );
    }

    /**
     * Same action on several products: activate, deactivate, change the category, delete (products with sales
     * or purchases are archived, as one by one).
     */
    public function productsBulk( Request $request )
    {
        $request->validate( [
            'ids' => 'required|array|min:1|max:1000',
            'ids.*' => 'integer',
            'action' => 'required|in:activate,deactivate,category,delete',
            'category_id' => 'required_if:action,category|nullable|integer',
        ], [
            'ids.required' => __( 'Sélectionnez au moins un produit.' ),
        ] );

        $action = $request->input( 'action' );
        $permission = $action === 'delete' ? 'nexopos.delete.products' : 'nexopos.update.products';

        if ( ! Gate::allows( $permission ) ) {
            throw new NotAllowedException( __( 'Vous n\'avez pas le droit de faire cette action sur les produits.' ) );
        }

        $products = Product::whereIn( 'id', $request->input( 'ids' ) )->get();
        $result = [ 'updated' => 0, 'deleted' => 0, 'archived' => 0 ];

        if ( $action === 'category' ) {
            $category = ProductCategory::find( (int) $request->input( 'category_id' ) );

            if ( ! $category ) {
                throw new NotAllowedException( __( 'Catégorie introuvable.' ) );
            }
        }

        foreach ( $products as $product ) {
            switch ( $action ) {
                case 'activate':
                case 'deactivate':
                    $product->status = $action === 'activate' ? 'available' : 'unavailable';
                    $product->save();
                    $result[ 'updated' ]++;
                    break;
                case 'category':
                    $product->category_id = $category->id;
                    $product->save();
                    $result[ 'updated' ]++;
                    break;
                case 'delete':
                    $outcome = $this->products->delete( $product );
                    $result[ $outcome === 'archived' ? 'archived' : 'deleted' ]++;
                    break;
            }
        }

        if ( $action !== 'delete' ) {
            $labels = [ 'activate' => 'activés', 'deactivate' => 'désactivés', 'category' => 'déplacés vers « ' . ( $category->name ?? '' ) . ' »' ];
            $this->logger->log( 'updated', 'products', sprintf( __( '%d produit(s) %s' ), $result[ 'updated' ], $labels[ $action ] ) );
            $message = sprintf( __( '%d produit(s) %s.' ), $result[ 'updated' ], $labels[ $action ] );
        } else {
            $message = sprintf( __( '%d produit(s) supprimé(s), %d archivé(s) (ils ont des ventes ou des achats).' ), $result[ 'deleted' ], $result[ 'archived' ] );
        }

        return $this->success( $message, $result );
    }

    // ------------------------------------------------------------------ factory reset

    public function resetOptions()
    {
        $this->assertAdmin();

        return $this->reset->overview();
    }

    public function resetRun( Request $request )
    {
        $this->assertAdmin();

        $request->validate( [
            'groups' => 'required|array|min:1',
            'groups.*' => 'string',
            'password' => 'required|string',
            'confirmation' => 'required|string',
            'reset_numbering' => 'nullable|boolean',
        ], [
            'groups.required' => __( 'Choisissez au moins un élément à effacer.' ),
            'password.required' => __( 'Tapez votre mot de passe pour confirmer.' ),
        ] );

        if ( ! Hash::check( (string) $request->input( 'password' ), (string) Auth::user()->password ) ) {
            throw new NotAllowedException( __( 'Mot de passe incorrect.' ) );
        }

        if ( mb_strtoupper( trim( (string) $request->input( 'confirmation' ) ) ) !== 'EFFACER' ) {
            throw new NotAllowedException( __( 'Tapez EFFACER pour confirmer.' ) );
        }

        $result = $this->reset->run( $request->input( 'groups' ), $request->boolean( 'reset_numbering' ) );

        return $this->success( __( 'Réinitialisation terminée.' ), $result );
    }

    protected function assertAdmin(): void
    {
        if ( ! Auth::user()?->hasRoles( [ \App\Models\Role::ADMIN ] ) ) {
            throw new NotAllowedException( __( 'Seul un administrateur peut réinitialiser le POS.' ) );
        }
    }
}
