<?php

namespace App\Http\Controllers\Dashboard\HDental;

use App\Exceptions\NotAllowedException;
use App\Http\Controllers\DashboardController;
use App\Models\HDental\Brand;
use App\Services\HDental\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BrandsController extends DashboardController
{
    use Concerns;

    public function __construct( protected ActivityLogger $logger )
    {
        // ...
    }

    public function index( Request $request )
    {
        $search = trim( (string) $request->query( 'search', '' ) );

        return Brand::withCount( 'products' )
            ->when( $search !== '', fn( $q ) => $q->where( 'name', 'like', "%{$search}%" ) )
            ->orderBy( 'name' )
            ->get();
    }

    public function store( Request $request )
    {
        $data = $request->validate( [
            'name' => 'required|string|max:120|unique:hdental_brands,name',
            'country' => 'nullable|string|max:80',
            'description' => 'nullable|string',
        ], [ 'name.unique' => __( 'Cette marque existe déjà.' ), 'name.required' => __( 'Le nom de la marque est obligatoire.' ) ] );

        $brand = Brand::create( array_merge( $data, [ 'author_id' => auth()->id() ] ) );
        $this->logger->log( 'created', 'products', sprintf( __( 'Marque « %s » créée' ), $brand->name ), $brand );

        return $this->success( __( 'Marque enregistrée.' ), [ 'id' => $brand->id ] );
    }

    public function update( Request $request, Brand $brand )
    {
        $data = $request->validate( [
            'name' => [ 'required', 'string', 'max:120', Rule::unique( 'hdental_brands', 'name' )->ignore( $brand->id ) ],
            'country' => 'nullable|string|max:80',
            'description' => 'nullable|string',
        ], [ 'name.unique' => __( 'Cette marque existe déjà.' ) ] );

        $brand->update( $data );
        $this->logger->log( 'updated', 'products', sprintf( __( 'Marque « %s » modifiée' ), $brand->name ), $brand );

        return $this->success( __( 'Marque mise à jour.' ) );
    }

    public function destroy( Brand $brand )
    {
        if ( $brand->products()->exists() ) {
            throw new NotAllowedException( __( 'Cette marque est utilisée par des produits.' ) );
        }

        $this->logger->log( 'deleted', 'products', sprintf( __( 'Marque « %s » supprimée' ), $brand->name ), $brand );
        $brand->delete();

        return $this->success( __( 'Marque supprimée.' ) );
    }
}
