<?php

namespace App\Http\Controllers\Dashboard\HDental;

use App\Http\Controllers\DashboardController;
use App\Models\Role;
use App\Services\HDental\ActivityLogger;
use App\Services\HDental\RolePermissionService;
use Illuminate\Http\Request;

/**
 * Roles & permissions: one grid of rights per role.
 */
class RolesController extends DashboardController
{
    use Concerns;

    public function __construct( protected RolePermissionService $roles, protected ActivityLogger $logger )
    {
        // ...
    }

    public function index()
    {
        return [
            'roles' => $this->roles->roles(),
            'groups' => $this->roles->matrix(),
            'can' => [
                'create' => ns()->allowedTo( 'create.roles' ),
                'update' => ns()->allowedTo( 'update.roles' ),
                'delete' => ns()->allowedTo( 'delete.roles' ),
            ],
        ];
    }

    public function store( Request $request )
    {
        $data = $request->validate( [
            'name' => 'required|string|min:2|max:60',
            'description' => 'nullable|string|max:255',
            'copy_from' => 'nullable|integer',
        ], [ 'name.required' => __( 'Donnez un nom au rôle.' ) ] );

        $source = ! empty( $data[ 'copy_from' ] ) ? Role::with( 'permissions' )->find( $data[ 'copy_from' ] ) : null;
        $role = $this->roles->create( $data[ 'name' ], $data[ 'description' ] ?? null, $source ? $source->permissions->pluck( 'namespace' )->toArray() : [] );
        $this->logger->log( 'created', 'roles', sprintf( __( 'Rôle « %s » créé' ), $role->name ), $role, $role->name );

        return $this->success( sprintf( __( 'Rôle « %s » créé.' ), $role->name ), [ 'id' => $role->id ] );
    }

    public function update( Request $request, Role $role )
    {
        $data = $request->validate( [
            'name' => 'required|string|min:2|max:60',
            'description' => 'nullable|string|max:255',
        ], [ 'name.required' => __( 'Donnez un nom au rôle.' ) ] );

        $this->roles->rename( $role, $data[ 'name' ], $data[ 'description' ] ?? null );
        $this->logger->log( 'updated', 'roles', sprintf( __( 'Rôle « %s » renommé' ), $role->name ), $role, $role->name );

        return $this->success( __( 'Rôle enregistré.' ) );
    }

    public function permissions( Request $request, Role $role )
    {
        $data = $request->validate( [
            'permissions' => 'present|array',
            'permissions.*' => 'string|max:191',
        ] );

        $result = $this->roles->sync( $role, $data[ 'permissions' ] );
        $this->logger->log( 'updated', 'roles', sprintf( __( 'Droits du rôle « %s » modifiés (%d ajouté(s), %d retiré(s))' ), $role->name, $result[ 'added' ], $result[ 'removed' ] ), $role, $role->name );

        return $this->success( sprintf( __( 'Droits du rôle « %s » enregistrés.' ), $role->name ), $result );
    }

    public function destroy( Role $role )
    {
        $name = $role->name;
        $this->roles->delete( $role );
        $this->logger->log( 'deleted', 'roles', sprintf( __( 'Rôle « %s » supprimé' ), $name ) );

        return $this->success( sprintf( __( 'Rôle « %s » supprimé.' ), $name ) );
    }
}
