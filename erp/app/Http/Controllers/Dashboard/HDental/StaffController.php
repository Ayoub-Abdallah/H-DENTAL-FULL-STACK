<?php

namespace App\Http\Controllers\Dashboard\HDental;

use App\Exceptions\NotAllowedException;
use App\Http\Controllers\DashboardController;
use App\Models\Order;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRoleRelation;
use App\Services\HDental\ActivityLogger;
use App\Services\UsersService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

/**
 * Utilisateurs de la plateforme (administrateurs et vendeurs) — hors clients.
 */
class StaffController extends DashboardController
{
    use Concerns;

    public function __construct(
        protected UsersService $users,
        protected ActivityLogger $logger,
    ) {
        // ...
    }

    /**
     * @return \Illuminate\Support\Collection<int, Role>
     */
    protected function staffRoles()
    {
        return Role::whereNotIn( 'namespace', [ Role::STORECUSTOMER, Role::USER ] )->orderBy( 'id' )->get();
    }

    public function index()
    {
        $roles = $this->staffRoles();
        $userIds = UserRoleRelation::whereIn( 'role_id', $roles->pluck( 'id' ) )->pluck( 'user_id' )->unique();
        $todaySales = Order::whereIn( 'author_id', $userIds )
            ->where( 'created_at', '>=', ns()->date->copy()->startOfDay()->toDateTimeString() )
            ->where( 'payment_status', '<>', Order::PAYMENT_VOID )
            ->selectRaw( 'author_id, COUNT(*) as total' )
            ->groupBy( 'author_id' )
            ->pluck( 'total', 'author_id' );

        return [
            'roles' => $roles->map( fn( Role $role ) => [ 'id' => $role->id, 'name' => __( $role->name ), 'namespace' => $role->namespace ] )->values(),
            'users' => User::whereIn( 'id', $userIds )->orderBy( 'username' )->get()->map( function ( User $user ) use ( $roles, $todaySales ) {
                $roleId = UserRoleRelation::where( 'user_id', $user->id )->whereIn( 'role_id', $roles->pluck( 'id' ) )->value( 'role_id' );
                $role = $roles->firstWhere( 'id', $roleId );

                return [
                    'id' => $user->id,
                    'username' => $user->username,
                    'first_name' => $user->first_name,
                    'last_name' => $user->last_name,
                    'name' => trim( ( $user->first_name ?? '' ) . ' ' . ( $user->last_name ?? '' ) ) ?: $user->username,
                    'email' => $user->email,
                    'active' => (bool) $user->active,
                    'role_id' => $roleId,
                    'role' => $role ? __( $role->name ) : '—',
                    'role_namespace' => $role?->namespace,
                    'is_me' => $user->id === Auth::id(),
                    'sales_today' => (int) ( $todaySales[ $user->id ] ?? 0 ),
                    'created_at' => $user->created_at ? Carbon::parse( $user->created_at )->toDateString() : null,
                ];
            } )->values(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function validated( Request $request, ?User $user = null ): array
    {
        return $request->validate( [
            'username' => [ 'required', 'string', 'min:3', 'max:60', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique( User::class, 'username' )->ignore( $user?->id ) ],
            'email' => [ 'required', 'email', 'max:191', Rule::unique( User::class, 'email' )->ignore( $user?->id ) ],
            'first_name' => 'nullable|string|max:120',
            'last_name' => 'nullable|string|max:120',
            'role_id' => [ 'required', 'integer', Rule::in( $this->staffRoles()->pluck( 'id' )->toArray() ) ],
            'active' => 'nullable|boolean',
            'password' => $user ? 'nullable|string|min:8|confirmed' : 'required|string|min:8|confirmed',
        ], [
            'username.required' => __( 'Le nom d\'utilisateur est obligatoire.' ),
            'username.regex' => __( 'Le nom d\'utilisateur ne peut contenir que des lettres, chiffres, points, tirets et soulignés.' ),
            'username.unique' => __( 'Ce nom d\'utilisateur est déjà utilisé.' ),
            'email.unique' => __( 'Cette adresse e-mail est déjà utilisée.' ),
            'email.required' => __( 'L\'adresse e-mail est obligatoire.' ),
            'password.required' => __( 'Le mot de passe est obligatoire.' ),
            'password.min' => __( 'Le mot de passe doit contenir au moins 8 caractères.' ),
            'password.confirmed' => __( 'Les deux mots de passe ne correspondent pas.' ),
            'role_id.required' => __( 'Choisissez un rôle.' ),
        ] );
    }

    public function store( Request $request )
    {
        $data = $this->validated( $request );

        $user = DB::transaction( function () use ( $data ) {
            $user = new User;
            $user->username = $data[ 'username' ];
            $user->email = $data[ 'email' ];
            $user->first_name = $data[ 'first_name' ] ?? null;
            $user->last_name = $data[ 'last_name' ] ?? null;
            $user->password = Hash::make( $data[ 'password' ] );
            $user->active = $data[ 'active' ] ?? true;
            $user->author_id = Auth::id();
            $user->save();

            $this->users->setUserRole( $user, [ (int) $data[ 'role_id' ] ] );
            $this->users->createAttribute( $user );

            return $user;
        } );

        $this->logger->log( 'created', 'users', sprintf( __( 'Utilisateur %s créé' ), $user->username ), $user, $user->username );

        return $this->success( sprintf( __( 'Utilisateur « %s » créé.' ), $user->username ), [ 'id' => $user->id ] );
    }

    public function update( Request $request, User $user )
    {
        $data = $this->validated( $request, $user );

        if ( $user->id === Auth::id() ) {
            if ( isset( $data[ 'active' ] ) && ! $data[ 'active' ] ) {
                throw new NotAllowedException( __( 'Vous ne pouvez pas désactiver votre propre compte.' ) );
            }

            $currentAdmin = UserRoleRelation::where( 'user_id', $user->id )->whereIn( 'role_id', Role::whereIn( 'namespace', [ Role::ADMIN ] )->pluck( 'id' ) )->exists();
            $newRole = Role::find( (int) $data[ 'role_id' ] );

            if ( $currentAdmin && $newRole?->namespace !== Role::ADMIN ) {
                throw new NotAllowedException( __( 'Vous ne pouvez pas retirer votre propre rôle d\'administrateur.' ) );
            }
        }

        DB::transaction( function () use ( $user, $data ) {
            $user->username = $data[ 'username' ];
            $user->email = $data[ 'email' ];
            $user->first_name = $data[ 'first_name' ] ?? null;
            $user->last_name = $data[ 'last_name' ] ?? null;
            $user->active = $data[ 'active' ] ?? $user->active;

            if ( ! empty( $data[ 'password' ] ) ) {
                $user->password = Hash::make( $data[ 'password' ] );
            }

            $user->save();

            $customerRoles = Role::whereIn( 'namespace', [ Role::STORECUSTOMER ] )->pluck( 'id' );
            $keep = UserRoleRelation::where( 'user_id', $user->id )->whereIn( 'role_id', $customerRoles )->pluck( 'role_id' )->toArray();
            $this->users->setUserRole( $user, array_merge( $keep, [ (int) $data[ 'role_id' ] ] ) );
        } );

        $this->logger->log( 'updated', 'users', sprintf( __( 'Utilisateur %s modifié' ), $user->username ), $user, $user->username );

        return $this->success( __( 'Utilisateur enregistré.' ) );
    }

    public function toggle( User $user )
    {
        if ( $user->id === Auth::id() ) {
            throw new NotAllowedException( __( 'Vous ne pouvez pas désactiver votre propre compte.' ) );
        }

        $user->active = ! $user->active;
        $user->save();

        $this->logger->log( $user->active ? 'activated' : 'deactivated', 'users', sprintf( $user->active ? __( 'Utilisateur %s réactivé' ) : __( 'Utilisateur %s désactivé' ), $user->username ), $user, $user->username );

        return $this->success( $user->active ? __( 'Compte réactivé.' ) : __( 'Compte désactivé : l\'utilisateur ne peut plus se connecter.' ), [ 'active' => (bool) $user->active ] );
    }
}
