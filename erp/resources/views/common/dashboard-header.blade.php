<?php
use Illuminate\Support\Facades\Gate;

$hdUser         =   Auth::user();
$hdDisplayName  =   trim( ( $hdUser->first_name ?? '' ) . ' ' . ( $hdUser->last_name ?? '' ) ) ?: ucfirst( $hdUser->username );
$hdRole         =   $hdUser->roles()->first();
$hdRoleLabel    =   $hdRole ? __( $hdRole->name ) : __( 'Utilisateur' );
$hdAvatar       =   $hdUser->attribute && $hdUser->attribute->avatar_link ? $hdUser->attribute->avatar_link : null;
$hdInitials     =   mb_strtoupper( mb_substr( $hdDisplayName, 0, 1 ) );
?>
<header id="dashboard-header" class="hd-header">
    <button type="button" @click="toggleSideMenu()" aria-label="{{ __( 'Afficher ou réduire le menu (Ctrl+B)' ) }}" title="{{ __( 'Menu (Ctrl+B)' ) }}" class="hd-icon-btn hd-menu-toggle">
        <i class="las la-bars"></i>
    </button>
    <div class="hd-header-search">
        <hd-global-search placeholder="{{ __( 'Rechercher un produit, client, document…' ) }}"></hd-global-search>
    </div>
    <div class="hd-header-tools">
        <ns-notifications></ns-notifications>
        <div class="relative" data-hd-user-menu>
            <button type="button" @click="toggleMenu()" :aria-expanded="menuToggled ? 'true' : 'false'" aria-haspopup="menu" :class="{ 'is-open': menuToggled }" class="hd-user-chip">
                @if ( $hdAvatar )
                <img src="{{ $hdAvatar }}" alt="" class="hd-avatar" />
                @else
                <span class="hd-avatar hd-avatar-initials">{{ $hdInitials }}</span>
                @endif
                <span class="hd-user-meta">
                    <span class="hd-user-name">{{ $hdDisplayName }}</span>
                    <span class="hd-user-role">{{ $hdRoleLabel }}</span>
                </span>
                <i class="las la-angle-down hd-user-caret"></i>
            </button>
            <div v-cloak v-if="menuToggled" class="hd-menu hd-user-menu" role="menu">
                <div class="hd-menu-header">
                    @if ( $hdAvatar )
                    <img src="{{ $hdAvatar }}" alt="" class="hd-avatar" />
                    @else
                    <span class="hd-avatar hd-avatar-initials">{{ $hdInitials }}</span>
                    @endif
                    <div class="min-w-0">
                        <p class="hd-menu-title truncate">{{ $hdDisplayName }}</p>
                        <p class="hd-menu-subtitle truncate">{{ $hdRoleLabel }} · {{ $hdUser->username }}</p>
                    </div>
                </div>
                <div class="hd-menu-section">
                    @if ( Gate::allows( 'manage.profile' ) )
                    <a class="hd-menu-item" role="menuitem" href="{{ ns()->route( 'ns.dashboard.users.profile' ) }}"><i class="las la-user-circle"></i><span>{{ __( 'Mon profil' ) }}</span></a>
                    @endif
                    @if ( Gate::allows( 'hdental.manage.company' ) )
                    <a class="hd-menu-item" role="menuitem" href="{{ ns()->url( '/dashboard/parametres/societe' ) }}"><i class="las la-building"></i><span>{{ __( 'Société & documents' ) }}</span></a>
                    @endif
                    @if ( Gate::allows( 'hdental.read.activity' ) )
                    <a class="hd-menu-item" role="menuitem" href="{{ ns()->url( '/dashboard/parametres/historique' ) }}"><i class="las la-history"></i><span>{{ __( 'Historique des opérations' ) }}</span></a>
                    @endif
                    <button type="button" class="hd-menu-item" role="menuitem" @click="toggleSideMenu(); toggleMenu()"><i class="las la-columns"></i><span>{{ __( 'Réduire / agrandir le menu' ) }}</span><kbd class="hd-kbd ml-auto">Ctrl B</kbd></button>
                </div>
                <div class="hd-menu-section">
                    <a class="hd-menu-item is-danger" role="menuitem" href="{{ ns()->route( 'ns.logout' ) }}"><i class="las la-sign-out-alt"></i><span>{{ __( 'Se déconnecter' ) }}</span></a>
                </div>
            </div>
        </div>
    </div>
</header>
