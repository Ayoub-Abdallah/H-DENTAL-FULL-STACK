<?php

namespace App\Http\Controllers\Dashboard\HDental;

use App\Exceptions\NotAllowedException;
use App\Http\Controllers\DashboardController;
use App\Models\Product;
use App\Models\ProductUnitQuantity;
use App\Models\Unit;
use App\Models\UnitGroup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Unités de vente (boîte, flacon, seringue…) regroupées par groupe d'unités.
 */
class UnitsController extends DashboardController
{
    use Concerns;

    public function index()
    {
        $usage = ProductUnitQuantity::selectRaw( 'unit_id, COUNT(DISTINCT product_id) as total' )->groupBy( 'unit_id' )->pluck( 'total', 'unit_id' );
        $groupUsage = Product::selectRaw( 'unit_group, COUNT(*) as total' )->groupBy( 'unit_group' )->pluck( 'total', 'unit_group' );

        return UnitGroup::with( [ 'units' => fn( $query ) => $query->orderByDesc( 'base_unit' )->orderBy( 'value' ) ] )->orderBy( 'name' )->get()->map( fn( UnitGroup $group ) => [
            'id' => $group->id,
            'name' => $group->name,
            'description' => $group->description,
            'products_count' => (int) ( $groupUsage[ $group->id ] ?? 0 ),
            'units' => $group->units->map( fn( Unit $unit ) => [
                'id' => $unit->id,
                'name' => $unit->name,
                'identifier' => $unit->identifier,
                'value' => (float) $unit->value,
                'base_unit' => (bool) $unit->base_unit,
                'description' => $unit->description,
                'products_count' => (int) ( $usage[ $unit->id ] ?? 0 ),
            ] )->values(),
        ] );
    }

    public function storeGroup( Request $request )
    {
        $data = $request->validate( [ 'name' => 'required|string|max:120', 'description' => 'nullable|string|max:500' ], [ 'name.required' => __( 'Le nom du groupe est obligatoire.' ) ] );

        $group = new UnitGroup;
        $group->name = $data[ 'name' ];
        $group->description = $data[ 'description' ] ?? null;
        $group->author_id = Auth::id();
        $group->save();

        return $this->success( __( 'Groupe d\'unités créé.' ), [ 'id' => $group->id ] );
    }

    public function updateGroup( Request $request, UnitGroup $group )
    {
        $data = $request->validate( [ 'name' => 'required|string|max:120', 'description' => 'nullable|string|max:500' ], [ 'name.required' => __( 'Le nom du groupe est obligatoire.' ) ] );

        $group->name = $data[ 'name' ];
        $group->description = $data[ 'description' ] ?? null;
        $group->save();

        return $this->success( __( 'Groupe d\'unités enregistré.' ) );
    }

    public function destroyGroup( UnitGroup $group )
    {
        if ( Unit::where( 'group_id', $group->id )->exists() ) {
            throw new NotAllowedException( __( 'Supprimez d\'abord les unités de ce groupe.' ) );
        }

        $group->delete();

        return $this->success( __( 'Groupe d\'unités supprimé.' ) );
    }

    /**
     * @return array<string, mixed>
     */
    protected function validated( Request $request, ?Unit $unit = null ): array
    {
        $data = $request->validate( [
            'name' => 'required|string|max:120',
            'group_id' => 'required|integer|exists:nexopos_units_groups,id',
            'value' => 'required|numeric|gt:0',
            'base_unit' => 'nullable|boolean',
            'description' => 'nullable|string|max:500',
        ], [
            'name.required' => __( 'Le nom de l\'unité est obligatoire.' ),
            'value.gt' => __( 'La valeur doit être supérieure à zéro.' ),
        ] );

        if ( ! empty( $data[ 'base_unit' ] ) && Unit::where( 'group_id', $data[ 'group_id' ] )->where( 'base_unit', true )->when( $unit, fn( $query ) => $query->where( 'id', '<>', $unit->id ) )->exists() ) {
            throw new NotAllowedException( __( 'Ce groupe a déjà une unité de base.' ) );
        }

        return $data;
    }

    public function storeUnit( Request $request )
    {
        $data = $this->validated( $request );

        $unit = new Unit;
        $unit->name = $data[ 'name' ];
        $unit->group_id = $data[ 'group_id' ];
        $unit->value = $data[ 'value' ];
        $unit->base_unit = ! empty( $data[ 'base_unit' ] );
        $unit->description = $data[ 'description' ] ?? null;
        $unit->identifier = $this->identifier( $data[ 'name' ] );
        $unit->author_id = Auth::id();
        $unit->save();

        return $this->success( sprintf( __( 'Unité « %s » créée.' ), $unit->name ), [ 'id' => $unit->id ] );
    }

    public function updateUnit( Request $request, Unit $unit )
    {
        $data = $this->validated( $request, $unit );

        if ( (int) $data[ 'group_id' ] !== (int) $unit->group_id && ProductUnitQuantity::where( 'unit_id', $unit->id )->exists() ) {
            throw new NotAllowedException( __( 'Cette unité est utilisée par des produits : son groupe ne peut pas changer.' ) );
        }

        $unit->name = $data[ 'name' ];
        $unit->group_id = $data[ 'group_id' ];
        $unit->value = $data[ 'value' ];
        $unit->base_unit = ! empty( $data[ 'base_unit' ] );
        $unit->description = $data[ 'description' ] ?? null;
        $unit->save();

        return $this->success( __( 'Unité enregistrée.' ) );
    }

    public function destroyUnit( Unit $unit )
    {
        if ( ProductUnitQuantity::where( 'unit_id', $unit->id )->exists() ) {
            throw new NotAllowedException( __( 'Cette unité est utilisée par des produits : elle ne peut pas être supprimée.' ) );
        }

        $unit->delete();

        return $this->success( __( 'Unité supprimée.' ) );
    }

    protected function identifier( string $name ): string
    {
        $base = Str::slug( $name ) ?: 'unite';
        $identifier = $base;
        $index = 2;

        while ( Unit::where( 'identifier', $identifier )->exists() ) {
            $identifier = $base . '-' . $index++;
        }

        return $identifier;
    }
}
