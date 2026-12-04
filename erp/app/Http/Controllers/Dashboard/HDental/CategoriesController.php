<?php

namespace App\Http\Controllers\Dashboard\HDental;

use App\Exceptions\NotAllowedException;
use App\Http\Controllers\DashboardController;
use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Catégories de produits (familles dentaires).
 */
class CategoriesController extends DashboardController
{
    use Concerns;

    public function index()
    {
        $counts = Product::excludeVariations()->selectRaw( 'category_id, COUNT(*) as total' )->groupBy( 'category_id' )->pluck( 'total', 'category_id' );
        $categories = ProductCategory::orderBy( 'name' )->get();

        return $categories->map( fn( ProductCategory $category ) => [
            'id' => $category->id,
            'name' => $category->name,
            'description' => $category->description,
            'parent_id' => $category->parent_id,
            'parent' => $categories->firstWhere( 'id', $category->parent_id )?->name,
            'displays_on_pos' => (bool) $category->displays_on_pos,
            'products_count' => (int) ( $counts[ $category->id ] ?? 0 ),
        ] )->values();
    }

    /**
     * @return array<string, mixed>
     */
    protected function validated( Request $request, ?ProductCategory $category = null ): array
    {
        $data = $request->validate( [
            'name' => 'required|string|max:191',
            'description' => 'nullable|string|max:1000',
            'parent_id' => 'nullable|integer|exists:nexopos_products_categories,id',
            'displays_on_pos' => 'nullable|boolean',
        ], [ 'name.required' => __( 'Le nom de la catégorie est obligatoire.' ) ] );

        $duplicate = ProductCategory::where( 'name', $data[ 'name' ] )->when( $category, fn( $query ) => $query->where( 'id', '<>', $category->id ) )->exists();

        if ( $duplicate ) {
            throw new NotAllowedException( __( 'Une catégorie porte déjà ce nom.' ) );
        }

        if ( $category && ! empty( $data[ 'parent_id' ] ) && (int) $data[ 'parent_id' ] === $category->id ) {
            throw new NotAllowedException( __( 'Une catégorie ne peut pas être son propre parent.' ) );
        }

        return $data;
    }

    public function store( Request $request )
    {
        $data = $this->validated( $request );

        $category = new ProductCategory;
        $category->name = $data[ 'name' ];
        $category->description = $data[ 'description' ] ?? null;
        $category->parent_id = $data[ 'parent_id' ] ?? null;
        $category->displays_on_pos = $data[ 'displays_on_pos' ] ?? true;
        $category->author_id = Auth::id();
        $category->save();

        return $this->success( sprintf( __( 'Catégorie « %s » créée.' ), $category->name ), [ 'id' => $category->id ] );
    }

    public function update( Request $request, ProductCategory $category )
    {
        $data = $this->validated( $request, $category );

        $category->name = $data[ 'name' ];
        $category->description = $data[ 'description' ] ?? null;
        $category->parent_id = $data[ 'parent_id' ] ?? null;
        $category->displays_on_pos = $data[ 'displays_on_pos' ] ?? true;
        $category->save();

        return $this->success( __( 'Catégorie enregistrée.' ), [ 'id' => $category->id ] );
    }

    public function destroy( ProductCategory $category )
    {
        if ( Product::where( 'category_id', $category->id )->exists() ) {
            throw new NotAllowedException( __( 'Cette catégorie contient des produits : déplacez-les avant de la supprimer.' ) );
        }

        if ( ProductCategory::where( 'parent_id', $category->id )->exists() ) {
            throw new NotAllowedException( __( 'Cette catégorie a des sous-catégories.' ) );
        }

        $name = $category->name;
        $category->delete();

        return $this->success( sprintf( __( 'Catégorie « %s » supprimée.' ), $name ) );
    }
}
